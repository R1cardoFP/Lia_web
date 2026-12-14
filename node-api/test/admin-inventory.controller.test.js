const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const {
  createItem, createKit, updateKitUnit, annulKitUnit,
} = require('../src/controllers/admin-inventory.controller');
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

function transactionConnection(query) {
  const statements = [];
  return {
    statements,
    async beginTransaction() { statements.push('BEGIN'); },
    async commit() { statements.push('COMMIT'); },
    async rollback() { statements.push('ROLLBACK'); },
    async release() {},
    async query(sql, values = []) {
      statements.push(sql);
      return query(sql, values);
    },
  };
}

test('allows only the existing inventory admin roles', () => {
  const guard = requireUserTypes(1, 2);
  const response = createResponse();
  let continued = false;
  guard({ user: { user_type_id: 4 } }, response, () => { continued = true; });
  assert.equal(response.statusCode, 403);
  assert.equal(continued, false);

  guard({ user: { user_type_id: 2 } }, createResponse(), () => { continued = true; });
  assert.equal(continued, true);
});

test('creates an item and all physical units in one transaction', async (t) => {
  const original = pool.getConnection;
  const connection = transactionConnection((sql) => {
    if (sql.includes('item_categories')) return [[{ id: 2 }]];
    if (sql.includes('INSERT INTO item (')) return [{ insertId: 31 }];
    return [{ insertId: 91 }];
  });
  pool.getConnection = async () => connection;
  t.after(() => { pool.getConnection = original; });

  const response = createResponse();
  await createItem({
    user: { user_type_id: 2 },
    body: {
      item: { nome: 'Câmara', model: 'X1', categoria_id: 2, preco: 10, price_day: 2, quantity: 2 },
      units: [{ lia_code: 'LIA-1' }, { lia_code: 'LIA-2' }],
    },
  }, response);

  assert.equal(response.statusCode, 201);
  assert.equal(connection.statements[0], 'BEGIN');
  assert.equal(connection.statements.at(-1), 'COMMIT');
  assert.equal(connection.statements.filter((sql) => sql.includes('INSERT INTO item_unity')).length, 2);
});

test('rolls back kit creation when any selected physical item is already assigned', async (t) => {
  const original = pool.getConnection;
  const connection = transactionConnection((sql) => {
    if (sql.includes('INSERT INTO kits')) return [{ insertId: 5 }];
    if (sql.includes('FROM item_unity')) return [[{ id: 8, item_unity_state_id: 1, kit_unity_id: 12 }]];
    return [{ insertId: 0 }];
  });
  pool.getConnection = async () => connection;
  t.after(() => { pool.getConnection = original; });

  const response = createResponse();
  await createKit({
    user: { user_type_id: 1 },
    body: {
      kit: { name: 'Kit', description: 'Desc', price: 1, price_day: 1, quantity: 1 },
      units: [{ lia_code: 'KIT-1', items: [8] }],
    },
  }, response);

  assert.equal(response.statusCode, 409);
  assert.equal(connection.statements.at(-1), 'ROLLBACK');
  assert.equal(connection.statements.includes('COMMIT'), false);
});

test('updates kit contents atomically and hides kits containing unavailable items', async (t) => {
  const original = pool.getConnection;
  const connection = transactionConnection((sql) => {
    if (sql.includes('SELECT id, kit_id FROM kit_unity')) return [[{ id: 4, kit_id: 9 }]];
    if (sql.includes('SELECT id FROM kit_unity')) return [[]];
    if (sql.includes('SELECT id, item_unity_state_id, kit_unity_id')) {
      return [[{ id: 8, item_unity_state_id: 4, kit_unity_id: null }]];
    }
    return [{ affectedRows: 1 }];
  });
  pool.getConnection = async () => connection;
  t.after(() => { pool.getConnection = original; });

  const response = createResponse();
  await updateKitUnit({
    user: { user_type_id: 1 },
    params: { id: 4 },
    body: {
      lia_code: 'KIT-4',
      ipvc_ref: null,
      kit_unity_state_id: 1,
      items_kept: [8],
    },
  }, response);

  assert.equal(response.body.data.forced_hidden, true);
  assert.equal(connection.statements.at(-1), 'COMMIT');
  assert.ok(connection.statements.some((sql) => sql.includes('UPDATE item_unity SET kit_unity_id = NULL')));
});

test('annuls a kit unit atomically and returns its components to free stock', async (t) => {
  const original = pool.getConnection;
  const connection = transactionConnection((sql) => {
    if (sql.includes('SELECT id, kit_id')) return [[{ id: 4, kit_id: 9, kit_unity_state_id: 1 }]];
    return [{ affectedRows: 1 }];
  });
  pool.getConnection = async () => connection;
  t.after(() => { pool.getConnection = original; });

  const response = createResponse();
  await annulKitUnit({ user: { user_type_id: 1 }, params: { id: 4 } }, response);

  assert.equal(response.body.status, 'success');
  assert.equal(connection.statements.at(-1), 'COMMIT');
  assert.ok(connection.statements.some((sql) => sql.includes('UPDATE kits SET quantity')));
  assert.ok(connection.statements.some((sql) => sql.includes('UPDATE item_unity SET kit_unity_id = NULL')));
});
