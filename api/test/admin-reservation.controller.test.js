const assert = require('node:assert/strict');
const { test } = require('node:test');
const {
  createAdminReservationController,
  getReservationDetails,
} = require('../src/controllers/admin-reservation.controller');
const { requireUserTypes } = require('../src/middleware/require-user-types.middleware');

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

function createDatabase(reservation) {
  const calls = [];
  const connection = {
    async query(sql, params = []) {
      calls.push({ sql, params });
      if (sql.startsWith('SELECT * FROM reserves')) return [[reservation]];
      return [{}];
    },
    async beginTransaction() { calls.push({ sql: 'BEGIN' }); },
    async commit() { calls.push({ sql: 'COMMIT' }); },
    async rollback() { calls.push({ sql: 'ROLLBACK' }); },
    release() { calls.push({ sql: 'RELEASE' }); },
  };
  return {
    calls,
    async getConnection() { return connection; },
    async query(sql, params = []) {
      calls.push({ sql, params });
      return [[]];
    },
  };
}

function createDeliverableDatabase(reservation) {
  const calls = [];
  const connection = {
    async query(sql, params = []) {
      calls.push({ sql, params });
      if (sql.startsWith('SELECT * FROM reserves')) return [[reservation]];
      if (sql.startsWith('SELECT id, item_id, quantity FROM item_reserve')) {
        return [[{ id: 3, item_id: 5, quantity: 1 }]];
      }
      if (sql.startsWith('SELECT COUNT(*) AS count FROM item_unity_reserve')) {
        return [[{ count: 0 }]];
      }
      if (sql.startsWith('SELECT id, lia_code, ipvc_ref FROM item_unity')) {
        return [[{ id: 10, lia_code: 'LIA-10', ipvc_ref: 'IPVC-10' }]];
      }
      return [[]];
    },
    async beginTransaction() { calls.push({ sql: 'BEGIN' }); },
    async commit() { calls.push({ sql: 'COMMIT' }); },
    async rollback() { calls.push({ sql: 'ROLLBACK' }); },
    release() { calls.push({ sql: 'RELEASE' }); },
  };
  return {
    calls,
    async getConnection() { return connection; },
  };
}

test('detalhes da reserva não consultam item.ipvc_ref inexistente na tabela item', async () => {
  const queries = [];
  const db = {
    async query(sql) {
      queries.push(sql);
      if (sql.includes('FROM reserves r')) {
        return [[{ id: 8, user_id: 3, reserve_state_id: 2, cost_center_id: null, ciclica_id: null }]];
      }
      if (sql.includes('FROM item_reserve ir LEFT JOIN item i')) {
        return [[{
          id: 4,
          reserve_id: 8,
          item_id: 5,
          quantity: 1,
          item_nome: 'Camera',
          item_model: 'Modelo',
          item_price_day: 2.5,
        }]];
      }
      return [[]];
    },
  };

  const details = await getReservationDetails(db, 8);

  assert.ok(queries.some((sql) => sql.includes('FROM item_reserve ir')));
  assert.ok(queries.some((sql) => sql.includes('COALESCE(ir.price_day, i.price_day)')));
  assert.ok(queries.every((sql) => !sql.includes('i.ipvc_ref')));
  assert.deepEqual(details.reserve_itens[0].item, {
    id: 5,
    nome: 'Camera',
    model: 'Modelo',
    price_day: 2.5,
  });
});

test('middleware de reservas permite perfis 1 e 2 e rejeita os restantes', () => {
  const middleware = requireUserTypes(1, 2);
  for (const userTypeId of [1, '2']) {
    let continued = false;
    middleware({ user: { user_type_id: userTypeId } }, createResponse(), () => { continued = true; });
    assert.equal(continued, true);
  }

  const response = createResponse();
  let continued = false;
  middleware({ user: { user_type_id: 4 } }, response, () => { continued = true; });
  assert.equal(response.statusCode, 403);
  assert.equal(continued, false);
});

test('autoriza reserva pendente e aplica o custo estimado na transação', async () => {
  const db = createDatabase({
    id: 8,
    reserve_state_id: 1,
    cost: '5.00',
    estimated_cost: '18.50',
    cost_center_id: 4,
  });
  const controller = createAdminReservationController(db);
  const response = createResponse();

  await controller.authorize({ params: { id: '8' } }, response);

  assert.equal(response.statusCode, 200);
  assert.ok(db.calls.some(({ sql, params }) =>
    sql.startsWith('UPDATE cost_centers') && params.join(',') === '5,18.5,5,18.5,4'));
  assert.ok(db.calls.some(({ sql, params }) =>
    sql.startsWith('UPDATE reserves SET reserve_state_id = 2') && params[0] === 8));
  assert.ok(db.calls.some(({ sql }) => sql === 'COMMIT'));
  assert.ok(db.calls.some(({ sql }) => sql === 'RELEASE'));
});

test('recusa apenas reservas pendentes e remove os custos e unidades atribuídas', async () => {
  const db = createDatabase({
    id: 8,
    reserve_state_id: 1,
    cost: '12.00',
    is_paid: 0,
    cost_center_id: 4,
  });
  const decisions = [];
  const notifications = {
    notifyInBackground(_description, task) { task(); },
    async notifyRequesterOfDecision(payload) { decisions.push(payload); },
  };
  const controller = createAdminReservationController(db, undefined, notifications);
  const response = createResponse();

  await controller.decline({ params: { id: '8' } }, response);

  assert.equal(response.statusCode, 200);
  assert.ok(db.calls.some(({ sql }) => sql.startsWith('DELETE iur FROM item_unity_reserve')));
  assert.ok(db.calls.some(({ sql }) => sql.startsWith('DELETE kur FROM kit_unity_reserve')));
  assert.ok(db.calls.some(({ sql, params }) =>
    sql.startsWith('UPDATE cost_centers') && params.join(',') === '12,0,12,4'));
  assert.ok(db.calls.some(({ sql, params }) =>
    sql.startsWith('UPDATE reserves SET reserve_state_id = 3, cost = 0') && params[0] === 8));
  assert.ok(db.calls.some(({ sql }) => sql === 'COMMIT'));
  assert.deepEqual(decisions, [{ reservationId: 8, approved: false }]);
});

test('não permite recusar reservas que já não estão pendentes', async () => {
  for (const state of [2, 3, 7]) {
    const db = createDatabase({ id: 8, reserve_state_id: state, cost: '12.00', cost_center_id: 4 });
    const decisions = [];
    const controller = createAdminReservationController(db, undefined, {
      notifyInBackground(_description, task) { task(); },
      async notifyRequesterOfDecision(payload) { decisions.push(payload); },
    });
    const response = createResponse();

    await controller.decline({ params: { id: '8' } }, response);

    assert.equal(response.statusCode, 409);
    assert.match(response.body.message, /Apenas reservas pendentes/);
    assert.ok(db.calls.some(({ sql }) => sql === 'ROLLBACK'));
    assert.ok(!db.calls.some(({ sql }) => sql.startsWith('DELETE iur FROM item_unity_reserve')));
    assert.ok(!db.calls.some(({ sql }) => sql.startsWith('UPDATE cost_centers')));
    assert.ok(!db.calls.some(({ sql }) => sql.startsWith('UPDATE reserves SET reserve_state_id = 3')));
    assert.deepEqual(decisions, []);
  }
});

test('liberta unidades atribuídas e reverte dívida ao cancelar reserva', async () => {
  const db = createDatabase({
    id: 8,
    reserve_state_id: 2,
    cost: '12.00',
    is_paid: 0,
    cost_center_id: 4,
  });
  const controller = createAdminReservationController(db);
  const response = createResponse();

  await controller.cancel({ params: { id: '8' } }, response);

  assert.equal(response.statusCode, 200);
  assert.ok(db.calls.some(({ sql }) => sql.startsWith('DELETE iur FROM item_unity_reserve')));
  assert.ok(db.calls.some(({ sql }) => sql.startsWith('DELETE kur FROM kit_unity_reserve')));
  assert.ok(db.calls.some(({ sql, params }) =>
    sql.startsWith('UPDATE cost_centers') && params.join(',') === '12,0,12,4'));
  assert.ok(db.calls.some(({ sql }) => sql.includes('reserve_state_id = 10, cost = 0')));
  assert.ok(db.calls.some(({ sql }) => sql === 'COMMIT'));
});

test('marca reserva como paga e abate o valor na dívida do centro de custos', async () => {
  const db = createDatabase({
    id: 8,
    reserve_state_id: 5,
    cost: '12.00',
    is_paid: '0',
    cost_center_id: 4,
  });
  const controller = createAdminReservationController(db);
  const response = createResponse();

  await controller.pay({ params: { id: '8' } }, response);

  assert.equal(response.statusCode, 200);
  assert.ok(db.calls.some(({ sql }) => sql === 'UPDATE reserves SET is_paid = 1 WHERE id = ?'));
  assert.ok(db.calls.some(({ sql, params }) =>
    sql.startsWith('UPDATE cost_centers') && params.join(',') === '12,4'));
  assert.ok(db.calls.some(({ sql }) => sql === 'COMMIT'));
});

test('rejeita atribuição de unidades físicas duplicadas antes de abrir transação', async () => {
  const db = createDatabase({ id: 8, reserve_state_id: 2 });
  const controller = createAdminReservationController(db);
  const response = createResponse();

  await controller.deliver({
    params: { id: '8' },
    body: { atribuicao: { 3: [10, 10] } },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.match(response.body.message, /mais do que uma vez/);
  assert.equal(db.calls.length, 0);
});

test('rejeita IDs de item repetidos em linhas de reserva diferentes', async () => {
  const db = createDatabase({ id: 8, reserve_state_id: 2 });
  const controller = createAdminReservationController(db);
  const response = createResponse();

  await controller.deliver({
    params: { id: '8' },
    body: { atribuicao: { 3: [10], 4: [10] } },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.match(response.body.message, /mesmo item mais do que uma vez/);
  assert.equal(db.calls.length, 0);
});

test('rejeita referências LIA ou IPVC repetidas entre unidades de itens e kits', async () => {
  for (const duplicateField of ['lia_code', 'ipvc_ref']) {
    const calls = [];
    const connection = {
      async query(sql) {
        calls.push(sql);
        if (sql.startsWith('SELECT * FROM reserves')) {
          return [[{
            id: 8,
            reserve_state_id: 2,
            start_date: '2026-12-28',
            end_date: '2026-12-28',
          }]];
        }
        if (sql.startsWith('SELECT id, item_id, quantity FROM item_reserve')) {
          return [[{ id: 3, item_id: 5, quantity: 1 }]];
        }
        if (sql.startsWith('SELECT id, kit_id, quantity FROM kit_reserve')) {
          return [[{ id: 4, kit_id: 6, quantity: 1 }]];
        }
        if (sql.startsWith('SELECT COUNT(*) AS count FROM item_unity_reserve')) return [[{ count: 0 }]];
        if (sql.startsWith('SELECT COUNT(*) AS count FROM kit_unity_reserve')) return [[{ count: 0 }]];
        if (sql.startsWith('SELECT id, lia_code, ipvc_ref FROM item_unity')) {
          return [[{ id: 10, lia_code: 'LIA-1', ipvc_ref: 'IPVC-1' }]];
        }
        if (sql.startsWith('SELECT id, lia_code, ipvc_ref FROM kit_unity')) {
          return [[{
            id: 20,
            lia_code: duplicateField === 'lia_code' ? 'lia-1' : 'KIT-1',
            ipvc_ref: duplicateField === 'ipvc_ref' ? 'ipvc-1' : 'KIT-IPVC-1',
          }]];
        }
        return [[]];
      },
      async beginTransaction() { calls.push('BEGIN'); },
      async commit() { calls.push('COMMIT'); },
      async rollback() { calls.push('ROLLBACK'); },
      release() { calls.push('RELEASE'); },
    };
    const db = { calls, async getConnection() { return connection; } };
    const controller = createAdminReservationController(db, () => new Date(2026, 11, 28));
    const response = createResponse();

    await controller.deliver({
      params: { id: '8' },
      body: { atribuicao: { 3: [10] }, atribuicao_kit: { 4: [20] } },
    }, response);

    assert.equal(response.statusCode, 422);
    assert.match(response.body.message, new RegExp(duplicateField === 'lia_code' ? 'LIA' : 'IPVC'));
    assert.ok(calls.includes('ROLLBACK'));
    assert.equal(calls.some((sql) => typeof sql === 'string' && sql.startsWith('INSERT INTO')), false);
  }
});

test('impede a entrega antes ou depois do período autorizado', async () => {
  for (const [startDate, endDate] of [
    ['2026-12-29', '2026-12-30'],
    ['2026-12-26', '2026-12-27'],
  ]) {
    const db = createDatabase({
      id: 8,
      reserve_state_id: 2,
      start_date: startDate,
      end_date: endDate,
    });
    const controller = createAdminReservationController(db, () => new Date(2026, 11, 28));
    const response = createResponse();

    await controller.deliver({
      params: { id: '8' },
      body: { atribuicao: { 3: [10] } },
    }, response);

    assert.equal(response.statusCode, 409);
    assert.match(response.body.message, /durante o período autorizado/);
    assert.ok(db.calls.some(({ sql }) => sql === 'ROLLBACK'));
    assert.equal(db.calls.some(({ sql }) => sql.startsWith('INSERT INTO')), false);
    assert.equal(db.calls.some(({ sql }) => sql.includes('delivery_date')), false);
  }
});

// Recebe em 2026-12-28 uma reserva entregue com a peça 10 e o kit 20
async function receiveReservation(endDate, body) {
  const calls = [];
  const connection = {
    async query(sql, params = []) {
      calls.push({ sql, params });
      if (sql.startsWith('SELECT * FROM reserves')) {
        return [[{ id: 8, reserve_state_id: 7, end_date: endDate }]];
      }
      if (sql.startsWith('SELECT iu.id')) return [[{ id: 10, kit_unity_id: null }]];
      if (sql.startsWith('SELECT ku.id')) return [[{ id: 20 }]];
      return [{}];
    },
    async beginTransaction() { calls.push({ sql: 'BEGIN' }); },
    async commit() { calls.push({ sql: 'COMMIT' }); },
    async rollback() { calls.push({ sql: 'ROLLBACK' }); },
    release() {},
  };
  const db = { async getConnection() { return connection; } };
  const controller = createAdminReservationController(db, () => new Date(2026, 11, 28));
  const response = createResponse();
  await controller.receive({ params: { id: '8' }, body }, response);
  return { calls, response, updates: calls.filter(({ sql }) => sql.startsWith('UPDATE reserves')) };
}

test('receber sem danos devolve e finaliza a reserva na mesma transação', async () => {
  for (const [endDate, state] of [['2026-12-28', 5], ['2026-12-27', 6]]) {
    const { calls, response, updates } = await receiveReservation(endDate, {});

    assert.equal(response.statusCode, 200);
    assert.match(response.body.message, /fica concluída/);
    assert.equal(updates.length, 1);
    assert.deepEqual(updates[0].params, ['2026-12-28', null, state, 8]);
    assert.equal(calls.filter(({ sql }) => sql === 'BEGIN').length, 1);
    assert.equal(calls.at(-1).sql, 'COMMIT');
    assert.ok(calls.some(({ sql, params }) => sql.startsWith('UPDATE item_unity ') && params[0] === 1 && params[2] === 10));
    assert.ok(calls.some(({ sql, params }) => sql.startsWith('UPDATE kit_unity ') && params[0] === 1 && params[2] === 20));
  }
});

test('receber com uma peça ou um kit danificado deixa a reserva por finalizar', async () => {
  for (const [body, table, unitId] of [
    [{ broken_items: ['10'] }, 'UPDATE item_unity ', 10],
    [{ broken_kits: ['20'] }, 'UPDATE kit_unity ', 20],
  ]) {
    for (const [endDate, state] of [['2026-12-28', 8], ['2026-12-27', 9]]) {
      const { calls, response, updates } = await receiveReservation(endDate, body);

      assert.equal(response.statusCode, 200);
      assert.equal(response.body.message, 'Material recebido e estados sincronizados com sucesso!');
      assert.equal(updates.length, 1);
      assert.deepEqual(updates[0].params, ['2026-12-28', null, state, 8]);
      assert.ok(calls.some(({ sql, params }) => sql.startsWith(table) && params[0] === 4 && params[2] === unitId));
    }
  }
});

test('receber com descrição e nada marcado deixa a reserva por finalizar', async () => {
  for (const [endDate, state] of [['2026-12-28', 8], ['2026-12-27', 9]]) {
    const { response, updates } = await receiveReservation(endDate, { return_notes: 'A câmara caiu' });

    assert.equal(response.statusCode, 200);
    assert.equal(response.body.message, 'Material recebido e estados sincronizados com sucesso!');
    assert.equal(updates.length, 1);
    assert.deepEqual(updates[0].params, ['2026-12-28', 'A câmara caiu', state, 8]);
  }
});

test('finalizar continua a fechar reservas já devolvidas', async () => {
  for (const [currentState, endDate, state] of [[8, '2026-12-28', 5], [9, '2026-12-27', 6]]) {
    const db = createDatabase({ id: 8, reserve_state_id: currentState, end_date: endDate });
    const controller = createAdminReservationController(db, () => new Date(2026, 11, 28));
    const response = createResponse();

    await controller.finalize({ params: { id: '8' } }, response);

    assert.equal(response.statusCode, 200);
    assert.deepEqual(db.calls.find(({ sql }) => sql.startsWith('UPDATE reserves')).params, [state, 8]);
  }
});

test('permite entregar material nos dias inicial e final do período autorizado', async () => {
  const today = '2026-12-28';
  for (const [startDate, endDate] of [
    [today, '2026-12-30'],
    ['2026-12-26', today],
  ]) {
    const db = createDeliverableDatabase({
      id: 8,
      reserve_state_id: 2,
      start_date: startDate,
      end_date: endDate,
    });
    const controller = createAdminReservationController(db, () => new Date(2026, 11, 28));
    const response = createResponse();

    await controller.deliver({
      params: { id: '8' },
      body: { atribuicao: { 3: [10] } },
    }, response);

    assert.equal(response.statusCode, 200);
    assert.ok(db.calls.some(({ sql, params }) =>
      sql.includes('delivery_date') && params[0] === today));
    assert.ok(db.calls.some(({ sql }) => sql === 'COMMIT'));
  }
});
