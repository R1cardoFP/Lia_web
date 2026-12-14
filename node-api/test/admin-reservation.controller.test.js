const assert = require('node:assert/strict');
const { test } = require('node:test');
const {
  createAdminReservationController,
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

test('admin role middleware allows user types 1 and 2 and rejects others', () => {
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

test('authorizes a pending reservation and applies its estimated cost atomically', async () => {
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

test('releases assignments and reverts unpaid cost when cancelling', async () => {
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

test('marks a reservation paid and subtracts its cost from the cost-center debt', async () => {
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

test('rejects duplicate physical unit assignments before opening a transaction', async () => {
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
