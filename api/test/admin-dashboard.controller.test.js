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
    if (sql.includes('materials') && sql.includes('dinheiro_gerado')) {
      return [[{ name: 'Câmara', dinheiro_gerado: '50.00' }]];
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
  assert.equal(response.body.data.top_revenue[0].dinheiro_gerado, 50);
  assert.equal(queries.length, 7);
});
