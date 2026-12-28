const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const {
  verificarDisponibilidade,
  listarReservasEspaco,
  criarPosto,
  criarReservaEspaco,
} = require('../src/controllers/lia-space.controller');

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

test('verificarDisponibilidade rejeita sobreposição de datas no posto', async (t) => {
  const originalQuery = pool.query;
  pool.query = async (sql) => {
    if (sql.includes('FROM lia_spaces')) return [[{ id: 3, space_code: 'P1' }]];
    if (sql.includes('FROM lia_space_space_reserve')) return [[{ id: 10 }]];
    return [[]];
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await verificarDisponibilidade({
    body: { spaceID: 'P1', start_date: '2026-06-01', end_date: '2026-06-10' },
  }, response);

  assert.equal(response.statusCode, 200);
  assert.deepEqual(response.body, { available: false });
});

test('listarReservasEspaco não consulta a coluna color inexistente em users', async (t) => {
  const originalQuery = pool.query;
  pool.query = async (sql) => {
    if (sql === 'SELECT * FROM space_reserves') {
      return [[{
        id: 12,
        space_code: 'P1',
        occupant_id: 7,
        description: 'Reserva de teste',
        start_date: '2026-12-01',
        end_date: '2026-12-02',
      }]];
    }
    if (sql === 'SELECT id, name, email FROM users') {
      return [[{ id: 7, name: 'Bolseiro', email: 'bolseiro@example.test' }]];
    }
    if (sql.includes('FROM space_reserve_user')) {
      return [[{ space_reserve_id: 12, user_id: 7 }]];
    }
    throw new Error(`Consulta inesperada: ${sql}`);
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await listarReservasEspaco({ query: {} }, response);

  assert.equal(response.statusCode, 200);
  assert.deepEqual(response.body.data.users, [
    { id: 7, name: 'Bolseiro', email: 'bolseiro@example.test' },
  ]);
  assert.deepEqual(response.body.data.reservas[0].users, [
    { id: 7, name: 'Bolseiro' },
  ]);
});

test('criarPosto bloqueia item já associado a outro posto', async (t) => {
  const originalGetConnection = pool.getConnection;
  let rolledBack = false;
  pool.getConnection = async () => ({
    beginTransaction: async () => {},
    rollback: async () => { rolledBack = true; },
    commit: async () => {},
    release: () => {},
    query: async (sql) => {
      if (sql.includes('SELECT id FROM space_items')) return [[{ id: 99 }]];
      return [[]];
    },
  });
  t.after(() => { pool.getConnection = originalGetConnection; });

  const response = createResponse();
  await criarPosto({
    params: { spaceCode: 'P2' },
    body: {
      description: 'Posto 2',
      pc: 'PC-2',
      teclado: 'T-2',
      rato: 'R-2',
      lia_code: 'LIA-P2',
      cost: 50,
      itens: ['Monitor'],
      lia_codes: ['LIA-MON-1'],
    },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.equal(rolledBack, true);
});

test('criarReservaEspaco recusa centro de custo inativo com a mensagem existente', async (t) => {
  const statements = [];
  let rolledBack = false;
  const connection = {
    beginTransaction: async () => {},
    commit: async () => {},
    rollback: async () => { rolledBack = true; },
    release: () => {},
    query: async (sql) => {
      statements.push(sql);
      if (sql.includes('FROM lia_spaces')) return [[{ id: 4 }]];
      if (sql.includes('FROM users')) return [[{ id: 7 }]];
      if (sql.includes('FROM cost_centers')) return [[]];
      return [{ insertId: 1 }];
    },
  };
  const originalGetConnection = pool.getConnection;
  pool.getConnection = async () => connection;
  t.after(() => { pool.getConnection = originalGetConnection; });
  const response = createResponse();

  await criarReservaEspaco({
    params: { spaceId: '4' },
    body: { description: 'Reserva', cost_center_id: 3, occupant_id: 7 },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.equal(response.body.message, 'Centro de custo inválido.');
  assert.equal(rolledBack, true);
  assert.ok(statements.some((sql) => sql.includes('FROM cost_centers') && sql.includes('active = 1')));
  assert.ok(!statements.some((sql) => sql.startsWith('INSERT INTO space_reserves')));
});
