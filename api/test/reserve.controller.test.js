const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const reservationNotificationService = require('../src/services/reservation-notification.service');
const { createReservation } = require('../src/controllers/reserve.controller');

const requestBody = {
  description: 'Reserva de teste',
  start_date: '2026-11-27',
  end_date: '2026-11-27',
  cost_center_id: 1,
  ciclica_id: 1,
  items: [{ id: 8, quantity: 2 }],
};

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

function installConnection(t, options = {}) {
  const calls = [];
  const products = options.products ?? {};
  const connection = {
    async query(sql, params) {
      calls.push({ sql, params });
      if (sql.includes('FROM cost_centers cc')) {
        const authorized = options.costCenterAuthorized ?? Number(params[0]) === 1;
        return [authorized ? [{ id: Number(params[0]) }] : []];
      }
      if (sql.includes('AS name')) {
        const type = sql.includes('FROM `kits`') ? 'kit' : 'item';
        return [[products[type] ?? { id: 8, name: 'Câmara', price_day: '10.00' }]];
      }
      if (sql.includes('SELECT iu.id, iu.kit_unity_id, ku.kit_id')) {
        if (options.itemUnits) return [options.itemUnits];
        return [Array.from({ length: options.stock ?? 5 }, (_, idx) => ({
          id: idx + 1,
          kit_unity_id: null,
          kit_id: null,
        }))];
      }
      if (sql.includes('SELECT ku.id')) {
        if (options.kitUnits) return [options.kitUnits];
        return [Array.from({ length: options.kitStock ?? 2 }, (_, idx) => ({ id: 200 + idx }))];
      }
      if (sql.includes('SELECT iu.id, iu.item_id, iu.kit_unity_id, iu.item_unity_state_id')) {
        return [options.kitComponents ?? []];
      }
      if (sql.includes('SELECT iu.id, iu.item_id, iu.kit_unity_id, ku.kit_id')) {
        return [options.allComponentUnits ?? []];
      }
      if (sql.includes('FROM item_reserve pivot')) return [options.itemReservations ?? []];
      if (sql.includes('FROM kit_reserve pivot')) return [options.kitReservations ?? []];
      if (sql.includes('INSERT INTO reserves')) return [{ insertId: 321 }];
      return [{}];
    },
    async beginTransaction() {
      calls.push({ sql: 'BEGIN' });
    },
    async commit() {
      calls.push({ sql: 'COMMIT' });
    },
    async rollback() {
      calls.push({ sql: 'ROLLBACK' });
    },
    release() {
      calls.push({ sql: 'RELEASE' });
    },
  };

  const originalGetConnection = pool.getConnection;
  pool.getConnection = async () => connection;
  t.after(() => {
    pool.getConnection = originalGetConnection;
  });
  return calls;
}

function stubNotification(t, notify = async () => ({ sent: 1 })) {
  const originalNotify = reservationNotificationService.notifyManagersOfReservation;
  reservationNotificationService.notifyManagersOfReservation = notify;
  t.after(() => {
    reservationNotificationService.notifyManagersOfReservation = originalNotify;
  });
}

test('creates a reservation and persists its estimated cost', async (t) => {
  const calls = installConnection(t);
  let notification;
  stubNotification(t, async (details) => {
    notification = details;
    return { sent: 1 };
  });
  const response = createResponse();

  await createReservation({
    body: requestBody,
    user: {
      id: 12,
      name: 'Utilizador de teste',
      user_type_id: 4,
      tipo_user: 1,
      phone: '912345678',
      curso: 'ECGM',
      n_aluno: 'A12345',
    },
  }, response);

  assert.equal(response.statusCode, 201);
  assert.equal(response.body.status, 'success');
  assert.equal(response.body.reserva_id, 321);
  const insert = calls.find((call) => call.sql.includes('INSERT INTO reserves'));
  assert.ok(insert);
  assert.equal(insert.params[6], 20);
  assert.ok(calls.some((call) => call.sql === 'COMMIT'));
  assert.ok(calls.some((call) => call.sql === 'RELEASE'));
  assert.deepEqual(notification, {
    reservationId: 321,
    description: 'Reserva de teste',
    requesterName: 'Utilizador de teste',
  });
});

test('allows an assigned requester to use a non-default cost center', async (t) => {
  const calls = installConnection(t, { costCenterAuthorized: true });
  stubNotification(t);
  const response = createResponse();

  await createReservation({
    body: { ...requestBody, cost_center_id: 2 },
    user: {
      id: 12,
      name: 'Utilizador de teste',
      user_type_id: 4,
      tipo_user: 1,
      phone: '912345678',
      curso: 'ECGM',
      n_aluno: 'A12345',
    },
  }, response);

  assert.equal(response.statusCode, 201);
  assert.ok(calls.some((call) =>
    call.sql.includes('FROM cost_centers cc') &&
    call.params[0] === 2 &&
    call.params[1] === 12));
});

test('rejects a cost center the requester is not authorized to use', async (t) => {
  const calls = installConnection(t, { costCenterAuthorized: false });
  const response = createResponse();

  await createReservation({
    body: { ...requestBody, cost_center_id: 2 },
    user: {
      id: 12,
      name: 'Utilizador de teste',
      user_type_id: 4,
      tipo_user: 1,
      phone: '912345678',
      curso: 'ECGM',
      n_aluno: 'A12345',
    },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.match(response.body.message, /não autorizado/);
  assert.ok(calls.some((call) => call.sql === 'ROLLBACK'));
  assert.ok(!calls.some((call) => call.sql.includes('INSERT INTO reserves')));
});

test('só aceita centros de custo ativos, mantendo a verificação de autorização', async (t) => {
  const calls = installConnection(t, { costCenterAuthorized: false });
  const response = createResponse();

  await createReservation({
    body: { ...requestBody, cost_center_id: 3 },
    user: {
      id: 12,
      name: 'Utilizador de teste',
      user_type_id: 4,
      tipo_user: 1,
      phone: '912345678',
      curso: 'ECGM',
      n_aluno: 'A12345',
    },
  }, response);

  const check = calls.find((call) => call.sql.includes('FROM cost_centers cc'));
  assert.ok(check);
  assert.match(check.sql, /cc\.active = 1/);
  assert.match(check.sql, /cost_center_user/);
  assert.equal(response.statusCode, 422);
  assert.ok(!calls.some((call) => call.sql.includes('INSERT INTO reserves')));
});

test('rejects reservations for accounts with incomplete profiles', async (t) => {
  const calls = installConnection(t);
  const response = createResponse();

  await createReservation({
    body: requestBody,
    user: {
      id: 12,
      name: 'Utilizador de teste',
      user_type_id: 6,
      tipo_user: 1,
      phone: '912345678',
    },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.ok(response.body.errors.curso);
  assert.ok(response.body.errors.n_aluno);
  assert.ok(response.body.errors.profile);
  assert.ok(!calls.some((call) => call.sql === 'BEGIN'));
});

test('permite criar reserva a docentes e funcionários sem curso nem número de aluno', async (t) => {
  const calls = installConnection(t);
  stubNotification(t);
  const response = createResponse();

  await createReservation({
    body: requestBody,
    user: {
      id: 18,
      name: 'Docente IPVC',
      user_type_id: 4,
      tipo_user: 2,
      phone: '912345678',
      curso: null,
      n_aluno: null,
    },
  }, response);

  assert.equal(response.statusCode, 201);
  assert.equal(response.body.status, 'success');
  assert.ok(calls.some((call) => call.sql === 'COMMIT'));
});

test('permite criar reserva na app móvel quando tipo_user está omitido mas curso e número existem', async (t) => {
  const calls = installConnection(t);
  stubNotification(t);
  const response = createResponse();

  await createReservation({
    body: requestBody,
    user: {
      id: 19,
      name: 'Aluno Mobile',
      user_type_id: 4,
      tipo_user: null,
      phone: '912345678',
      curso: 'ECGM',
      n_aluno: '30123',
    },
  }, response);

  assert.equal(response.statusCode, 201);
  assert.equal(response.body.status, 'success');
  assert.ok(calls.some((call) => call.sql === 'COMMIT'));
});

test('guarda os preços diários de item e kit e calcula o total em cêntimos', async (t) => {
  const calls = installConnection(t, {
    products: {
      item: { id: 8, name: 'Câmara', price_day: '4.99' },
      kit: { id: 12, name: 'Kit vídeo', price_day: '20.00' },
    },
  });
  stubNotification(t);
  const response = createResponse();

  await createReservation({
    body: {
      ...requestBody,
      start_date: '2026-11-27',
      end_date: '2026-11-28',
      items: [{ id: 8, quantity: 1 }],
      kits: [{ id: 12, quantity: 1 }],
    },
    user: {
      id: 12,
      name: 'Utilizador de teste',
      user_type_id: 4,
      tipo_user: 1,
      phone: '912345678',
      curso: 'ECGM',
      n_aluno: 'A12345',
    },
  }, response);

  assert.equal(response.statusCode, 201);
  const itemLockQuery = calls.find((call) => call.sql.includes('SELECT iu.id, iu.kit_unity_id, ku.kit_id'));
  const kitLockQuery = calls.find((call) => call.sql.includes('SELECT ku.id'));
  assert.ok(itemLockQuery.sql.includes('FOR UPDATE'));
  assert.ok(kitLockQuery.sql.includes('FOR UPDATE'));
  const reserveInsert = calls.find((call) => call.sql.includes('INSERT INTO reserves'));
  const itemInsert = calls.find((call) => call.sql.includes('INSERT INTO item_reserve'));
  const kitInsert = calls.find((call) => call.sql.includes('INSERT INTO kit_reserve'));
  assert.equal(reserveInsert.params[6], 49.98);
  assert.deepEqual(itemInsert.params, [321, 8, 1, '4.99']);
  assert.deepEqual(kitInsert.params, [321, 12, 1, '20.00']);
});

test('rejects reservation when the user has no valid nine-digit phone number', async (t) => {
  const calls = installConnection(t);
  const response = createResponse();

  await createReservation({
    body: requestBody,
    user: {
      id: 12,
      name: 'Utilizador de teste',
      user_type_id: 4,
      tipo_user: 1,
      phone: '12345678',
      curso: 'ECGM',
      n_aluno: 'A12345',
    },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.equal(response.body.errors.phone[0], 'O telemóvel deve ter exatamente 9 dígitos.');
  assert.ok(!calls.some((call) => call.sql === 'BEGIN'));
});

test('rejects a reservation whose requested quantity exceeds stock', async (t) => {
  const calls = installConnection(t, { stock: 1 });
  stubNotification(t);
  const response = createResponse();

  await createReservation({
    body: requestBody,
    user: {
      id: 12,
      name: 'Utilizador de teste',
      user_type_id: 4,
      tipo_user: 1,
      phone: '912345678',
      curso: 'ECGM',
      n_aluno: 'A12345',
    },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.match(response.body.message, /Máximo disponível: 1/);
  assert.ok(calls.some((call) => call.sql === 'BEGIN'));
  assert.ok(calls.some((call) => call.sql === 'ROLLBACK'));
  assert.ok(!calls.some((call) => call.sql === 'COMMIT'));
  assert.ok(calls.some((call) => call.sql === 'RELEASE'));
});

test('keeps the created reservation successful when manager email delivery fails', async (t) => {
  installConnection(t);
  stubNotification(t, async () => {
    throw new Error('SMTP unavailable');
  });
  const originalConsoleError = console.error;
  console.error = () => {};
  t.after(() => {
    console.error = originalConsoleError;
  });
  const response = createResponse();

  await createReservation({
    body: requestBody,
    user: {
      id: 12,
      name: 'Utilizador de teste',
      user_type_id: 4,
      tipo_user: 1,
      phone: '912345678',
      curso: 'ECGM',
      n_aluno: 'A12345',
    },
  }, response);

  assert.equal(response.statusCode, 201);
  assert.equal(response.body.status, 'success');
  assert.match(response.body.warning, /não foi possível notificar os gestores/);
});

test('impede reservar no mesmo período item e kit que disputam a mesma unidade física partilhada', async (t) => {
  const calls = installConnection(t, {
    products: {
      item: { id: 8, name: 'Câmara', price_day: '10.00' },
      kit: { id: 12, name: 'Kit Vídeo', price_day: '25.00' },
    },
    itemUnits: [{ id: 102, kit_unity_id: 201, kit_id: 12 }],
    kitUnits: [{ id: 201 }],
    kitComponents: [{ id: 102, item_id: 8, kit_unity_id: 201, item_unity_state_id: 1 }],
    allComponentUnits: [{ id: 102, item_id: 8, kit_unity_id: 201, kit_id: 12 }],
  });
  stubNotification(t);
  const response = createResponse();

  await createReservation({
    body: {
      ...requestBody,
      items: [{ id: 8, quantity: 1 }],
      kits: [{ id: 12, quantity: 1 }],
    },
    user: {
      id: 12,
      name: 'Utilizador de teste',
      user_type_id: 4,
      tipo_user: 1,
      phone: '912345678',
      curso: 'ECGM',
      n_aluno: 'A12345',
    },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.match(response.body.message, /não tem stock suficiente/);
  assert.ok(calls.some((call) => call.sql === 'ROLLBACK'));
});

test('impede reservar kit quando a sua peça interna já está reservada individualmente nas mesmas datas', async (t) => {
  const calls = installConnection(t, {
    products: {
      kit: { id: 12, name: 'Kit Vídeo', price_day: '25.00' },
    },
    kitUnits: [{ id: 201 }],
    kitComponents: [{ id: 102, item_id: 8, kit_unity_id: 201, item_unity_state_id: 1 }],
    allComponentUnits: [{ id: 102, item_id: 8, kit_unity_id: 201, kit_id: 12 }],
    itemReservations: [{ item_id: 8, start_date: '2026-11-27', end_date: '2026-11-27', quantity: 1, ciclica_id: 1 }],
  });
  stubNotification(t);
  const response = createResponse();

  await createReservation({
    body: {
      ...requestBody,
      items: [],
      kits: [{ id: 12, quantity: 1 }],
    },
    user: {
      id: 12,
      name: 'Utilizador de teste',
      user_type_id: 4,
      tipo_user: 1,
      phone: '912345678',
      curso: 'ECGM',
      n_aluno: 'A12345',
    },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.match(response.body.message, /O kit 'Kit Vídeo' não tem stock suficiente\. Máximo disponível: 0/);
  assert.ok(calls.some((call) => call.sql === 'ROLLBACK'));
});
