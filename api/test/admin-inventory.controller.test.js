const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const {
  createItem, createKit, updateKitUnit, annulKitUnit, kitUnitDetail,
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

test('permite apenas os perfis autorizados na gestão de inventário', () => {
  const guard = requireUserTypes(1, 2);
  const response = createResponse();
  let continued = false;
  guard({ user: { user_type_id: 4 } }, response, () => { continued = true; });
  assert.equal(response.statusCode, 403);
  assert.equal(continued, false);

  guard({ user: { user_type_id: 2 } }, createResponse(), () => { continued = true; });
  assert.equal(continued, true);
});

test('cria um item e todas as unidades físicas numa única transação', async (t) => {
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

test('explica que referências de unidades de item têm de ser únicas', async (t) => {
  const original = pool.getConnection;
  const connection = transactionConnection((sql) => {
    if (sql.includes('item_categories')) return [[{ id: 2 }]];
    if (sql.includes('SELECT id FROM item_unity')) return [[{ id: 9 }]];
    return [{ insertId: 31 }];
  });
  pool.getConnection = async () => connection;
  t.after(() => { pool.getConnection = original; });

  const response = createResponse();
  await createItem({
    user: { user_type_id: 2 },
    body: {
      item: { nome: 'Câmara', model: 'X1', categoria_id: 2, preco: 10, price_day: 2, quantity: 1 },
      units: [{ lia_code: 'LIA-1', ipvc_ref: 'IPVC-1' }],
    },
  }, response);

  assert.equal(response.statusCode, 409);
  assert.match(response.body.message, /referências IPVC.*têm de ser diferentes/);
  assert.equal(connection.statements.at(-1), 'ROLLBACK');
});

test('faz rollback na criação de kit quando alguma peça física já está atribuída', async (t) => {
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

test('atualiza peças do kit e oculta a mala quando contém itens indisponíveis', async (t) => {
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

test('anula unidade de kit e liberta os seus componentes para o stock livre', async (t) => {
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

test('detalhe da unidade de kit junta kit_unity_states ao listar unidades do mesmo kit', async (t) => {
  const original = pool.query;
  const sqlList = [];
  pool.query = async (sql) => {
    sqlList.push(sql);
    if (sql.includes('FROM kit_unity ku INNER JOIN kits k')) {
      return [[{ id: 4, kit_id: 9, kit_unity_state_id: 1, name: 'Kit Vídeo', price: 100, price_day: 5, quantity: 1 }]];
    }
    if (sql.includes('SELECT id, description FROM kit_unity_states')) {
      return [[{ id: 1, description: 'Ativo' }]];
    }
    if (sql.includes('LEFT JOIN kit_unity_states kus ON kus.id = ku.kit_unity_state_id')) {
      return [[{ id: 4, kit_id: 9, lia_code: 'KIT-4', state_description: 'Ativo', active_reservation_id: null }]];
    }
    return [[]];
  };
  t.after(() => { pool.query = original; });

  const response = createResponse();
  await kitUnitDetail({ params: { id: '4' } }, response);

  assert.equal(response.statusCode, null);
  assert.equal(response.body.status, 'success');
  assert.ok(sqlList.some((sql) => sql.includes('LEFT JOIN kit_unity_states kus ON kus.id = ku.kit_unity_state_id')));
});
