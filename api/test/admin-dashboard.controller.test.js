const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const { dashboard } = require('../src/controllers/admin-dashboard.controller');

function createResponse() {
  return {
    statusCode: null,
    body: null,
    status(code) {
      this.statusCode = code;
      return this;
    },
    json(body) {
      this.body = body;
      return this;
    },
  };
}

test('rejeita utilizadores sem perfil de administração antes de consultar a BD', async () => {
  const response = createResponse();

  await dashboard({ user: { user_type_id: 4 } }, response);

  assert.equal(response.statusCode, 403);
  assert.equal(response.body.status, 'error');
});

test('devolve dados do painel com as relações das reservas preenchidas', async (t) => {
  const originalQuery = pool.query;
  const queries = [];
  pool.query = async (sql) => {
    queries.push(sql);
    if (sql.includes('UPDATE reserves')) return [{}];
    if (sql.includes('SUM(total_cost)')) return [[{ total_cost: '100', total_debt: '25' }]];
    if (sql.includes('COUNT(*) AS total FROM users')) return [[{ total: 3 }]];
    if (sql.includes('FROM reserves r')) {
      return [[{
        id: 8,
        reserve_state_id: 7,
        user_name: 'Utilizador',
        state_description: 'Em curso',
        cost_center_name: 'Centro A',
        dia_semana: 'Todos os dias',
      }]];
    }
    if (sql.includes('AS total') && sql.includes('GROUP BY r.cost_center_id')) {
      return [[{ name: 'Centro A', total: 2 }]];
    }
    if (sql.includes('COALESCE(ir.price_day, i.price_day)')) {
      return [[
        {
          name: 'Câmara',
          price_day: '4.99',
          quantity: 2,
          start_date: '2026-11-27',
          end_date: '2026-11-28',
          ciclica_id: 1,
        },
        {
          name: 'Kit vídeo (Kit)',
          price_day: '20.00',
          quantity: 1,
          start_date: '2026-11-27',
          end_date: '2026-11-28',
          ciclica_id: 1,
        },
      ]];
    }
    if (sql.includes('materials') && sql.includes('SELECT name, total FROM')) {
      return [[{ name: 'Câmara', total: 2 }]];
    }
    return [[]];
  };
  t.after(() => {
    pool.query = originalQuery;
  });
  const response = createResponse();

  await dashboard({ user: { user_type_id: 1 } }, response);

  assert.equal(response.statusCode, 200);
  assert.equal(response.body.data.total_users, 3);
  assert.equal(response.body.data.reserves[0].user.name, 'Utilizador');
  assert.equal(response.body.data.reserves[0].reserveState.id, 7);
  assert.equal(response.body.data.popular_items[0].total, 2);
  assert.deepEqual(response.body.data.top_revenue, [
    { nome: 'Kit vídeo (Kit)', dinheiro_gerado: 40 },
    { nome: 'Câmara', dinheiro_gerado: 19.96 },
  ]);
  assert.deepEqual(response.body.data.top_by_cost_center, [
    { centro: 'Sem Centro', material: 'Câmara', total: 2 },
  ]);
  assert.ok(queries.filter((q) => q.includes('reserve_state_id NOT IN (3, 10)')).length >= 3);
  assert.equal(queries.length, 7);
});

test('a receita do painel ignora reservas pendentes mas mantém-nas nas contagens', async (t) => {
  const originalQuery = pool.query;
  let revenueSql = '';
  pool.query = async (sql) => {
    if (sql.includes('SUM(total_cost)')) return [[{ total_cost: '0', total_debt: '0' }]];
    if (sql.includes('COUNT(*) AS total FROM users')) return [[{ total: 1 }]];
    if (sql.includes('COALESCE(ir.price_day, i.price_day)')) {
      revenueSql = sql;
      const line = {
        price_day: '10.00', quantity: 1, start_date: '2026-11-01', end_date: '2026-11-02',
        ciclica_id: 1, cost_center_name: 'ECGM',
      };
      return [[
        { ...line, name: 'Câmara', reserve_state_id: 2 },
        { ...line, name: 'Câmara', quantity: 3, reserve_state_id: 1 },
        { ...line, name: 'Tripé', reserve_state_id: 1 },
      ]];
    }
    return [[]];
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await dashboard({ user: { user_type_id: 1 } }, response);

  assert.equal(response.statusCode, 200);
  assert.equal(revenueSql.match(/r\.reserve_state_id,/g).length, 2);
  assert.deepEqual(response.body.data.top_revenue, [{ nome: 'Câmara', dinheiro_gerado: 20 }]);
  assert.deepEqual(response.body.data.top_by_cost_center, [
    { centro: 'ECGM', material: 'Câmara', total: 4 },
  ]);
});

test('filtra os gráficos por reservas que se sobrepõem ao período selecionado', async (t) => {
  const originalQuery = pool.query;
  const calls = [];
  pool.query = async (sql, params = []) => {
    calls.push({ sql, params });
    if (sql.includes('SUM(total_cost)')) return [[{ total_cost: '0', total_debt: '0' }]];
    if (sql.includes('COUNT(*) AS total FROM users')) return [[{ total: 1 }]];
    return [[]];
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await dashboard({
    user: { user_type_id: 1 },
    query: { start_date: '2026-11-01', end_date: '2026-11-30' },
  }, response);

  assert.equal(response.statusCode, 200);
  const filteredQueries = calls.filter(({ sql }) => sql.includes('r.start_date <= ? AND r.end_date >= ?'));
  assert.equal(filteredQueries.length, 2);
  assert.deepEqual(filteredQueries[0].params, ['2026-11-30', '2026-11-01']);
  assert.deepEqual(filteredQueries[1].params, [
    '2026-11-30', '2026-11-01', '2026-11-30', '2026-11-01',
  ]);
});

test('rejeita períodos incompletos ou inválidos antes de consultar a base de dados', async (t) => {
  const originalQuery = pool.query;
  let queryCount = 0;
  pool.query = async () => {
    queryCount += 1;
    return [[]];
  };
  t.after(() => { pool.query = originalQuery; });

  const invalidPeriods = [
    { start_date: '2026-02-30', end_date: '2026-03-01' },
    { start_date: '2026-11-30', end_date: '2026-11-01' },
    { start_date: '2026-11-01' },
  ];
  for (const query of invalidPeriods) {
    const response = createResponse();
    await dashboard({ user: { user_type_id: 1 }, query }, response);
    assert.equal(response.statusCode, 422);
  }
  assert.equal(queryCount, 0);
});
