const assert = require('node:assert/strict');
const { createHash } = require('node:crypto');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const { requireSanctumToken } = require('../src/middleware/sanctum.middleware');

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

test('rejeita pedido sem header Authorization ou com formato inválido', async (t) => {
  const originalQuery = pool.query;
  pool.query = async () => { throw new Error('Token inválido não deve chegar à base de dados.'); };
  t.after(() => { pool.query = originalQuery; });

  for (const headers of [{}, { authorization: 'Bearer token-sem-id' }]) {
    const response = createResponse();
    let continued = false;
    await requireSanctumToken({ headers }, response, () => { continued = true; });
    assert.equal(continued, false);
    assert.equal(response.statusCode, 401);
    assert.deepEqual(response.body, { message: 'Unauthenticated.' });
  }
});

test('rejeita quando o hash SHA-256 do token não existe em personal_access_tokens', async (t) => {
  const originalQuery = pool.query;
  pool.query = async () => [[]];
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  let continued = false;
  await requireSanctumToken({ headers: { authorization: 'Bearer 12|segredo' } }, response, () => {
    continued = true;
  });

  assert.equal(continued, false);
  assert.equal(response.statusCode, 401);
  assert.deepEqual(response.body, { message: 'Unauthenticated.' });
});

test('rejeita quando o utilizador associado ao token não existe em users', async (t) => {
  const originalQuery = pool.query;
  pool.query = async (sql) => (sql.includes('personal_access_tokens') ? [[{ id: 12, tokenable_id: 99 }]] : [[]]);
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  let continued = false;
  await requireSanctumToken({ headers: { authorization: 'Bearer 12|segredo' } }, response, () => {
    continued = true;
  });

  assert.equal(continued, false);
  assert.equal(response.statusCode, 401);
  assert.deepEqual(response.body, { message: 'Unauthenticated.' });
});

test('aceita token válido, preenche request.tokenId e request.user limpo e chama next', async (t) => {
  const originalQuery = pool.query;
  const expectedHash = createHash('sha256').update('segredo-valido').digest('hex');
  pool.query = async (sql, params) => {
    if (sql.includes('personal_access_tokens')) {
      assert.deepEqual(params, ['15', expectedHash]);
      return [[{ id: 15, tokenable_id: 7 }]];
    }
    return [[{ id: 7, name: 'Luís', password: 'hash', remember_token: 'rem', user_type_id: 1 }]];
  };
  t.after(() => { pool.query = originalQuery; });

  const request = { headers: { authorization: 'Bearer 15|segredo-valido' } };
  const response = createResponse();
  let continued = false;
  await requireSanctumToken(request, response, () => { continued = true; });

  assert.equal(continued, true);
  assert.equal(response.statusCode, null);
  assert.equal(request.tokenId, 15);
  assert.deepEqual(request.user, { id: 7, name: 'Luís', user_type_id: 1 });
});
