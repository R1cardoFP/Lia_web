const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const controller = require('../src/controllers/admin-data.controller');
const { requireUserTypes } = require('../src/middleware/require-user-types.middleware');

function createResponse() {
  return {
    statusCode: 200,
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

function installQuery(t, query) {
  const originalQuery = pool.query;
  pool.query = query;
  t.after(() => {
    pool.query = originalQuery;
  });
}

test('guarda o caminho da imagem carregada ao criar uma categoria', async (t) => {
  const calls = [];
  installQuery(t, async (sql, params) => {
    calls.push({ sql, params });
    if (sql.startsWith('INSERT INTO item_categories')) return [{ insertId: 12 }];
    if (sql.startsWith('SELECT id, description, image FROM item_categories WHERE id')) {
      return [[{ id: 12, description: 'Categoria', image: 'images/categories/categoria.jpg' }]];
    }
    return [[]];
  });
  const response = createResponse();

  await controller.criarCategoria({
    body: { description: 'Categoria', image: 'images/categories/categoria.jpg' },
  }, response);

  assert.equal(response.statusCode, 201);
  assert.deepEqual(calls[0].params, ['Categoria', 'images/categories/categoria.jpg']);
  assert.equal(response.body.data.image, 'images/categories/categoria.jpg');
});

test('rejeita caminhos ou extensões inválidas na imagem da categoria', async (t) => {
  installQuery(t, async () => {
    throw new Error('Imagem inválida não deve consultar a base de dados.');
  });

  for (const image of ['images/categories/animacao.gif', '../secret.png', 'profiles/avatar.jpg']) {
    const response = createResponse();
    await controller.criarCategoria({ body: { description: 'Áudio', image } }, response);
    assert.equal(response.statusCode, 422);
    assert.ok(response.body.errors.image.length > 0);
  }
});

test('impede eliminar uma categoria que ainda tenha itens associados', async (t) => {
  const statements = [];
  installQuery(t, async (sql) => {
    statements.push(sql);
    return [[{ id: 8 }]];
  });
  const response = createResponse();

  await controller.eliminarCategoria({ params: { id: '3' } }, response);

  assert.equal(response.statusCode, 409);
  assert.equal(response.body.message, 'Existem itens com esta categoria!');
  assert.equal(statements.length, 1);
});

test('impede alterar o perfil do último gestor do sistema', async (t) => {
  let updateAttempted = false;
  installQuery(t, async (sql) => {
    if (sql.startsWith('SELECT id, user_type_id FROM users')) return [[{ id: 4, user_type_id: 1 }]];
    if (sql.startsWith('SELECT COUNT(*)')) return [[{ total: 1 }]];
    if (sql.startsWith('UPDATE users')) updateAttempted = true;
    return [[]];
  });
  const response = createResponse();

  await controller.atualizarTipoUtilizador({
    params: { id: '4' },
    body: { user_type_id: 2 },
  }, response);

  assert.equal(response.statusCode, 409);
  assert.equal(updateAttempted, false);
  assert.match(response.body.message, /pelo menos 1 gestor/);
});

test('criação de disponibilidade entre datas ignora fins de semana e agrupa intervalo', async (t) => {
  const inserts = [];
  installQuery(t, async (sql, params) => {
    if (sql.startsWith('SELECT id FROM disponibilidade')) return [[]];
    if (sql.startsWith('INSERT INTO disponibilidade')) inserts.push(params);
    return [{ affectedRows: 1 }];
  });
  const response = createResponse();

  await controller.criarDisponibilidade({
    body: {
      tipo: 'entredatas',
      descricao: '09:00-17:00',
      data_inicio: '2026-12-11',
      data_fim: '2026-12-15',
    },
  }, response);

  assert.equal(response.statusCode, 201);
  assert.deepEqual(inserts.map((row) => row[0]), ['2026-12-11', '2026-12-14', '2026-12-15']);
  assert.deepEqual(inserts.map((row) => row[2]), ['2026-12-18', '2026-12-21', '2026-12-22']);
  assert.ok(inserts.every((row) => row[3] === '11/12/2026 até 15/12/2026'));
});

test('middleware de administração bloqueia utilizadores sem perfil de gestor', () => {
  const middleware = requireUserTypes(1);
  const response = createResponse();
  let nextCalled = false;

  middleware({ user: { user_type_id: 2 } }, response, () => {
    nextCalled = true;
  });

  assert.equal(response.statusCode, 403);
  assert.equal(nextCalled, false);
});
