const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const { listarCentrosCusto, listarCiclicas } = require('../src/controllers/cost-center.controller');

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

test('lista centros de custo disponíveis', async (t) => {
  const originalQuery = pool.query;
  let executedSql = '';
  let executedParams;
  pool.query = async (sql, params) => {
    executedSql = sql;
    executedParams = params;
    return [[{ id: 1, name: 'Sem Centro de Custo' }, { id: 2, name: 'ESTG - ECGM' }]];
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await listarCentrosCusto({ user: { id: 7, user_type_id: 4 } }, response);

  assert.equal(response.statusCode, 200);
  assert.match(executedSql, /cc\.active = 1/);
  assert.match(executedSql, /ORDER BY cc\.id ASC/);
  assert.deepEqual(executedParams, [7]);
  assert.deepEqual(response.body, {
    status: 'success',
    data: [{ id: 1, name: 'Sem Centro de Custo' }, { id: 2, name: 'ESTG - ECGM' }],
  });
});

test('lista opções cíclicas ordenadas por identificador', async (t) => {
  const originalQuery = pool.query;
  let executedSql = '';
  pool.query = async (sql) => {
    executedSql = sql;
    return [[{ id: 1, dia_semana: 'Não cíclica' }, { id: 2, dia_semana: 'Segunda-feira' }]];
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await listarCiclicas({}, response);

  assert.equal(response.statusCode, 200);
  assert.ok(executedSql.includes('ORDER BY id ASC'));
  assert.equal(response.body.data.length, 2);
});

test('devolve erro 500 quando falha a consulta de centros de custo', async (t) => {
  const originalQuery = pool.query;
  const originalError = console.error;
  pool.query = async () => { throw new Error('Falha de ligação'); };
  console.error = () => {};
  t.after(() => {
    pool.query = originalQuery;
    console.error = originalError;
  });

  const response = createResponse();
  await listarCentrosCusto({ user: { id: 7 } }, response);

  assert.equal(response.statusCode, 500);
  assert.equal(response.body.status, 'error');
});
