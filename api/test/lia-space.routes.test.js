const assert = require('node:assert/strict');
const { once } = require('node:events');
const { test } = require('node:test');
const express = require('express');
const pool = require('../src/config/database.config');
const liaSpaceRoutes = require('../src/routes/lia-space.routes');

// Abre só as rotas do Espaço LIA, com a sessão e a base de dados simuladas
async function abrirApi(t, userTypeId) {
  const consultas = [];
  const originalQuery = pool.query;
  const originalGetConnection = pool.getConnection;
  pool.query = async (sql, params) => {
    if (sql.includes('FROM personal_access_tokens')) return [[{ id: 1, tokenable_id: 40 }]];
    if (sql.includes('SELECT * FROM users WHERE id')) return [[{ id: 40, user_type_id: userTypeId }]];
    consultas.push({ sql, params });
    return [[]];
  };
  pool.getConnection = async () => { throw new Error('Ligação não esperada'); };

  const app = express();
  app.use(express.json());
  app.use('/api', liaSpaceRoutes);
  const server = app.listen(0, '127.0.0.1');
  await once(server, 'listening');
  t.after(() => {
    pool.query = originalQuery;
    pool.getConnection = originalGetConnection;
    server.closeAllConnections();
    server.close();
  });

  const pedir = (method, path, headers = { Authorization: 'Bearer 1|token' }) => (
    fetch(`http://127.0.0.1:${server.address().port}/api/lia-space/${path}`, { method, headers })
  );
  return { consultas, pedir };
}

for (const tipo of [1, 2, 3, 4, 5, 6]) {
  test(`meu-posto aceita o tipo ${tipo} e só consulta a própria pessoa`, async (t) => {
    const { consultas, pedir } = await abrirApi(t, tipo);

    // Um id enviado pelo cliente não muda de quem são os postos
    const response = await pedir('GET', 'meu-posto?user_id=99&occupant_id=99&id=99');

    assert.equal(response.status, 200);
    assert.deepEqual((await response.json()).data, { posto_atual: null, historico: [] });
    assert.equal(consultas.length, 1);
    assert.match(consultas[0].sql, /WHERE sr\.occupant_id = \?/);
    assert.deepEqual(consultas[0].params, [40]);
  });
}

test('meu-posto continua a exigir sessão', async (t) => {
  const { consultas, pedir } = await abrirApi(t, 4);
  const response = await pedir('GET', 'meu-posto', {});
  assert.equal(response.status, 401);
  assert.equal(consultas.length, 0);
});

test('as outras rotas do Espaço LIA continuam fechadas a quem não tem acesso', async (t) => {
  const soAdministracao = [
    ['GET', 'pesquisa-equipamentos'],
    ['PUT', 'reserva/3'],
    ['POST', 'posto/3'],
    ['PUT', 'posto/3'],
    ['DELETE', 'posto/3'],
  ];
  const comOrientadores = [
    ['GET', 'postos'],
    ['GET', 'reservas'],
    ['GET', 'detalhe/3'],
    ['POST', 'disponibilidade'],
    ['POST', 'reservar/3'],
  ];
  const casos = [[3, soAdministracao], ...[4, 5, 6].map((tipo) => [tipo, [...soAdministracao, ...comOrientadores]])];

  for (const [tipo, rotas] of casos) {
    await t.test(`tipo ${tipo}`, async (sub) => {
      const { consultas, pedir } = await abrirApi(sub, tipo);
      for (const [method, path] of rotas) {
        const response = await pedir(method, path);
        assert.equal(response.status, 403, `${method} ${path}`);
      }
      assert.equal(consultas.length, 0);
    });
  }
});
