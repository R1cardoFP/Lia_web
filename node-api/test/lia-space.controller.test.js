const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const {
  verificarDisponibilidade,
  criarPosto,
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
