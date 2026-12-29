const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const controller = require('../src/controllers/admin-data.controller');
const { requireUserTypes } = require('../src/middleware/require-user-types.middleware');

function createResponse() {
  return {
    statusCode: 200,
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

function installQuery(t, query) {
  const originalQuery = pool.query;
  pool.query = query;
  t.after(() => {
    pool.query = originalQuery;
  });
}

test('guarda o caminho da imagem carregada ao criar uma categoria', async (t) => {
  const calls = [];
  installQuery(t, async (sql, params) => {
    calls.push({ sql, params });
    if (sql.startsWith('INSERT INTO item_categories')) return [{ insertId: 12 }];
    if (sql.startsWith('SELECT id, description, image FROM item_categories WHERE id')) {
      return [[{ id: 12, description: 'Categoria', image: 'images/categories/categoria.jpg' }]];
    }
    return [[]];
  });
  const response = createResponse();

  await controller.criarCategoria({
    body: { description: 'Categoria', image: 'images/categories/categoria.jpg' },
  }, response);

  assert.equal(response.statusCode, 201);
  assert.deepEqual(calls[0].params, ['Categoria', 'images/categories/categoria.jpg']);
  assert.equal(response.body.data.image, 'images/categories/categoria.jpg');
});

test('rejeita caminhos ou extensões inválidas na imagem da categoria', async (t) => {
  installQuery(t, async () => {
    throw new Error('Imagem inválida não deve consultar a base de dados.');
  });

  for (const image of ['images/categories/animacao.gif', '../secret.png', 'profiles/avatar.jpg']) {
    const response = createResponse();
    await controller.criarCategoria({ body: { description: 'Áudio', image } }, response);
    assert.equal(response.statusCode, 422);
    assert.ok(response.body.errors.image.length > 0);
  }
});

test('impede eliminar uma categoria que ainda tenha itens associados', async (t) => {
  const statements = [];
  installQuery(t, async (sql) => {
    statements.push(sql);
    return [[{ id: 8 }]];
  });
  const response = createResponse();

  await controller.eliminarCategoria({ params: { id: '3' } }, response);

  assert.equal(response.statusCode, 409);
  assert.equal(response.body.message, 'Existem itens com esta categoria!');
  assert.equal(statements.length, 1);
});

test('impede alterar o perfil do último gestor do sistema', async (t) => {
  let updateAttempted = false;
  installQuery(t, async (sql) => {
    if (sql.startsWith('SELECT id, user_type_id FROM users')) return [[{ id: 4, user_type_id: 1 }]];
    if (sql.startsWith('SELECT COUNT(*)')) return [[{ total: 1 }]];
    if (sql.startsWith('UPDATE users')) updateAttempted = true;
    return [[]];
  });
  const response = createResponse();

  await controller.atualizarTipoUtilizador({
    params: { id: '4' },
    body: { user_type_id: 2 },
  }, response);

  assert.equal(response.statusCode, 409);
  assert.equal(updateAttempted, false);
  assert.match(response.body.message, /pelo menos 1 gestor/);
});

test('criação de disponibilidade entre datas ignora fins de semana e agrupa intervalo', async (t) => {
  const inserts = [];
  installQuery(t, async (sql, params) => {
    if (sql.startsWith('SELECT id FROM disponibilidade')) return [[]];
    if (sql.startsWith('INSERT INTO disponibilidade')) inserts.push(params);
    return [{ affectedRows: 1 }];
  });
  const response = createResponse();

  await controller.criarDisponibilidade({
    body: {
      tipo: 'entredatas',
      descricao: '09:00-17:00',
      data_inicio: '2026-12-11',
      data_fim: '2026-12-15',
    },
  }, response);

  assert.equal(response.statusCode, 201);
  assert.deepEqual(inserts.map((row) => row[0]), ['2026-12-11', '2026-12-14', '2026-12-15']);
  assert.deepEqual(inserts.map((row) => row[2]), ['2026-12-18', '2026-12-21', '2026-12-22']);
  assert.ok(inserts.every((row) => row[3] === '11/12/2026 até 15/12/2026'));
});

test('middleware de administração bloqueia utilizadores sem perfil de gestor', () => {
  const middleware = requireUserTypes(1);
  const response = createResponse();
  let nextCalled = false;

  middleware({ user: { user_type_id: 2 } }, response, () => {
    nextCalled = true;
  });

  assert.equal(response.statusCode, 403);
  assert.equal(nextCalled, false);
});

function installConnection(t, query) {
  const calls = [];
  const state = { committed: false, rolledBack: false, released: false };
  const connection = {
    beginTransaction: async () => {},
    commit: async () => { state.committed = true; },
    rollback: async () => { state.rolledBack = true; },
    release: () => { state.released = true; },
    query: async (sql, params) => {
      calls.push({ sql, params });
      return query(sql, params);
    },
  };
  const originalGetConnection = pool.getConnection;
  pool.getConnection = async () => connection;
  t.after(() => {
    pool.getConnection = originalGetConnection;
  });
  return { calls, state };
}

test('atualiza o nome e substitui os utilizadores autorizados do centro', async (t) => {
  const { calls, state } = installConnection(t, async (sql) => {
    if (sql.startsWith('SELECT id FROM cost_centers')) return [[{ id: 5 }]];
    if (sql.startsWith('SELECT id FROM users')) return [[{ id: 3 }, { id: 7 }]];
    return [{ affectedRows: 1 }];
  });
  const response = createResponse();

  await controller.atualizarCentroCusto({
    params: { id: '5' },
    body: { name: '  ESTG - Novo  ', user_ids: ['3', 7] },
  }, response);

  assert.equal(response.statusCode, 200);
  assert.equal(response.body.status, 'success');
  assert.equal(state.committed, true);
  assert.equal(state.released, true);
  const update = calls.find((c) => c.sql.startsWith('UPDATE cost_centers'));
  assert.deepEqual(update.params, ['ESTG - Novo', 5]);
  const del = calls.find((c) => c.sql.startsWith('DELETE FROM cost_center_user'));
  assert.deepEqual(del.params, [5]);
  const inserts = calls.filter((c) => c.sql.startsWith('INSERT INTO cost_center_user'));
  assert.deepEqual(inserts.map((c) => c.params), [[5, 3], [5, 7]]);
});

test('lista vazia remove todos os utilizadores autorizados do centro', async (t) => {
  const { calls, state } = installConnection(t, async (sql) => {
    if (sql.startsWith('SELECT id FROM cost_centers')) return [[{ id: 5 }]];
    return [{ affectedRows: 1 }];
  });
  const response = createResponse();

  await controller.atualizarCentroCusto({ params: { id: '5' }, body: { name: 'Centro', user_ids: [] } }, response);

  assert.equal(response.statusCode, 200);
  assert.equal(state.committed, true);
  assert.ok(calls.some((c) => c.sql.startsWith('DELETE FROM cost_center_user')));
  assert.ok(!calls.some((c) => c.sql.startsWith('SELECT id FROM users')));
  assert.ok(!calls.some((c) => c.sql.startsWith('INSERT INTO cost_center_user')));
});

test('centro padrão só permite alterar o nome', async (t) => {
  const { calls } = installConnection(t, async (sql) => {
    if (sql.startsWith('SELECT id FROM cost_centers')) return [[{ id: 1 }]];
    return [{ affectedRows: 1 }];
  });

  const blocked = createResponse();
  await controller.atualizarCentroCusto({ params: { id: '1' }, body: { name: 'Padrão', user_ids: [3] } }, blocked);
  assert.equal(blocked.statusCode, 409);
  assert.equal(calls.length, 0);

  const renamed = createResponse();
  await controller.atualizarCentroCusto({ params: { id: '1' }, body: { name: 'Sem Centro' } }, renamed);
  assert.equal(renamed.statusCode, 200);
  assert.ok(calls.some((c) => c.sql.startsWith('UPDATE cost_centers')));
  assert.ok(!calls.some((c) => c.sql.includes('cost_center_user')));
});

test('rejeita nome inválido, utilizadores inválidos ou repetidos sem tocar na base de dados', async (t) => {
  const { calls } = installConnection(t, async () => {
    throw new Error('Pedido inválido não deve consultar a base de dados.');
  });

  const cases = [
    { body: { name: '   ', user_ids: [] }, field: 'name' },
    { body: { name: 'x'.repeat(256), user_ids: [] }, field: 'name' },
    { body: { name: 'Centro', user_ids: 'abc' }, field: 'user_ids' },
    { body: { name: 'Centro', user_ids: [0] }, field: 'user_ids' },
    { body: { name: 'Centro', user_ids: ['1.5'] }, field: 'user_ids' },
    { body: { name: 'Centro', user_ids: [3, '3'] }, field: 'user_ids' },
  ];
  for (const { body, field } of cases) {
    const response = createResponse();
    await controller.atualizarCentroCusto({ params: { id: '5' }, body }, response);
    assert.equal(response.statusCode, 422, JSON.stringify(body));
    assert.ok(response.body.errors[field].length > 0);
  }
  assert.equal(calls.length, 0);
});

test('devolve 404 para centro inexistente e 422 para utilizador inexistente, sem gravar', async (t) => {
  let centerExists = false;
  const { calls, state } = installConnection(t, async (sql) => {
    if (sql.startsWith('SELECT id FROM cost_centers')) return [centerExists ? [{ id: 5 }] : []];
    if (sql.startsWith('SELECT id FROM users')) return [[{ id: 3 }]];
    return [{ affectedRows: 1 }];
  });

  const missing = createResponse();
  await controller.atualizarCentroCusto({ params: { id: '99' }, body: { name: 'X', user_ids: [3] } }, missing);
  assert.equal(missing.statusCode, 404);
  assert.equal(state.rolledBack, true);

  centerExists = true;
  state.rolledBack = false;
  const badUser = createResponse();
  await controller.atualizarCentroCusto({ params: { id: '5' }, body: { name: 'X', user_ids: [3, 999] } }, badUser);
  assert.equal(badUser.statusCode, 422);
  assert.equal(state.rolledBack, true);
  assert.equal(state.committed, false);
  assert.ok(!calls.some((c) => /^(UPDATE|DELETE|INSERT)/.test(c.sql)));
});

test('desativar centro só marca active = 0 e não mexe em reservas, totais nem autorizações', async (t) => {
  const calls = [];
  installQuery(t, async (sql, params) => {
    calls.push({ sql, params });
    if (sql.startsWith('SELECT id FROM cost_centers')) return [[{ id: 5 }]];
    return [{ affectedRows: 1 }];
  });
  const response = createResponse();

  await controller.eliminarCentroCusto({ params: { id: '5' } }, response);

  assert.equal(response.statusCode, 200);
  assert.equal(response.body.status, 'success');
  const writes = calls.filter((c) => /^(UPDATE|DELETE|INSERT)/.test(c.sql));
  assert.equal(writes.length, 1);
  assert.match(writes[0].sql, /^UPDATE cost_centers SET active = \?/);
  assert.deepEqual(writes[0].params, [0, 5]);
  assert.ok(!calls.some((c) => c.sql.includes('reserves') || c.sql.includes('cost_center_user')));
  assert.ok(!calls.some((c) => c.sql.includes('total_cost') || c.sql.includes('total_debt')));
});

test('desativar centro inexistente devolve 404 sem alterar nada', async (t) => {
  const calls = [];
  installQuery(t, async (sql) => {
    calls.push(sql);
    return [[]];
  });
  const response = createResponse();

  await controller.eliminarCentroCusto({ params: { id: '99' } }, response);

  assert.equal(response.statusCode, 404);
  assert.ok(!calls.some((sql) => sql.startsWith('UPDATE')));
});

test('não permite desativar o centro padrão nem aceita ids inválidos', async (t) => {
  installQuery(t, async () => {
    throw new Error('Não deve consultar a base de dados.');
  });

  const padrao = createResponse();
  await controller.eliminarCentroCusto({ params: { id: '1' } }, padrao);
  assert.equal(padrao.statusCode, 409);

  for (const id of ['0', 'abc', '-3', '1.5']) {
    const response = createResponse();
    await controller.eliminarCentroCusto({ params: { id } }, response);
    assert.equal(response.statusCode, 422, id);
  }
});

test('reativar centro marca active = 1 e devolve 404 se não existir', async (t) => {
  let exists = true;
  const calls = [];
  installQuery(t, async (sql, params) => {
    calls.push({ sql, params });
    if (sql.startsWith('SELECT id FROM cost_centers')) return [exists ? [{ id: 5 }] : []];
    return [{ affectedRows: 1 }];
  });

  const ok = createResponse();
  await controller.reativarCentroCusto({ params: { id: '5' } }, ok);
  assert.equal(ok.statusCode, 200);
  const update = calls.find((c) => c.sql.startsWith('UPDATE cost_centers SET active'));
  assert.deepEqual(update.params, [1, 5]);

  exists = false;
  calls.length = 0;
  const missing = createResponse();
  await controller.reativarCentroCusto({ params: { id: '6' } }, missing);
  assert.equal(missing.statusCode, 404);
  assert.ok(!calls.some((c) => c.sql.startsWith('UPDATE')));
});

test('listagem de centros do admin inclui o estado active', async (t) => {
  const statements = [];
  installQuery(t, async (sql) => {
    statements.push(sql);
    if (sql.includes('FROM cost_centers')) {
      return [[{ id: 2, name: 'Antigo', total_cost: 10, total_debt: 5, active: 0 }]];
    }
    return [[]];
  });
  const response = createResponse();

  await controller.listarCentrosCusto({}, response);

  assert.equal(response.statusCode, 200);
  assert.ok(statements[0].includes('active'));
  assert.ok(!statements[0].includes('WHERE'));
  assert.equal(response.body.data.centros[0].active, 0);
});

test('reservas do centro filtram pelo centro na consulta e incluem os dados do centro', async (t) => {
  const calls = [];
  installQuery(t, async (sql, params) => {
    calls.push({ sql, params });
    if (sql.startsWith('SELECT id, name, active FROM cost_centers')) return [[{ id: 4, name: 'ESTG', active: 1 }]];
    if (sql.includes('FROM reserves r') && sql.includes('user_name')) {
      return [[{ id: 30, cost_center_id: 4, user_name: 'Ana', reserve_state_description: 'Aprovada' }]];
    }
    return [[]];
  });
  const response = createResponse();

  await controller.obterReservasCentroCusto({ params: { id: '4' } }, response);

  assert.equal(response.statusCode, 200);
  const reservesQuery = calls.find((c) => c.sql.includes('user_name'));
  assert.match(reservesQuery.sql, /WHERE r\.cost_center_id = \?/);
  assert.match(reservesQuery.sql, /ORDER BY r\.start_date DESC/);
  assert.deepEqual(reservesQuery.params, [4]);
  assert.deepEqual(response.body.data.centro, { id: 4, name: 'ESTG', active: 1 });
  assert.equal(response.body.data.reserves.length, 1);
  assert.deepEqual(response.body.data.reserves[0].user, { name: 'Ana' });
  assert.deepEqual(response.body.data.reserves[0].reserveState, { description: 'Aprovada' });
});

test('reservas de centro inativo e sem reservas devolvem lista vazia sem erro', async (t) => {
  installQuery(t, async (sql) => {
    if (sql.startsWith('SELECT id, name, active FROM cost_centers')) return [[{ id: 6, name: 'Antigo', active: 0 }]];
    return [[]];
  });
  const response = createResponse();

  await controller.obterReservasCentroCusto({ params: { id: '6' } }, response);

  assert.equal(response.statusCode, 200);
  assert.equal(response.body.data.centro.active, 0);
  assert.deepEqual(response.body.data.reserves, []);
  assert.deepEqual(response.body.data.topEquipamentos, []);
});

test('reservas do centro devolvem 404 se não existir e 422 para id inválido, sem consultar reservas', async (t) => {
  const statements = [];
  installQuery(t, async (sql) => {
    statements.push(sql);
    return [[]];
  });

  const missing = createResponse();
  await controller.obterReservasCentroCusto({ params: { id: '99' } }, missing);
  assert.equal(missing.statusCode, 404);
  assert.equal(statements.length, 1);

  for (const id of ['0', 'abc', '-2', '2.5', '2abc']) {
    const response = createResponse();
    await controller.obterReservasCentroCusto({ params: { id } }, response);
    assert.equal(response.statusCode, 422, id);
  }
  assert.equal(statements.length, 1);
});

test('resumo do centro filtra por centro e período e calcula totais sem pendentes, recusadas e canceladas', async (t) => {
  const calls = [];
  installQuery(t, async (sql, params) => {
    calls.push({ sql, params });
    if (sql.startsWith('SELECT id, name, active FROM cost_centers')) return [[{ id: 4, name: 'ESTG', active: 0 }]];
    return [[
      { id: 1, cost: '10.10', is_paid: 1, reserve_state_id: 5, user_name: 'Ana', reserve_state_description: 'Concluída' },
      { id: 2, cost: '20.20', is_paid: 0, reserve_state_id: 2, user_name: 'Rui', reserve_state_description: 'Autorizada' },
      { id: 3, cost: '0.10', is_paid: 0, reserve_state_id: 7, user_name: 'Rui', reserve_state_description: 'Entregue' },
      { id: 4, cost: '15.00', is_paid: 0, reserve_state_id: 1, user_name: 'Eva', reserve_state_description: 'Pendente' },
      { id: 5, cost: '0', is_paid: 0, reserve_state_id: 3, user_name: 'Eva', reserve_state_description: 'Não Autorizada' },
      { id: 6, cost: '0', is_paid: 0, reserve_state_id: 10, user_name: 'Eva', reserve_state_description: 'Cancelada' },
    ]];
  });
  const response = createResponse();

  await controller.obterResumoCentroCusto({
    params: { id: '4' },
    query: { start_date: '2026-12-01', end_date: '2026-12-31' },
  }, response);

  assert.equal(response.statusCode, 200);
  const query = calls.find((c) => c.sql.includes('FROM reserves r'));
  assert.match(query.sql, /WHERE r\.cost_center_id = \?/);
  assert.match(query.sql, /DATE\(r\.start_date\) BETWEEN \? AND \?/);
  assert.deepEqual(query.params, [4, '2026-12-01', '2026-12-31']);
  assert.deepEqual(response.body.data.centro, { id: 4, name: 'ESTG', active: 0 });
  assert.deepEqual(response.body.data.totais, {
    reservas: 6,
    contabilizadas: 3,
    custo_total: 30.4,
    pago: 10.1,
    por_pagar: 20.3,
    pendentes: 1,
    nao_autorizadas: 1,
    canceladas: 1,
  });
  assert.deepEqual(
    response.body.data.reserves.map((r) => r.conta_para_totais),
    [true, true, true, false, false, false],
  );
  assert.deepEqual(response.body.data.reserves[0].user, { name: 'Ana' });
});

test('resumo de período sem reservas devolve totais a zero', async (t) => {
  installQuery(t, async (sql) => {
    if (sql.startsWith('SELECT id, name, active FROM cost_centers')) return [[{ id: 4, name: 'ESTG', active: 1 }]];
    return [[]];
  });
  const response = createResponse();

  await controller.obterResumoCentroCusto({
    params: { id: '4' },
    query: { start_date: '2026-01-01', end_date: '2026-01-31' },
  }, response);

  assert.equal(response.statusCode, 200);
  assert.deepEqual(response.body.data.reserves, []);
  assert.equal(response.body.data.totais.reservas, 0);
  assert.equal(response.body.data.totais.custo_total, 0);
  assert.equal(response.body.data.totais.por_pagar, 0);
});

test('resumo recusa datas inválidas ou trocadas e centro inexistente', async (t) => {
  const statements = [];
  installQuery(t, async (sql) => {
    statements.push(sql);
    return [[]];
  });

  const invalidQueries = [
    {},
    { start_date: '2026-12-01' },
    { start_date: '2026-12-31', end_date: '2026-12-01' },
    { start_date: '2026-02-30', end_date: '2026-03-01' },
    { start_date: '01/12/2026', end_date: '31/12/2026' },
  ];
  for (const query of invalidQueries) {
    const response = createResponse();
    await controller.obterResumoCentroCusto({ params: { id: '4' }, query }, response);
    assert.equal(response.statusCode, 422, JSON.stringify(query));
  }
  const badId = createResponse();
  await controller.obterResumoCentroCusto({
    params: { id: 'abc' },
    query: { start_date: '2026-12-01', end_date: '2026-12-31' },
  }, badId);
  assert.equal(badId.statusCode, 422);
  assert.equal(statements.length, 0);

  const missing = createResponse();
  await controller.obterResumoCentroCusto({
    params: { id: '99' },
    query: { start_date: '2026-12-01', end_date: '2026-12-31' },
  }, missing);
  assert.equal(missing.statusCode, 404);
  assert.equal(statements.length, 1);
});

test('pagarCentroCusto liquida a dívida e marca reservas do centro como pagas em transação', async (t) => {
  const { calls, state } = installConnection(t, async (sql) => {
    if (sql.startsWith('SELECT id FROM cost_centers')) return [[{ id: 21 }]];
    return [{ affectedRows: 1 }];
  });
  const response = createResponse();

  await controller.pagarCentroCusto({ params: { id: '21' } }, response);

  assert.equal(response.statusCode, 200);
  assert.equal(state.committed, true);
  assert.ok(calls.some((c) => c.sql.includes('UPDATE reserves') && c.sql.includes('is_paid = 1')));
  assert.ok(calls.some((c) => c.sql.includes('UPDATE cost_centers SET total_debt = 0')));
});
