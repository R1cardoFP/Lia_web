const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const {
  units,
  reservations,
  liaReservations,
  liaOccupancy,
  statistics,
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

test('inclui unidades de itens e kits no relatório de ambos os estados', async (t) => {
  const originalQuery = pool.query;
  const calls = [];
  pool.query = async (sql, params) => {
    calls.push({ sql, params });
    if (sql.includes('FROM item_unity iu')) {
      return [[{
        id: 8,
        item_id: 3,
        item_unity_state_id: params[0],
        lia_code: 'LIA-8',
        ipvc_ref: null,
        nome: 'Câmara',
        model: 'X1',
        price_day: '4.99',
      }]];
    }
    if (sql.includes('FROM kit_unity ku')) {
      return [[{
        id: 9,
        kit_id: 4,
        kit_unity_state_id: params[0],
        lia_code: 'KIT-9',
        ipvc_ref: 'IPVC-9',
        name: 'Kit vídeo',
        description: 'Câmara e tripé',
        price_day: '20.00',
      }]];
    }
    return [[]];
  };
  t.after(() => {
    pool.query = originalQuery;
  });

  for (const stateId of [1, 2]) {
    const response = createResponse();
    await units({ user: { user_type_id: 1 }, query: { state_id: stateId } }, response);

    assert.equal(response.statusCode, 200);
    assert.deepEqual(response.body.data.map((unit) => unit.unit_type), ['item', 'kit']);
    assert.equal(response.body.data[0].item.price_day, '4.99');
    assert.deepEqual(response.body.data[1].kit, {
      name: 'Kit vídeo',
      description: 'Câmara e tripé',
      price_day: '20.00',
    });
    assert.ok(calls.slice(-2).every((call) => call.params[0] === stateId));
  }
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

test('relatórios de reservas e Espaço LIA incluem reservas com sobreposição parcial no período', async (t) => {
  const originalQuery = pool.query;
  const calls = [];
  pool.query = async (sql, params) => {
    calls.push({ sql, params });
    return [[]];
  };
  t.after(() => { pool.query = originalQuery; });

  const resMat = createResponse();
  await reservations({ user: { user_type_id: 1 }, query: { start_date: '2026-11-01', end_date: '2026-11-30' } }, resMat);
  assert.equal(resMat.statusCode, 200);
  assert.ok(calls[0].sql.includes('DATE(r.end_date) >= ?') && calls[0].sql.includes('DATE(r.start_date) <= ?'));
  assert.deepEqual(calls[0].params, ['2026-11-01', '2026-11-30']);

  const resLia = createResponse();
  await liaReservations({ user: { user_type_id: 1 }, query: { start_date: '2026-11-01', end_date: '2026-11-30' } }, resLia);
  assert.equal(resLia.statusCode, 200);
  assert.ok(calls[1].sql.includes('DATE(end_date) >= ?') && calls[1].sql.includes('DATE(start_date) <= ?'));
  assert.deepEqual(calls[1].params, ['2026-11-01', '2026-11-30']);
});

test('liaOccupancy calcula dias ocupados e taxa de ocupação por posto no período', async (t) => {
  const originalQuery = pool.query;
  pool.query = async (sql) => {
    if (sql.includes('FROM lia_spaces')) {
      return [[
        { id: 13, space_code: 3, description: 'Posto 3' },
        { id: 17, space_code: 4, description: 'Posto 4' },
      ]];
    }
    if (sql.includes('FROM lia_space_space_reserve')) {
      return [[{ lia_space_id: 13, start_date: '2026-11-01', end_date: '2026-11-05' }]];
    }
    return [[]];
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await liaOccupancy({
    user: { user_type_id: 1 },
    query: { start_date: '2026-11-01', end_date: '2026-11-10' },
  }, response);

  assert.equal(response.statusCode, 200);
  assert.equal(response.body.data.dias_periodo, 10);
  assert.equal(response.body.data.postos[0].dias_ocupados, 5);
  assert.equal(response.body.data.postos[0].taxa_ocupacao, 50);
  assert.equal(response.body.data.postos[1].dias_ocupados, 0);
});

test('statistics devolve estatísticas AC2 filtradas por período para exportação', async (t) => {
  const originalQuery = pool.query;
  pool.query = async (sql) => {
    if (sql.includes('GROUP BY r.cost_center_id')) return [[{ name: 'ECGM', total: 3 }]];
    if (sql.includes('COALESCE(ir.price_day, i.price_day)')) {
      return [[{
        name: 'Câmara', price_day: '10.00', quantity: 2,
        start_date: '2026-11-01', end_date: '2026-11-03', ciclica_id: 1, cost_center_name: 'ECGM',
      }]];
    }
    if (sql.includes('FROM lia_spaces')) return [[{ id: 13, space_code: 3, description: 'Posto 3' }]];
    if (sql.includes('FROM lia_space_space_reserve')) {
      return [[{ lia_space_id: 13, start_date: '2026-11-01', end_date: '2026-11-05' }]];
    }
    return [[]];
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await statistics({
    user: { user_type_id: 1 },
    query: { start_date: '2026-11-01', end_date: '2026-11-10' },
  }, response);

  assert.equal(response.statusCode, 200);
  assert.equal(response.body.data.top_cost_centers[0].name, 'ECGM');
  assert.equal(response.body.data.top_materials[0].total, 2);
  assert.equal(response.body.data.top_revenue[0].dinheiro_gerado, 60);
  assert.equal(response.body.data.top_by_cost_center[0].material, 'Câmara');
  assert.equal(response.body.data.lia_occupancy[0].taxa_ocupacao, 50);
});

async function statisticsWithLines(t, lines) {
  const originalQuery = pool.query;
  const queries = [];
  pool.query = async (sql) => {
    queries.push(sql);
    return sql.includes('COALESCE(ir.price_day, i.price_day)') ? [lines] : [[]];
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await statistics({
    user: { user_type_id: 1 },
    query: { start_date: '2026-11-01', end_date: '2026-11-10' },
  }, response);
  assert.equal(response.statusCode, 200);
  return { data: response.body.data, queries };
}

test('statistics não conta reservas pendentes na receita mas mantém-nas nas contagens', async (t) => {
  const line = {
    name: 'Câmara', price_day: '10.00', start_date: '2026-11-01', end_date: '2026-11-02',
    ciclica_id: 1, cost_center_name: 'ECGM',
  };
  const { data, queries } = await statisticsWithLines(t, [
    { ...line, quantity: 1, reserve_state_id: 2 },
    { ...line, quantity: 3, reserve_state_id: 1 },
  ]);

  const linesSql = queries.find((sql) => sql.includes('COALESCE(ir.price_day, i.price_day)'));
  assert.equal(linesSql.match(/r\.reserve_state_id,/g).length, 2);
  assert.deepEqual(data.top_revenue, [{ nome: 'Câmara', dinheiro_gerado: 20 }]);
  assert.deepEqual(data.top_materials, [{ nome: 'Câmara', total: 4 }]);
  assert.deepEqual(data.top_by_cost_center, [{ centro: 'ECGM', material: 'Câmara', total: 4 }]);
});

test('statistics conta na receita só os dias da reserva dentro do período', async (t) => {
  const line = { price_day: '10.00', quantity: 1, ciclica_id: null, reserve_state_id: 5 };
  const { data } = await statisticsWithLines(t, [
    { ...line, name: 'Começa antes', start_date: '2026-10-25', end_date: '2026-11-03' },
    { ...line, name: 'Acaba depois', start_date: '2026-11-09', end_date: '2026-11-20' },
    { ...line, name: 'Cobre tudo', start_date: '2026-10-01', end_date: '2026-12-31' },
  ]);

  assert.deepEqual(data.top_revenue, [
    { nome: 'Cobre tudo', dinheiro_gerado: 100 },
    { nome: 'Começa antes', dinheiro_gerado: 30 },
    { nome: 'Acaba depois', dinheiro_gerado: 20 },
  ]);
});

test('statistics conta nas cíclicas só os dias da semana certos dentro do período', async (t) => {
  // Entre 1 e 10 de novembro de 2026 há dois domingos (1, 8), duas segundas (2, 9) e um sábado (7)
  const line = {
    price_day: '10.00', quantity: 1, start_date: '2026-10-01', end_date: '2026-12-31', reserve_state_id: 2,
  };
  const { data } = await statisticsWithLines(t, [
    { ...line, name: 'Domingo', ciclica_id: 2 },
    { ...line, name: 'Segunda', ciclica_id: 3 },
    { ...line, name: 'Sábado', ciclica_id: 8 },
  ]);

  assert.deepEqual(data.top_revenue, [
    { nome: 'Domingo', dinheiro_gerado: 20 },
    { nome: 'Segunda', dinheiro_gerado: 20 },
    { nome: 'Sábado', dinheiro_gerado: 10 },
  ]);
});
