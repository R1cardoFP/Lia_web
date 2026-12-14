const assert = require('node:assert/strict');
const { test } = require('node:test');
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

test('permite acesso a utilizador autenticado com perfil autorizado', () => {
  const response = createResponse();
  let continued = false;

  requireUserTypes(1, 2)({ user: { user_type_id: '2' } }, response, () => {
    continued = true;
  });

  assert.equal(continued, true);
  assert.equal(response.statusCode, null);
});

test('rejeita utilizadores fora dos perfis permitidos', () => {
  const response = createResponse();
  let continued = false;

  requireUserTypes(1, 2)({ user: { user_type_id: 3 } }, response, () => {
    continued = true;
  });

  assert.equal(continued, false);
  assert.equal(response.statusCode, 403);
});
