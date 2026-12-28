const assert = require('node:assert/strict');
const { test } = require('node:test');
const bcrypt = require('bcryptjs');
const pool = require('../src/config/database.config');
const { register, login } = require('../src/controllers/auth.controller');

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

test('exige telemóvel, mas não exige curso nem identificador no registo', async (t) => {
  const originalQuery = pool.query;
  pool.query = async () => { throw new Error('Dados inválidos não devem chegar à base de dados.'); };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await register({
    body: {
      name: 'Ana Silva',
      email: 'ana@ipvc.pt',
      password: 'password123',
      device_name: 'LIA_Web',
    },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.ok(response.body.errors.phone);
  assert.ok(!response.body.errors.course);
  assert.ok(!response.body.errors.student_number);
});

test('rejeita telemóvel com comprimento diferente de nove dígitos', async (t) => {
  const originalQuery = pool.query;
  pool.query = async () => { throw new Error('Dados inválidos não devem chegar à base de dados.'); };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await register({
    body: {
      name: 'Ana Silva',
      email: 'ana@ipvc.pt',
      password: 'password123',
      phone: '91234567',
      device_name: 'LIA_Web',
    },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.ok(response.body.errors.phone);
});

test('regista sem curso nem identificador quando esses campos são omitidos', async (t) => {
  const originalQuery = pool.query;
  const queries = [];
  pool.query = async (sql, params) => {
    queries.push({ sql, params });
    if (sql.includes('SELECT id FROM users')) return [[]];
    if (sql.includes('INSERT INTO users')) return [{ insertId: 42 }];
    if (sql.includes('SELECT * FROM users')) {
      return [[{
        id: 42,
        name: 'Ana Silva',
        email: 'ana@ipvc.pt',
        password: 'hash',
        phone: '912345678',
        n_aluno: null,
        curso: null,
        user_type_id: 4,
      }]];
    }
    if (sql.includes('INSERT INTO personal_access_tokens')) return [{ insertId: 9 }];
    throw new Error(`Query inesperada: ${sql}`);
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await register({
    body: {
      name: 'Ana Silva',
      email: 'ana@ipvc.pt',
      password: 'password123',
      phone: '912345678',
      device_name: 'LIA_Web',
    },
  }, response);

  assert.equal(response.statusCode, 201);
  assert.equal(response.body.user.user_type_id, 4);
  const insertUser = queries.find((q) => q.sql.includes('INSERT INTO users'));
  assert.equal(insertUser.params[3], '912345678');
  assert.equal(insertUser.params[4], null);
  assert.equal(insertUser.params[5], null);
  assert.equal(insertUser.params[6], 4);
});

test('login web remove apenas tokens LIA_Web sem invalidar sessão mobile', async (t) => {
  const originalQuery = pool.query;
  const hash = await bcrypt.hash('secret123', 4);
  let deleteParams = null;
  pool.query = async (sql, params) => {
    if (sql.includes('SELECT * FROM users')) {
      return [[{ id: 7, name: 'Luís', email: 'luis@ipvc.pt', password: hash }]];
    }
    if (sql.includes('DELETE FROM personal_access_tokens')) {
      deleteParams = params;
      return [{ affectedRows: 1 }];
    }
    if (sql.includes('INSERT INTO personal_access_tokens')) return [{ insertId: 15 }];
    throw new Error(`Query inesperada: ${sql}`);
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await login({
    body: { email: 'luis@ipvc.pt', password: 'secret123', device_name: 'LIA_Web' },
  }, response);

  assert.equal(response.statusCode, 200);
  assert.deepEqual(deleteParams, ['App\\Models\\User', 7, 'LIA_Web']);
});

test('login devolve mensagens de validação em português quando faltam credenciais', async () => {
  const response = createResponse();
  await login({ body: { email: '', password: '' } }, response);

  assert.equal(response.statusCode, 422);
  assert.equal(response.body.message, 'Os dados fornecidos são inválidos.');
  assert.match(response.body.errors.email[0], /email válido/);
  assert.match(response.body.errors.password[0], /palavra-passe/);
});
