const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const { listarCentrosCusto } = require('../src/controllers/cost-center.controller');
const { createReservation } = require('../src/controllers/reserve.controller');

// SQLite em memória para correr mesmo a regra. Só existe no Node 22 ou mais recente
let DatabaseSync;
try {
  ({ DatabaseSync } = require('node:sqlite'));
} catch {
  DatabaseSync = null;
}
const options = { skip: DatabaseSync ? false : 'node:sqlite não está disponível' };

const NOT_AUTHORIZED = 'Centro de custos inválido ou não autorizado.';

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

// Centros: 1 aberto a todos, 2 e 3 ativos, 4 desativado. O utilizador 7 está autorizado no 2 e no 4
function installDatabase(t) {
  const db = new DatabaseSync(':memory:');
  db.exec(`
    CREATE TABLE cost_centers (id INTEGER PRIMARY KEY, name TEXT, active INTEGER);
    CREATE TABLE cost_center_user (id INTEGER PRIMARY KEY, cost_center_id INTEGER, user_id INTEGER);
    INSERT INTO cost_centers VALUES (4, 'Desativado', 0), (3, 'Outro', 1), (2, 'ECGM', 1), (1, 'Sem Centro de Custo', 1);
    INSERT INTO cost_center_user (cost_center_id, user_id) VALUES (2, 7), (4, 7);
  `);
  const calls = [];
  const query = async (sql, params = []) => {
    calls.push(sql);
    // O resto da criação não interessa aqui: sem equipamento, a reserva para antes de ser gravada
    if (!sql.includes('FROM cost_centers')) return [[]];
    return [db.prepare(sql).all(...params).map((row) => ({ ...row }))];
  };
  const original = { query: pool.query, getConnection: pool.getConnection };
  pool.query = query;
  pool.getConnection = async () => ({
    query, async beginTransaction() {}, async commit() {}, async rollback() {}, release() {},
  });
  t.after(() => {
    Object.assign(pool, original);
    db.close();
  });
  return calls;
}

async function list(user) {
  const response = createResponse();
  await listarCentrosCusto({ user }, response);
  assert.equal(response.statusCode, 200);
  return response.body.data;
}

async function isAcceptedOnCreate(user, costCenterId) {
  const response = createResponse();
  await createReservation({
    user: { name: 'Teste', tipo_user: 1, phone: '912345678', curso: 'ECGM', n_aluno: 'A12345', ...user },
    body: {
      description: 'Teste',
      start_date: '2027-01-04',
      end_date: '2027-01-04',
      cost_center_id: costCenterId,
      ciclica_id: 1,
      items: [{ id: 8, quantity: 1 }],
    },
  }, response);
  assert.ok(response.body.message);
  return response.body.message !== NOT_AUTHORIZED;
}

test('a lista só tem o "Sem Centro de Custo" e os centros ativos autorizados', options, async (t) => {
  installDatabase(t);
  assert.deepEqual(await list({ id: 7, user_type_id: 4 }), [
    { id: 1, name: 'Sem Centro de Custo' },
    { id: 2, name: 'ECGM' },
  ]);
});

test('um gestor sem autorizações só vê o "Sem Centro de Custo"', options, async (t) => {
  installDatabase(t);
  assert.deepEqual(await list({ id: 8, user_type_id: 1 }), [{ id: 1, name: 'Sem Centro de Custo' }]);
});

test('a criação da reserva aceita exatamente os centros da lista', options, async (t) => {
  const calls = installDatabase(t);
  for (const user of [{ id: 7, user_type_id: 4 }, { id: 8, user_type_id: 1 }]) {
    const listed = (await list(user)).map((center) => center.id);
    for (const id of [1, 2, 3, 4]) {
      assert.equal(await isAcceptedOnCreate(user, id), listed.includes(id), `utilizador ${user.id}, centro ${id}`);
    }
  }
  assert.ok(!calls.some((sql) => sql.includes('INSERT')));
});
