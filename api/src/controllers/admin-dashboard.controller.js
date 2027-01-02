const pool = require('../config/database.config');
const reservationNotificationService = require('../services/reservation-notification.service');

function dateText(value) {
  return value instanceof Date ? value.toISOString().slice(0, 10) : String(value).slice(0, 10);
}

function validDate(value) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const date = new Date(`${value}T00:00:00Z`);
  return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

function nextDate(value) {
  const date = new Date(`${value}T00:00:00Z`);
  date.setUTCDate(date.getUTCDate() + 1);
  return date.toISOString().slice(0, 10);
}

function reservationDays(reservation) {
  const startDate = dateText(reservation.start_date);
  const endDate = dateText(reservation.end_date);
  const cyclicId = reservation.ciclica_id == null ? 1 : Number(reservation.ciclica_id);
  let count = 0;

  for (let date = startDate; date <= endDate; date = nextDate(date)) {
    const weekday = new Date(`${date}T00:00:00Z`).getUTCDay();
    if (cyclicId === 1 || weekday === cyclicId - 2) count += 1;
  }

  return count;
}

async function dashboard(request, response) {
  if (![1, 2].includes(Number(request.user?.user_type_id))) {
    return response.status(403).json({
      status: 'error',
      message: 'Não tens permissão para consultar o painel de administração.',
    });
  }

  const { start_date: startDate, end_date: endDate } = request.query || {};
  const hasDateFilter = Boolean(startDate || endDate);
  if (hasDateFilter && (!validDate(startDate) || !validDate(endDate) || startDate > endDate)) {
    return response.status(422).json({
      status: 'error',
      message: 'O intervalo de datas dos gráficos é inválido.',
    });
  }

  const reservationDateCondition = hasDateFilter
    ? ' AND r.start_date <= ? AND r.end_date >= ?'
    : '';
  const reservationDateParams = hasDateFilter ? [endDate, startDate] : [];

  try {
    const overdueIds = await reservationNotificationService.markOverdueReservations(pool);
    if (overdueIds.length > 0) {
      reservationNotificationService.notifyInBackground(
        'Reservas passaram a atraso, mas o aviso por email falhou',
        () => reservationNotificationService.notifyOverdueReservations(overdueIds),
      );
    }

    const [[totals]] = await pool.query(
      `SELECT COALESCE(SUM(total_cost), 0) AS total_cost,
              COALESCE(SUM(total_debt), 0) AS total_debt
         FROM cost_centers`,
    );
    const [[userCount]] = await pool.query('SELECT COUNT(*) AS total FROM users');
    const [reservations] = await pool.query(
      `SELECT r.*, u.name AS user_name, s.description AS state_description,
              c.name AS cost_center_name, cy.dia_semana
         FROM reserves r
         LEFT JOIN users u ON u.id = r.user_id
         LEFT JOIN reserve_states s ON s.id = r.reserve_state_id
         LEFT JOIN cost_centers c ON c.id = r.cost_center_id
         LEFT JOIN ciclica cy ON cy.id = r.ciclica_id
        ORDER BY r.id ASC`,
    );
    const [costCenters] = await pool.query(
      `SELECT COALESCE(c.name, 'Sem Centro') AS name, COUNT(*) AS total
         FROM reserves r
         LEFT JOIN cost_centers c ON c.id = r.cost_center_id
        WHERE r.reserve_state_id NOT IN (3, 10)${reservationDateCondition}
        GROUP BY r.cost_center_id, c.name
        ORDER BY total DESC
        LIMIT 10`,
      reservationDateParams,
    );
    const [popularItems] = await pool.query(
      `SELECT name, total FROM (
         SELECT i.nome AS name, COALESCE(SUM(ir.quantity), 0) AS total
           FROM item_reserve ir
           INNER JOIN item i ON i.id = ir.item_id
           INNER JOIN reserves r ON r.id = ir.reserve_id
          WHERE r.reserve_state_id NOT IN (3, 10)${reservationDateCondition}
          GROUP BY ir.item_id, i.nome
         UNION ALL
         SELECT CONCAT(k.name, ' (Kit)') AS name, COALESCE(SUM(kr.quantity), 0) AS total
           FROM kit_reserve kr
           INNER JOIN kits k ON k.id = kr.kit_id
           INNER JOIN reserves r ON r.id = kr.reserve_id
          WHERE r.reserve_state_id NOT IN (3, 10)${reservationDateCondition}
          GROUP BY kr.kit_id, k.name
       ) materials
        ORDER BY total DESC
        LIMIT 10`,
      [...reservationDateParams, ...reservationDateParams],
    );
    // Exclui recusas (3) e cancelamentos (10) e inclui centro de custo para estatísticas AC2
    const [revenueLines] = await pool.query(
      `SELECT i.nome AS name, COALESCE(ir.price_day, i.price_day) AS price_day,
              ir.quantity, r.start_date, r.end_date, r.ciclica_id, r.reserve_state_id,
              COALESCE(c.name, 'Sem Centro') AS cost_center_name
         FROM item_reserve ir
         INNER JOIN item i ON i.id = ir.item_id
         INNER JOIN reserves r ON r.id = ir.reserve_id
         LEFT JOIN cost_centers c ON c.id = r.cost_center_id
        WHERE r.reserve_state_id NOT IN (3, 10)
        UNION ALL
       SELECT CONCAT(k.name, ' (Kit)') AS name, COALESCE(kr.price_day, k.price_day) AS price_day,
              kr.quantity, r.start_date, r.end_date, r.ciclica_id, r.reserve_state_id,
              COALESCE(c.name, 'Sem Centro') AS cost_center_name
         FROM kit_reserve kr
         INNER JOIN kits k ON k.id = kr.kit_id
         INNER JOIN reserves r ON r.id = kr.reserve_id
         LEFT JOIN cost_centers c ON c.id = r.cost_center_id
        WHERE r.reserve_state_id NOT IN (3, 10)`,
    );
    const revenueByMaterial = new Map();
    const materialByCenter = new Map();
    revenueLines.forEach((line) => {
      const qty = Number(line.quantity || 1);
      // As pendentes (1) contam para o material requisitado, mas não para a receita
      if (Number(line.reserve_state_id) !== 1) {
        const dailyPriceCents = Math.round(Number(line.price_day || 0) * 100);
        const amountCents = dailyPriceCents * reservationDays(line) * qty;
        revenueByMaterial.set(
          line.name,
          (revenueByMaterial.get(line.name) || 0) + amountCents,
        );
      }
      const centerName = line.cost_center_name || 'Sem Centro';
      const centerMap = materialByCenter.get(centerName) || new Map();
      centerMap.set(line.name, (centerMap.get(line.name) || 0) + qty);
      materialByCenter.set(centerName, centerMap);
    });
    const topRevenue = [...revenueByMaterial]
      .map(([name, amountCents]) => ({ name, dinheiro_gerado: amountCents / 100 }))
      .sort((left, right) => right.dinheiro_gerado - left.dinheiro_gerado)
      .slice(0, 5);
    const topByCostCenter = [...materialByCenter].map(([centro, itemsMap]) => {
      const [material, total] = [...itemsMap].sort((a, b) => b[1] - a[1])[0];
      return { centro, material, total };
    });

    return response.status(200).json({
      status: 'success',
      data: {
        total_cost: totals.total_cost,
        total_debt: totals.total_debt,
        total_users: Number(userCount.total),
        reserves: reservations.map((reserve) => ({
          ...reserve,
          user: reserve.user_name ? { name: reserve.user_name } : null,
          reserveState: reserve.state_description
            ? { id: reserve.reserve_state_id, description: reserve.state_description }
            : null,
          costCenter: reserve.cost_center_name ? { name: reserve.cost_center_name } : null,
          ciclica: reserve.dia_semana ? { dia_semana: reserve.dia_semana } : null,
        })),
        cost_centers: costCenters.map((row) => row.name),
        cost_center_totals: costCenters.map((row) => Number(row.total)),
        popular_items: popularItems.map((row) => ({
          nome: row.name,
          total: Number(row.total),
        })),
        top_revenue: topRevenue.map((row) => ({
          nome: row.name,
          dinheiro_gerado: Number(row.dinheiro_gerado),
        })),
        top_by_cost_center: topByCostCenter,
      },
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({
      status: 'error',
      message: 'Erro ao carregar o painel de administração.',
    });
  }
}

module.exports = { dashboard };
