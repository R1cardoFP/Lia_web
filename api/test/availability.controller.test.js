const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const { listarDisponibilidade } = require('../src/controllers/availability.controller');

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

test('rejeita filtro com mês ou ano inválido antes de consultar a base de dados', async (t) => {
  const originalQuery = pool.query;
  pool.query = async () => { throw new Error('Filtro inválido não deve consultar a base de dados.'); };
  t.after(() => { pool.query = originalQuery; });

  for (const query of [{ month: '13', year: '2026' }, { month: '5', year: '1900' }, { month: '5' }]) {
    const response = createResponse();
    await listarDisponibilidade({ query }, response);
    assert.equal(response.statusCode, 422);
    assert.equal(response.body.status, 'error');
  }
});

test('filtra disponibilidade por mês e ano e normaliza datas', async (t) => {
  const originalQuery = pool.query;
  let capturedParams = null;
  pool.query = async (_sql, params) => {
    capturedParams = params;
    return [[
      { data: new Date(2026, 11, 14), descricao: '09:00 - 12:00' },
      { data: '2026-12-15 00:00:00', descricao: '14:00 - 17:00' },
    ]];
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await listarDisponibilidade({ query: { month: '12', year: '2026' } }, response);

  assert.equal(response.statusCode, 200);
  assert.deepEqual(capturedParams, [12, 2026]);
  assert.deepEqual(response.body, {
    status: 'success',
    data: [
      { data: '2026-12-14', descricao: '09:00 - 12:00' },
      { data: '2026-12-15', descricao: '14:00 - 17:00' },
    ],
  });
});

test('lista horários futuros não expirados quando não há filtro mensal', async (t) => {
  const originalQuery = pool.query;
  let executedSql = '';
  pool.query = async (sql) => {
    executedSql = sql;
    return [[{ data: '2026-12-28', descricao: '10:00 - 13:00' }]];
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await listarDisponibilidade({ query: {} }, response);

  assert.equal(response.statusCode, 200);
  assert.ok(executedSql.includes('CURDATE()'));
  assert.deepEqual(response.body.data, [{ data: '2026-12-28', descricao: '10:00 - 13:00' }]);
});
