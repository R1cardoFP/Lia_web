const pool = require('../config/database.config');

async function dashboard(request, response) {
  if (![1, 2].includes(Number(request.user?.user_type_id))) {
    return response.status(403).json({
      status: 'error',
      message: 'Não tens permissão para consultar o painel de administração.',
    });
  }

  try {
    await pool.query(
      `UPDATE reserves
          SET reserve_state_id = 4, updated_at = CURRENT_TIMESTAMP
        WHERE reserve_state_id = 7 AND DATE(end_date) < CURDATE()`,
    );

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
        GROUP BY r.cost_center_id, c.name
        ORDER BY total DESC
        LIMIT 10`,
    );
    const [popularItems] = await pool.query(
      `SELECT name, total FROM (
         SELECT i.nome AS name, COUNT(*) AS total
           FROM item_reserve ir
           INNER JOIN item i ON i.id = ir.item_id
          GROUP BY ir.item_id, i.nome
         UNION ALL
         SELECT CONCAT(k.name, ' (Kit)') AS name, COUNT(*) AS total
           FROM kit_reserve kr
           INNER JOIN kits k ON k.id = kr.kit_id
          GROUP BY kr.kit_id, k.name
       ) materials
        ORDER BY total DESC
        LIMIT 10`,
    );
    const [topRevenue] = await pool.query(
      `SELECT name, dinheiro_gerado FROM (
         SELECT i.nome AS name,
                SUM(GREATEST(DATEDIFF(r.end_date, r.start_date), 1) * COALESCE(i.price_day, 0)) AS dinheiro_gerado
           FROM item_reserve ir
           INNER JOIN item i ON i.id = ir.item_id
           INNER JOIN reserves r ON r.id = ir.reserve_id
          GROUP BY ir.item_id, i.nome
         UNION ALL
         SELECT CONCAT(k.name, ' (Kit)') AS name,
                SUM(GREATEST(DATEDIFF(r.end_date, r.start_date), 1) * COALESCE(k.price_day, 0)) AS dinheiro_gerado
           FROM kit_reserve kr
           INNER JOIN kits k ON k.id = kr.kit_id
           INNER JOIN reserves r ON r.id = kr.reserve_id
          GROUP BY kr.kit_id, k.name
       ) materials
        ORDER BY dinheiro_gerado DESC
        LIMIT 5`,
    );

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
