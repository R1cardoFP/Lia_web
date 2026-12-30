const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const {
  createItem, updateItem, updateItemUnit, createKit, updateKit, updateKitUnit, annulKitUnit, kitUnitDetail,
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
  const queries = [];
  return {
    statements,
    queries,
    async beginTransaction() { statements.push('BEGIN'); },
    async commit() { statements.push('COMMIT'); },
    async rollback() { statements.push('ROLLBACK'); },
    async release() {},
    async query(sql, values = []) {
      statements.push(sql);
      queries.push({ sql, values });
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
      item: {
        nome: 'Câmara',
        model: 'X1',
        categoria_id: 2,
        preco: 10,
        price_day: 2,
        quantity: 2,
        image: 'images/itens/item-test.jpg',
      },
      units: [{ lia_code: 'LIA-1' }, { lia_code: 'LIA-2' }],
    },
  }, response);

  assert.equal(response.statusCode, 201);
  assert.equal(connection.statements[0], 'BEGIN');
  assert.equal(connection.statements.at(-1), 'COMMIT');
  assert.equal(connection.statements.filter((sql) => sql.includes('INSERT INTO item_unity')).length, 2);
  const itemInsert = connection.queries.find(({ sql }) => sql.includes('INSERT INTO item ('));
  assert.equal(itemInsert.values[8], 'images/itens/item-test.jpg');
});

test('rejeita anos com mais de quatro algarismos na aquisição antes de criar o item', async (t) => {
  const original = pool.getConnection;
  pool.getConnection = async () => { throw new Error('A validação não devia abrir uma transação.'); };
  t.after(() => { pool.getConnection = original; });

  const response = createResponse();
  await createItem({
    user: { user_type_id: 2 },
    body: {
      item: {
        nome: 'Câmara',
        model: 'X1',
        categoria_id: 2,
        preco: 10,
        price_day: 2,
        quantity: 1,
      },
      units: [{ lia_code: 'LIA-1', data_aquisicao: '12345-01-01' }],
    },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.ok(response.body.errors['data_aquisicao.0']);
});

test('rejeita ano inválido na atualização de uma unidade antes de consultar a BD', async (t) => {
  const original = pool.query;
  pool.query = async () => { throw new Error('A validação não devia consultar a BD.'); };
  t.after(() => { pool.query = original; });

  const response = createResponse();
  await updateItemUnit({
    params: { id: 8 },
    body: {
      lia_code: 'LIA-8',
      item_unity_state_id: 1,
      data_aquisicao: '12345-01-01',
    },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.ok(response.body.errors.data_aquisicao);
});

test('rejeita ano inválido nas unidades ao atualizar um item antes de abrir transação', async (t) => {
  const original = pool.getConnection;
  pool.getConnection = async () => { throw new Error('A validação não devia abrir uma transação.'); };
  t.after(() => { pool.getConnection = original; });

  const response = createResponse();
  await updateItem({
    params: { id: 31 },
    body: {
      item: {
        nome: 'Câmara',
        model: 'X1',
        categoria_id: 2,
        preco: 10,
        price_day: 2,
        quantity: 1,
      },
      current_units: [],
      new_units: [{ lia_code: 'LIA-1', data_aquisicao: '12345-01-01' }],
    },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.ok(response.body.errors.data_aquisicao);
});

test('guarda no registo do kit o caminho relativo da imagem carregada', async (t) => {
  const original = pool.getConnection;
  const connection = transactionConnection((sql) => {
    if (sql.includes('INSERT INTO kits')) return [{ insertId: 5 }];
    if (sql.includes('SELECT id, item_unity_state_id, kit_unity_id')) {
      return [[{ id: 8, item_unity_state_id: 1, kit_unity_id: null }]];
    }
    if (sql.includes('INSERT INTO kit_unity')) return [{ insertId: 12 }];
    return [{ affectedRows: 1 }];
  });
  pool.getConnection = async () => connection;
  t.after(() => { pool.getConnection = original; });

  const response = createResponse();
  await createKit({
    user: { user_type_id: 1 },
    body: {
      kit: {
        name: 'Kit',
        description: 'Desc',
        price: 10,
        price_day: 2,
        quantity: 1,
        image: 'images/kits/kit-test.jpg',
      },
      units: [{ lia_code: 'KIT-1', items: [8] }],
    },
  }, response);

  assert.equal(response.statusCode, 201);
  const kitInsert = connection.queries.find(({ sql }) => sql.includes('INSERT INTO kits'));
  assert.equal(kitInsert.values[5], 'images/kits/kit-test.jpg');
});

test('guarda no artigo personalizado o caminho da nova imagem', async (t) => {
  const original = pool.getConnection;
  const connection = transactionConnection((sql) => {
    if (sql.includes('SELECT i.*, c.description')) {
      return [[{ id: 31, categoria_id: 2, nome: 'Câmara', model: 'X1' }]];
    }
    if (sql.includes('SELECT id FROM item_unity WHERE item_id')) return [[{ id: 8 }]];
    if (sql.includes('item_categories')) return [[{ id: 2 }]];
    return [[]];
  });
  pool.getConnection = async () => connection;
  t.after(() => { pool.getConnection = original; });

  const response = createResponse();
  await updateItem({
    user: { user_type_id: 2 },
    params: { id: 31 },
    body: {
      item: {
        nome: 'Câmara',
        model: 'X1',
        categoria_id: 2,
        preco: 100,
        price_day: 4.99,
        quantity: 1,
        image: 'images/itens/custom-item.jpg',
      },
      current_units: [{ id: 8, lia_code: 'LIA-8' }],
      new_units: [],
    },
  }, response);

  assert.equal(response.body.status, 'success');
  const imageUpdate = connection.queries.find(({ sql }) => sql === 'UPDATE item SET image = ?, updated_at = NOW() WHERE id = ?');
  assert.deepEqual(imageUpdate.values, ['images/itens/custom-item.jpg', 31]);
});

test('guarda no kit personalizado o caminho da nova imagem', async (t) => {
  const original = pool.query;
  const calls = [];
  pool.query = async (sql, values) => {
    calls.push({ sql, values });
    if (sql.startsWith('SELECT id FROM kits')) return [[{ id: 5 }]];
    return [{ affectedRows: 1 }];
  };
  t.after(() => { pool.query = original; });

  const response = createResponse();
  await updateKit({
    params: { id: 5 },
    body: {
      kit: {
        name: 'Kit',
        description: 'Desc',
        price: 100,
        price_day: 20,
        image: 'images/kits/custom-kit.jpg',
      },
    },
  }, response);

  assert.equal(response.body.status, 'success');
  assert.equal(calls[0].values[4], 'images/kits/custom-kit.jpg');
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

async function updateKitWithUnavailableItem(t, requestedState) {
  const original = pool.getConnection;
  const connection = transactionConnection((sql) => {
    if (sql.includes('SELECT id, kit_id FROM kit_unity')) return [[{ id: 4, kit_id: 9 }]];
    if (sql.includes('SELECT id FROM kit_unity')) return [[]];
    if (sql.includes('SELECT id, item_unity_state_id, kit_unity_id')) {
      return [[{ id: 8, item_unity_state_id: 4, kit_unity_id: 4 }]];
    }
    return [{ affectedRows: 1 }];
  });
  pool.getConnection = async () => connection;
  t.after(() => { pool.getConnection = original; });

  const response = createResponse();
  await updateKitUnit({
    user: { user_type_id: 1 },
    params: { id: 4 },
    body: { lia_code: 'KIT-4', ipvc_ref: null, kit_unity_state_id: requestedState, items_kept: [8] },
  }, response);

  assert.equal(response.body.status, 'success');
  assert.equal(connection.statements.at(-1), 'COMMIT');
  const update = connection.queries.find(({ sql }) => sql.includes('UPDATE kit_unity SET lia_code'));
  return { savedState: update.values[3], forcedHidden: response.body.data.forced_hidden };
}

test('kit pedido como manutenção com itens indisponíveis fica em manutenção e sem aviso', async (t) => {
  const result = await updateKitWithUnavailableItem(t, 4);
  assert.deepEqual(result, { savedState: 4, forcedHidden: false });
});

test('kit pedido como ativo com itens indisponíveis passa a oculto com aviso', async (t) => {
  const result = await updateKitWithUnavailableItem(t, 1);
  assert.deepEqual(result, { savedState: 2, forcedHidden: true });
});

// Grava um item de um kit e devolve o estado em que o kit fica
async function kitStateAfterItemUpdate(t, { kitState, itemState }) {
  const originalConnection = pool.getConnection;
  const originalQuery = pool.query;
  let currentKitState = kitState;
  const connection = transactionConnection((sql, values) => {
    if (sql.includes('UPDATE kit_unity SET kit_unity_state_id')) {
      const blocked = sql.includes('kit_unity_state_id <> 4') && currentKitState === 4;
      if (!blocked) [currentKitState] = values;
      return [{ affectedRows: blocked ? 0 : 1 }];
    }
    if (sql.includes('SELECT iu.*')) {
      return [[{ id: 8, item_id: 31, kit_unity_id: 4, item_unity_state_id: 1 }]];
    }
    if (sql.includes('item_unity_state_id <> 1')) return [itemState === 1 ? [] : [{ id: 8 }]];
    return [[]];
  });
  pool.query = async (sql) => (sql.startsWith('SELECT id FROM item_unity WHERE id') ? [[{ id: 8 }]] : [[]]);
  pool.getConnection = async () => connection;
  t.after(() => {
    pool.getConnection = originalConnection;
    pool.query = originalQuery;
  });

  const response = createResponse();
  await updateItemUnit({
    params: { id: 8 },
    body: { lia_code: 'LIA-8', item_unity_state_id: itemState },
  }, response);

  assert.equal(response.body.status, 'success');
  assert.equal(connection.statements.at(-1), 'COMMIT');
  return currentKitState;
}

test('gravar um item ativo não tira o kit da manutenção', async (t) => {
  assert.equal(await kitStateAfterItemUpdate(t, { kitState: 4, itemState: 1 }), 4);
});

test('gravar um item indisponível não passa a oculto um kit em manutenção', async (t) => {
  assert.equal(await kitStateAfterItemUpdate(t, { kitState: 4, itemState: 4 }), 4);
});

test('gravar um item ativo volta a ativar um kit oculto sem itens indisponíveis', async (t) => {
  assert.equal(await kitStateAfterItemUpdate(t, { kitState: 2, itemState: 1 }), 1);
});

test('gravar um item indisponível passa a oculto um kit ativo', async (t) => {
  assert.equal(await kitStateAfterItemUpdate(t, { kitState: 1, itemState: 4 }), 2);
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
