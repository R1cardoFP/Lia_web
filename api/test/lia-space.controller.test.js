const assert = require('node:assert/strict');
const { test } = require('node:test');
const bcrypt = require('bcryptjs');
const pool = require('../src/config/database.config');
const {
  listarPostos,
  meuPosto,
  verificarDisponibilidade,
  listarReservasEspaco,
  criarPosto,
  criarReservaEspaco,
  atualizarReservaEspaco,
  desativarPosto,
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

test('listarReservasEspaco não consulta a coluna color inexistente em users', async (t) => {
  const originalQuery = pool.query;
  pool.query = async (sql) => {
    if (sql === 'SELECT * FROM space_reserves') {
      return [[{
        id: 12,
        space_code: 'P1',
        occupant_id: 7,
        description: 'Reserva de teste',
        start_date: '2026-12-01',
        end_date: '2026-12-02',
      }]];
    }
    if (sql === 'SELECT id, name, email FROM users') {
      return [[{ id: 7, name: 'Bolseiro', email: 'bolseiro@example.test' }]];
    }
    if (sql.includes('FROM space_reserve_user')) {
      return [[{ space_reserve_id: 12, user_id: 7 }]];
    }
    throw new Error(`Consulta inesperada: ${sql}`);
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await listarReservasEspaco({ query: {} }, response);

  assert.equal(response.statusCode, 200);
  assert.deepEqual(response.body.data.users, [
    { id: 7, name: 'Bolseiro', email: 'bolseiro@example.test' },
  ]);
  assert.deepEqual(response.body.data.reservas[0].users, [
    { id: 7, name: 'Bolseiro' },
  ]);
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

test('criarReservaEspaco recusa centro de custo inativo com a mensagem existente', async (t) => {
  const statements = [];
  let rolledBack = false;
  const connection = {
    beginTransaction: async () => {},
    commit: async () => {},
    rollback: async () => { rolledBack = true; },
    release: () => {},
    query: async (sql) => {
      statements.push(sql);
      if (sql.includes('FROM lia_spaces')) return [[{ id: 4 }]];
      if (sql.includes('FROM users')) return [[{ id: 7 }]];
      if (sql.includes('FROM cost_centers')) return [[]];
      return [{ insertId: 1 }];
    },
  };
  const originalGetConnection = pool.getConnection;
  pool.getConnection = async () => connection;
  t.after(() => { pool.getConnection = originalGetConnection; });
  const response = createResponse();

  await criarReservaEspaco({
    params: { spaceId: '4' },
    body: {
      description: 'Reserva',
      start_date: '2026-06-01',
      end_date: '2026-06-05',
      cost_center_id: 3,
      occupant_id: 7,
    },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.equal(response.body.message, 'Centro de custo inválido.');
  assert.equal(rolledBack, true);
  assert.ok(statements.some((sql) => sql.includes('FROM cost_centers') && sql.includes('active = 1')));
  assert.ok(!statements.some((sql) => sql.startsWith('INSERT INTO space_reserves')));
});

test('criarReservaEspaco rejeita período de datas inválido com 422', async () => {
  const response = createResponse();
  await criarReservaEspaco({
    params: { spaceId: '4' },
    body: {
      description: 'Reserva',
      start_date: '2026-06-10',
      end_date: '2026-06-05',
      cost_center_id: 1,
      occupant_id: 7,
    },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.equal(response.body.message, 'Período de datas inválido.');
});

test('criarReservaEspaco impede reserva sobreposta dentro da transação com 409', async (t) => {
  let rolledBack = false;
  const originalGetConnection = pool.getConnection;
  pool.getConnection = async () => ({
    beginTransaction: async () => {},
    commit: async () => {},
    rollback: async () => { rolledBack = true; },
    release: () => {},
    query: async (sql) => {
      if (sql.includes('FROM lia_spaces')) return [[{ id: 4, space_code: 'P4', cost: 10 }]];
      if (sql.includes('FROM lia_space_space_reserve')) return [[{ id: 88 }]];
      return [[]];
    },
  });
  t.after(() => { pool.getConnection = originalGetConnection; });

  const response = createResponse();
  await criarReservaEspaco({
    params: { spaceId: '4' },
    user: { id: 1 },
    body: {
      description: 'Reserva sobreposta',
      start_date: '2026-06-01',
      end_date: '2026-06-10',
      cost_center_id: 1,
      occupant_id: 7,
    },
  }, response);

  assert.equal(response.statusCode, 409);
  assert.equal(rolledBack, true);
});

test('atualizarReservaEspaco impede sobreposição com outra reserva dentro da transação', async (t) => {
  let rolledBack = false;
  const originalGetConnection = pool.getConnection;
  pool.getConnection = async () => ({
    beginTransaction: async () => {},
    commit: async () => {},
    rollback: async () => { rolledBack = true; },
    release: () => {},
    query: async (sql) => {
      if (sql.includes('FROM lia_spaces')) return [[{ id: 4 }]];
      if (sql.includes('FROM space_reserves')) return [[{ id: 12, space_code: 'P4' }]];
      if (sql.includes('FROM users')) return [[{ id: 7 }]];
      if (sql.includes('FROM lia_space_space_reserve')) return [[{ id: 99 }]];
      return [[]];
    },
  });
  t.after(() => { pool.getConnection = originalGetConnection; });

  const response = createResponse();
  await atualizarReservaEspaco({
    params: { spaceCode: 'P4' },
    user: { id: 1 },
    body: {
      description: 'Atualizada',
      start_date: '2026-06-01',
      end_date: '2026-06-10',
      occupant_id: 7,
    },
  }, response);

  assert.equal(response.statusCode, 409);
  assert.equal(rolledBack, true);
});

test('criarReservaEspaco guarda cost_center_id na reserva do posto', async (t) => {
  let insertParams = null;
  const originalGetConnection = pool.getConnection;
  pool.getConnection = async () => ({
    beginTransaction: async () => {},
    commit: async () => {},
    rollback: async () => {},
    release: () => {},
    query: async (sql, params) => {
      if (sql.includes('FROM lia_spaces')) return [[{ id: 4, space_code: 'P4', cost: 25 }]];
      if (sql.includes('FROM lia_space_space_reserve')) return [[]];
      if (sql.includes('FROM users')) return [[{ id: 7 }]];
      if (sql.includes('FROM cost_centers')) return [[{ id: 3, active: 1 }]];
      if (sql.includes('INSERT INTO space_reserves')) {
        insertParams = params;
        return [{ insertId: 55 }];
      }
      return [{}];
    },
  });
  t.after(() => { pool.getConnection = originalGetConnection; });

  const response = createResponse();
  await criarReservaEspaco({
    params: { spaceId: '4' },
    user: { id: 1 },
    body: {
      description: 'Reserva com centro',
      start_date: '2026-06-01',
      end_date: '2026-06-05',
      cost_center_id: 3,
      occupant_id: 7,
    },
  }, response);

  assert.equal(response.statusCode, 201);
  assert.equal(insertParams[6], 3);
});

test('listarPostos devolve todos os postos indicando livres e ocupados na data', async (t) => {
  const originalQuery = pool.query;
  pool.query = async (sql) => {
    if (sql.includes('FROM lia_spaces')) {
      return [[
        { id: 1, space_code: 1, description: 'Posto 1', cost: 10 },
        { id: 2, space_code: 2, description: 'Posto 2', cost: 15 },
      ]];
    }
    if (sql.includes('FROM lia_space_space_reserve')) return [[{ lia_space_id: 2 }]];
    return [[]];
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await listarPostos({ query: { date: '2026-06-15' } }, response);

  assert.equal(response.statusCode, 200);
  assert.deepEqual(response.body.data.map((p) => ({
    space_code: p.space_code, disponivel: p.disponivel, ocupado: p.ocupado,
  })), [
    { space_code: 1, disponivel: true, ocupado: false },
    { space_code: 2, disponivel: false, ocupado: true },
  ]);
});

test('listarPostos rejeita data inválida com 422', async () => {
  const response = createResponse();
  await listarPostos({ query: { date: '2026-02-31' } }, response);
  assert.equal(response.statusCode, 422);
});

test('meuPosto devolve o posto atual e o histórico do bolseiro autenticado', async (t) => {
  const hoje = new Date().toISOString().slice(0, 10);
  let capturedParams = null;
  const originalQuery = pool.query;
  pool.query = async (_sql, params) => {
    capturedParams = params;
    return [[
      {
        id: 20, description: 'Bolsa atual', start_date: hoje, end_date: hoje,
        cost: 25, space_code: 3, space_description: 'Posto 3', pc: 'iMac', teclado: 'Apple', rato: 'Apple',
        cost_center_id: 21, cost_center_name: 'ECGM',
      },
      {
        id: 10, description: 'Bolsa antiga', start_date: '2023-01-01', end_date: '2023-01-30',
        cost: 25, space_code: 2, space_description: 'Posto 2', pc: 'PC', teclado: 'T', rato: 'R',
        cost_center_id: null, cost_center_name: null,
      },
    ]];
  };
  t.after(() => { pool.query = originalQuery; });

  const response = createResponse();
  await meuPosto({ user: { id: 15, user_type_id: 5 } }, response);

  assert.equal(response.statusCode, 200);
  assert.deepEqual(capturedParams, [15]);
  assert.equal(response.body.data.posto_atual.id, 20);
  assert.equal(response.body.data.historico.length, 2);
});

test('desativarPosto preserva atribuições anteriores e desativa apenas o posto ativo', async (t) => {
  const statements = [];
  const originalGetConnection = pool.getConnection;
  pool.getConnection = async () => ({
    beginTransaction: async () => {},
    commit: async () => {},
    rollback: async () => {},
    release: () => {},
    query: async (sql, params) => {
      statements.push({ sql, params });
      if (sql.includes('SELECT id FROM lia_spaces')) return [[{ id: 13 }]];
      return [{}];
    },
  });
  t.after(() => { pool.getConnection = originalGetConnection; });

  const response = createResponse();
  await desativarPosto({ params: { spaceCode: '3' } }, response);

  assert.equal(response.statusCode, 200);
  assert.ok(!statements.some((s) => s.sql.includes('DELETE FROM space_reserves')));
  assert.ok(statements.some((s) => s.sql.includes('UPDATE space_reserves') && s.sql.includes('lssr.lia_space_id = ?')));
  assert.ok(statements.some((s) => s.sql.includes('UPDATE lia_spaces') && s.params[0] === 13));
});

test('criarReservaEspaco cria conta de bolseiro sem password fixa 12345 e gera convite', async (t) => {
  let savedPasswordHash = null;
  let savedResetEmail = null;
  const originalGetConnection = pool.getConnection;
  pool.getConnection = async () => ({
    beginTransaction: async () => {},
    commit: async () => {},
    rollback: async () => {},
    release: () => {},
    query: async (sql, params) => {
      if (sql.includes('FROM lia_spaces')) return [[{ id: 4, space_code: 'P4', cost: 25 }]];
      if (sql.includes('FROM lia_space_space_reserve')) return [[]];
      if (sql.includes('SELECT id FROM users WHERE email')) return [[]];
      if (sql.includes('INSERT INTO users')) {
        savedPasswordHash = params[2];
        return [{ insertId: 77 }];
      }
      if (sql.includes('INSERT INTO password_resets')) {
        savedResetEmail = params[0];
        return [{}];
      }
      if (sql.includes('FROM cost_centers')) return [[{ id: 3, active: 1 }]];
      if (sql.includes('INSERT INTO space_reserves')) return [{ insertId: 88 }];
      return [{}];
    },
  });
  t.after(() => { pool.getConnection = originalGetConnection; });

  const response = createResponse();
  await criarReservaEspaco({
    params: { spaceId: '4' },
    user: { id: 1 },
    body: {
      description: 'Novo bolseiro',
      start_date: '2026-06-01',
      end_date: '2026-06-05',
      cost_center_id: 3,
      occupant_email: 'novo.bolseiro@ipvc.pt',
    },
  }, response);

  assert.equal(response.statusCode, 201);
  assert.ok(savedPasswordHash);
  assert.equal(await bcrypt.compare('12345', savedPasswordHash), false);
  assert.equal(savedResetEmail, 'novo.bolseiro@ipvc.pt');
});
