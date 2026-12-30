const pool = require('../config/database.config');

function isAdmin(request) {
  return [1, 2].includes(Number(request.user?.user_type_id));
}

function validDate(value) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const date = new Date(`${value}T00:00:00Z`);
  return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

function forbidden(response) {
  return response.status(403).json({
    status: 'error',
    message: 'Não tens permissão para consultar os relatórios.',
  });
}

async function units(request, response) {
  if (!isAdmin(request)) return forbidden(response);
  const stateId = Number(request.query.state_id);
  if (![1, 2].includes(stateId)) {
    return response.status(422).json({ status: 'error', message: 'Estado de unidade inválido.' });
  }

  try {
    const [itemRows] = await pool.query(
      `SELECT iu.id, iu.item_id, iu.kit_unity_id, iu.item_unity_state_id,
              iu.lia_code, iu.ipvc_ref, i.nome, i.model, i.price_day
         FROM item_unity iu
         INNER JOIN item i ON i.id = iu.item_id
        WHERE iu.item_unity_state_id = ?
        ORDER BY LOWER(i.nome), iu.id`,
      [stateId],
    );
    const [kitRows] = await pool.query(
      `SELECT ku.id, ku.kit_id, ku.kit_unity_state_id, ku.lia_code, ku.ipvc_ref,
              k.name, k.description, k.price_day
         FROM kit_unity ku
         INNER JOIN kits k ON k.id = ku.kit_id
        WHERE ku.kit_unity_state_id = ?
        ORDER BY LOWER(k.name), ku.id`,
      [stateId],
    );
    const rows = [
      ...itemRows.map((row) => ({
        ...row,
        unit_type: 'item',
        item: { nome: row.nome, model: row.model, price_day: row.price_day },
      })),
      ...kitRows.map((row) => ({
        ...row,
        unit_type: 'kit',
        kit: { name: row.name, description: row.description, price_day: row.price_day },
      })),
    ].sort((first, second) => {
      const firstName = first.item?.nome || first.kit?.name || '';
      const secondName = second.item?.nome || second.kit?.name || '';
      return firstName.localeCompare(secondName, 'pt', { sensitivity: 'base' }) ||
        first.unit_type.localeCompare(second.unit_type);
    });
    return response.status(200).json({
      status: 'success',
      data: rows,
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({ status: 'error', message: 'Erro ao carregar o relatório de unidades.' });
  }
}

async function reservations(request, response) {
  if (!isAdmin(request)) return forbidden(response);
  const { start_date: startDate, end_date: endDate } = request.query;
  if (!validDate(startDate) || !validDate(endDate) || startDate > endDate) {
    return response.status(422).json({
      status: 'error',
      message: 'O intervalo de datas do relatório é inválido.',
    });
  }

  try {
    // Inclui reservas totalmente dentro ou que se sobrepõem parcialmente ao período
    const [rows] = await pool.query(
      `SELECT r.*, u.name AS user_name, c.name AS cost_center_name, cy.dia_semana
         FROM reserves r
         LEFT JOIN users u ON u.id = r.user_id
         LEFT JOIN cost_centers c ON c.id = r.cost_center_id
         LEFT JOIN ciclica cy ON cy.id = r.ciclica_id
        WHERE DATE(r.end_date) >= ?
          AND DATE(r.start_date) <= ?
        ORDER BY r.start_date, r.id`,
      [startDate, endDate],
    );
    if (rows.length === 0) {
      return response.status(200).json({ status: 'success', data: [] });
    }

    const reservationIds = rows.map((row) => row.id);
    const placeholders = reservationIds.map(() => '?').join(', ');
    const [itemRows] = await pool.query(
      `SELECT ir.id, ir.reserve_id, ir.quantity,
              COALESCE(ir.price_day, i.price_day) AS item_price_day, i.nome AS item_name,
              iur.item_unity_id, iu.lia_code
         FROM item_reserve ir
         LEFT JOIN item i ON i.id = ir.item_id
         LEFT JOIN item_unity_reserve iur ON iur.item_reserve_id = ir.id
         LEFT JOIN item_unity iu ON iu.id = iur.item_unity_id
        WHERE ir.reserve_id IN (${placeholders})`,
      reservationIds,
    );
    const [kitRows] = await pool.query(
      `SELECT kr.id, kr.reserve_id, kr.quantity,
              COALESCE(kr.price_day, k.price_day) AS kit_price_day, k.name AS kit_name,
              kur.kit_unity_id, ku.lia_code
         FROM kit_reserve kr
         LEFT JOIN kits k ON k.id = kr.kit_id
         LEFT JOIN kit_unity_reserve kur ON kur.kit_reserve_id = kr.id
         LEFT JOIN kit_unity ku ON ku.id = kur.kit_unity_id
        WHERE kr.reserve_id IN (${placeholders})`,
      reservationIds,
    );

    const itemReserves = new Map();
    itemRows.forEach((row) => {
      const key = String(row.id);
      const itemReserve = itemReserves.get(key) ?? {
        id: row.id,
        reserve_id: row.reserve_id,
        quantity: row.quantity,
        item: { nome: row.item_name, price_day: row.item_price_day },
        itemUnityReserves: [],
      };
      if (row.item_unity_id != null) {
        itemReserve.itemUnityReserves.push({
          itemUnity: { lia_code: row.lia_code },
        });
      }
      itemReserves.set(key, itemReserve);
    });
    const kitReserves = new Map();
    kitRows.forEach((row) => {
      const key = String(row.id);
      const kitReserve = kitReserves.get(key) ?? {
        id: row.id,
        reserve_id: row.reserve_id,
        quantity: row.quantity,
        kit: { name: row.kit_name, price_day: row.kit_price_day },
        kitUnityReserves: [],
      };
      if (row.kit_unity_id != null) {
        kitReserve.kitUnityReserves.push({
          kitUnity: { lia_code: row.lia_code },
        });
      }
      kitReserves.set(key, kitReserve);
    });

    return response.status(200).json({
      status: 'success',
      data: rows.map((row) => ({
        ...row,
        user: { name: row.user_name },
        costcenter: { name: row.cost_center_name },
        ciclica: { dia_semana: row.dia_semana },
        itemReserves: [...itemReserves.values()].filter((item) => item.reserve_id === row.id),
        kitReserves: [...kitReserves.values()].filter((kit) => kit.reserve_id === row.id),
      })),
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({ status: 'error', message: 'Erro ao carregar o relatório de reservas.' });
  }
}

async function liaReservations(request, response) {
  if (!isAdmin(request)) return forbidden(response);
  const { start_date: startDate, end_date: endDate } = request.query;
  if (!validDate(startDate) || !validDate(endDate) || startDate > endDate) {
    return response.status(422).json({
      status: 'error',
      message: 'O intervalo de datas do relatório é inválido.',
    });
  }

  try {
    // Inclui reservas de postos que se sobrepõem parcialmente ao período
    const [reservationsRows] = await pool.query(
      `SELECT * FROM space_reserves
        WHERE DATE(end_date) >= ?
          AND DATE(start_date) <= ?
        ORDER BY start_date, id`,
      [startDate, endDate],
    );
    const [users] = await pool.query('SELECT id, name FROM users');
    return response.status(200).json({
      status: 'success',
      data: { reservations: reservationsRows, users },
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({ status: 'error', message: 'Erro ao carregar o relatório do Espaço LIA.' });
  }
}

function diffDaysInclusive(startDate, endDate) {
  const start = new Date(`${startDate}T00:00:00Z`);
  const end = new Date(`${endDate}T00:00:00Z`);
  return Math.max(0, Math.floor((end - start) / 86400000) + 1);
}

async function liaOccupancy(request, response) {
  if (!isAdmin(request)) return forbidden(response);
  const { start_date: startDate, end_date: endDate } = request.query;
  if (!validDate(startDate) || !validDate(endDate) || startDate > endDate) {
    return response.status(422).json({
      status: 'error',
      message: 'O intervalo de datas do relatório é inválido.',
    });
  }

  try {
    const diasPeriodo = diffDaysInclusive(startDate, endDate);
    const [spaces] = await pool.query(
      'SELECT id, space_code, description FROM lia_spaces WHERE space_code IS NOT NULL ORDER BY space_code ASC',
    );
    // Busca reservas sobrepostas ao período para calcular dias ocupados por posto
    const [reserves] = await pool.query(
      `SELECT lssr.lia_space_id, sr.start_date, sr.end_date
         FROM lia_space_space_reserve lssr
         INNER JOIN space_reserves sr ON sr.id = lssr.space_reserve_id
        WHERE DATE(sr.end_date) >= ?
          AND DATE(sr.start_date) <= ?`,
      [startDate, endDate],
    );

    const bySpace = new Map();
    for (const r of reserves) {
      const id = Number(r.lia_space_id);
      const rStart = String(r.start_date).slice(0, 10);
      const rEnd = String(r.end_date).slice(0, 10);
      const clampedStart = rStart < startDate ? startDate : rStart;
      const clampedEnd = rEnd > endDate ? endDate : rEnd;
      const entry = bySpace.get(id) ?? { total_reservas: 0, dias_ocupados: 0 };
      entry.total_reservas += 1;
      entry.dias_ocupados += diffDaysInclusive(clampedStart, clampedEnd);
      bySpace.set(id, entry);
    }

    const postos = spaces.map((space) => {
      const stats = bySpace.get(Number(space.id)) ?? { total_reservas: 0, dias_ocupados: 0 };
      const diasOcupados = Math.min(diasPeriodo, stats.dias_ocupados);
      return {
        id: space.id,
        space_code: space.space_code,
        description: space.description,
        total_reservas: stats.total_reservas,
        dias_ocupados: diasOcupados,
        dias_periodo: diasPeriodo,
        taxa_ocupacao: Number(((diasOcupados / diasPeriodo) * 100).toFixed(1)),
      };
    });

    return response.status(200).json({
      status: 'success',
      data: { start_date: startDate, end_date: endDate, dias_periodo: diasPeriodo, postos },
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({ status: 'error', message: 'Erro ao calcular ocupação do Espaço LIA.' });
  }
}

// Conta só os dias da reserva que caem dentro do período pedido
function reservationDays(reservation, startDate, endDate) {
  const rStart = String(reservation.start_date).slice(0, 10);
  const rEnd = String(reservation.end_date).slice(0, 10);
  const start = rStart < startDate ? startDate : rStart;
  const end = rEnd > endDate ? endDate : rEnd;
  const cyclicId = reservation.ciclica_id == null ? 1 : Number(reservation.ciclica_id);
  let count = 0;
  for (let d = new Date(`${start}T00:00:00Z`), last = new Date(`${end}T00:00:00Z`); d <= last; d.setUTCDate(d.getUTCDate() + 1)) {
    if (cyclicId === 1 || d.getUTCDay() === cyclicId - 2) count += 1;
  }
  return count;
}

async function statistics(request, response) {
  if (!isAdmin(request)) return forbidden(response);
  const { start_date: startDate, end_date: endDate } = request.query;
  if (!validDate(startDate) || !validDate(endDate) || startDate > endDate) {
    return response.status(422).json({
      status: 'error',
      message: 'O intervalo de datas do relatório é inválido.',
    });
  }

  try {
    const diasPeriodo = diffDaysInclusive(startDate, endDate);
    // Centros de custo com mais requisições no período (excluindo recusas e cancelamentos)
    const [topCostCenters] = await pool.query(
      `SELECT COALESCE(c.name, 'Sem Centro') AS name, COUNT(*) AS total
         FROM reserves r
         LEFT JOIN cost_centers c ON c.id = r.cost_center_id
        WHERE r.reserve_state_id NOT IN (3, 10)
          AND DATE(r.end_date) >= ? AND DATE(r.start_date) <= ?
        GROUP BY r.cost_center_id, c.name
        ORDER BY total DESC
        LIMIT 10`,
      [startDate, endDate],
    );

    const [lines] = await pool.query(
      `SELECT i.nome AS name, COALESCE(ir.price_day, i.price_day) AS price_day,
              ir.quantity, r.start_date, r.end_date, r.ciclica_id, r.reserve_state_id,
              COALESCE(c.name, 'Sem Centro') AS cost_center_name
         FROM item_reserve ir
         INNER JOIN item i ON i.id = ir.item_id
         INNER JOIN reserves r ON r.id = ir.reserve_id
         LEFT JOIN cost_centers c ON c.id = r.cost_center_id
        WHERE r.reserve_state_id NOT IN (3, 10)
          AND DATE(r.end_date) >= ? AND DATE(r.start_date) <= ?
        UNION ALL
       SELECT CONCAT(k.name, ' (Kit)') AS name, COALESCE(kr.price_day, k.price_day) AS price_day,
              kr.quantity, r.start_date, r.end_date, r.ciclica_id, r.reserve_state_id,
              COALESCE(c.name, 'Sem Centro') AS cost_center_name
         FROM kit_reserve kr
         INNER JOIN kits k ON k.id = kr.kit_id
         INNER JOIN reserves r ON r.id = kr.reserve_id
         LEFT JOIN cost_centers c ON c.id = r.cost_center_id
        WHERE r.reserve_state_id NOT IN (3, 10)
          AND DATE(r.end_date) >= ? AND DATE(r.start_date) <= ?`,
      [startDate, endDate, startDate, endDate],
    );

    const qtyByMaterial = new Map();
    const revByMaterial = new Map();
    const byCenter = new Map();
    for (const line of lines) {
      const qty = Number(line.quantity || 1);
      qtyByMaterial.set(line.name, (qtyByMaterial.get(line.name) || 0) + qty);
      // As pendentes (1) contam para o material requisitado, mas não para a receita
      if (Number(line.reserve_state_id) !== 1) {
        const cents = Math.round(Number(line.price_day || 0) * 100) * reservationDays(line, startDate, endDate) * qty;
        revByMaterial.set(line.name, (revByMaterial.get(line.name) || 0) + cents);
      }
      const center = line.cost_center_name || 'Sem Centro';
      const map = byCenter.get(center) || new Map();
      map.set(line.name, (map.get(line.name) || 0) + qty);
      byCenter.set(center, map);
    }

    const [spaces] = await pool.query(
      'SELECT id, space_code, description FROM lia_spaces WHERE space_code IS NOT NULL ORDER BY space_code ASC',
    );
    const [spaceRes] = await pool.query(
      `SELECT lssr.lia_space_id, sr.start_date, sr.end_date
         FROM lia_space_space_reserve lssr
         INNER JOIN space_reserves sr ON sr.id = lssr.space_reserve_id
        WHERE DATE(sr.end_date) >= ? AND DATE(sr.start_date) <= ?`,
      [startDate, endDate],
    );
    const occBySpace = new Map();
    for (const r of spaceRes) {
      const id = Number(r.lia_space_id);
      const cStart = String(r.start_date).slice(0, 10) < startDate ? startDate : String(r.start_date).slice(0, 10);
      const cEnd = String(r.end_date).slice(0, 10) > endDate ? endDate : String(r.end_date).slice(0, 10);
      const entry = occBySpace.get(id) ?? { total_reservas: 0, dias_ocupados: 0 };
      entry.total_reservas += 1;
      entry.dias_ocupados += diffDaysInclusive(cStart, cEnd);
      occBySpace.set(id, entry);
    }

    return response.status(200).json({
      status: 'success',
      data: {
        start_date: startDate,
        end_date: endDate,
        dias_periodo: diasPeriodo,
        top_cost_centers: topCostCenters.map((row) => ({ name: row.name, total: Number(row.total) })),
        top_materials: [...qtyByMaterial].map(([nome, total]) => ({ nome, total })).sort((a, b) => b.total - a.total).slice(0, 10),
        top_revenue: [...revByMaterial].map(([nome, cents]) => ({ nome, dinheiro_gerado: cents / 100 })).sort((a, b) => b.dinheiro_gerado - a.dinheiro_gerado).slice(0, 10),
        top_by_cost_center: [...byCenter].map(([centro, m]) => {
          const [material, total] = [...m].sort((a, b) => b[1] - a[1])[0];
          return { centro, material, total };
        }),
        lia_occupancy: spaces.map((space) => {
          const st = occBySpace.get(Number(space.id)) ?? { total_reservas: 0, dias_ocupados: 0 };
          const diasOcupados = Math.min(diasPeriodo, st.dias_ocupados);
          return {
            space_code: space.space_code,
            description: space.description,
            total_reservas: st.total_reservas,
            dias_ocupados: diasOcupados,
            taxa_ocupacao: Number(((diasOcupados / diasPeriodo) * 100).toFixed(1)),
          };
        }),
      },
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({ status: 'error', message: 'Erro ao carregar estatísticas.' });
  }
}

module.exports = { units, reservations, liaReservations, liaOccupancy, statistics };
