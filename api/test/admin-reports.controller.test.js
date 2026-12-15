const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const {
  units,
  reservations,
} = require('../src/controllers/admin-reports.controller');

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

test('exige perfil de administração para relatórios de unidades', async (t) => {
  const originalQuery = pool.query;
  let queried = false;
  pool.query = async () => {
    queried = true;
    return [[]];
  };
  t.after(() => {
    pool.query = originalQuery;
  });
  const response = createResponse();

  await units({ user: { user_type_id: 4 }, query: { state_id: 1 } }, response);

  assert.equal(response.statusCode, 403);
  assert.equal(queried, false);
});

test('rejeita datas inválidas no relatório de reservas', async (t) => {
  const originalQuery = pool.query;
  let queried = false;
  pool.query = async () => {
    queried = true;
    return [[]];
  };
  t.after(() => {
    pool.query = originalQuery;
  });
  const response = createResponse();

  await reservations({
    user: { user_type_id: 1 },
    query: { start_date: '2026-02-30', end_date: '2026-03-01' },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.equal(queried, false);
});

test('preenche as relações das reservas no relatório a partir da BD', async (t) => {
  const originalQuery = pool.query;
  const calls = [];
  pool.query = async (sql, params) => {
    calls.push({ sql, params });
    if (sql.includes('FROM reserves r')) {
      return [[{
        id: 11,
        cost: 0,
        estimated_cost: '49.98',
        user_name: 'Utilizador',
        cost_center_name: 'Centro',
        dia_semana: 'Todos os dias',
      }]];
    }
    if (sql.includes('FROM item_reserve ir')) {
      return [[
        { id: 41, reserve_id: 11, quantity: 1, item_name: 'Câmara', item_price_day: '4.99', item_unity_id: 81, lia_code: 'LIA-81' },
        { id: 41, reserve_id: 11, quantity: 1, item_name: 'Câmara', item_price_day: '4.99', item_unity_id: 82, lia_code: 'LIA-82' },
      ]];
    }
    if (sql.includes('FROM kit_reserve kr')) {
      return [[{
        id: 42,
        reserve_id: 11,
        quantity: 1,
        kit_name: 'Kit vídeo',
        kit_price_day: '20.00',
        kit_unity_id: null,
        lia_code: null,
      }]];
    }
    return [[]];
  };
  t.after(() => {
    pool.query = originalQuery;
  });
  const response = createResponse();

  await reservations({
    user: { user_type_id: 2 },
    query: { start_date: '2026-11-01', end_date: '2026-11-30' },
  }, response);

  assert.equal(response.statusCode, 200);
  const [reservation] = response.body.data;
  assert.equal(reservation.estimated_cost, '49.98');
  assert.equal(reservation.user.name, 'Utilizador');
  assert.equal(reservation.costcenter.name, 'Centro');
  assert.equal(reservation.itemReserves[0].item.price_day, '4.99');
  assert.equal(reservation.kitReserves[0].kit.price_day, '20.00');
  assert.deepEqual(
    reservation.itemReserves[0].itemUnityReserves.map((unit) => unit.itemUnity.lia_code),
    ['LIA-81', 'LIA-82'],
  );
  assert.equal(calls[0].params[0], '2026-11-01');
});
