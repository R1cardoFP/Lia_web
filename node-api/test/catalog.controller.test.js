const assert = require('node:assert/strict');
const { test } = require('node:test');
const { catalogo, detalheItem } = require('../src/controllers/catalog.controller');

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

test('catalogo devolve 422 quando recebe datas inválidas', async () => {
  const response = createResponse();
  await catalogo({ query: { start_date: '2026-02-30', end_date: '2026-03-01' } }, response);
  assert.equal(response.statusCode, 422);
  assert.deepEqual(response.body, { status: 'error', message: 'Período de datas inválido.' });
});

test('catalogo devolve 422 quando start_date é posterior a end_date', async () => {
  const response = createResponse();
  await catalogo({ query: { start_date: '2026-05-10', end_date: '2026-05-05' } }, response);
  assert.equal(response.statusCode, 422);
  assert.deepEqual(response.body, { status: 'error', message: 'Período de datas inválido.' });
});

test('detalheItem devolve 422 quando recebe datas inválidas', async () => {
  const response = createResponse();
  await detalheItem({ params: { id: '1' }, query: { start_date: 'invalida', end_date: '2026-05-05' } }, response);
  assert.equal(response.statusCode, 422);
  assert.deepEqual(response.body, { status: 'error', message: 'Período de datas inválido.' });
});

test('detalheItem devolve 422 quando start_date é posterior a end_date', async () => {
  const response = createResponse();
  await detalheItem({ params: { id: '1' }, query: { start_date: '2026-05-10', end_date: '2026-05-05' } }, response);
  assert.equal(response.statusCode, 422);
  assert.deepEqual(response.body, { status: 'error', message: 'Período de datas inválido.' });
});
