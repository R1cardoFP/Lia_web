const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { test } = require('node:test');
const nodemailer = require('nodemailer');
const {
  notifyRequesterOfDecision,
  notifyReservationsEndingTomorrow,
  markOverdueReservations,
  notifyOverdueReservations,
} = require('../src/services/reservation-notification.service');
const { runReservationSchedule } = require('../src/services/reservation-schedule.service');
const { createAdminReservationController } = require('../src/controllers/admin-reservation.controller');

const mailEnvironment = {
  APP_URL: 'https://lia.example.test/lia/frontend/public',
  MAIL_HOST: 'smtp.example.test',
  MAIL_PORT: '587',
  MAIL_ENCRYPTION: 'tls',
  MAIL_USERNAME: 'smtp-user',
  MAIL_PASSWORD: 'smtp-password',
  MAIL_FROM_ADDRESS: 'no-reply@example.test',
  MAIL_FROM_NAME: 'Lia',
};

function installEnvironment(t, extra = {}) {
  const values = { ...mailEnvironment, ...extra };
  const originalValues = Object.fromEntries(Object.keys(values).map((key) => [key, process.env[key]]));
  Object.assign(process.env, values);
  t.after(() => {
    for (const [key, value] of Object.entries(originalValues)) {
      if (value === undefined) delete process.env[key];
      else process.env[key] = value;
    }
  });
}

function installMailer(t) {
  const original = nodemailer.createTransport;
  const messages = [];
  nodemailer.createTransport = () => ({
    async sendMail(message) {
      messages.push(message);
      return {};
    },
    close() {},
  });
  t.after(() => {
    nodemailer.createTransport = original;
  });
  return messages;
}

const reservation = {
  id: 12,
  description: 'Projeto de fotografia',
  start_date: '2027-01-11 00:00:00',
  end_date: '2027-01-15 00:00:00',
  user_name: 'Ana',
  user_email: 'ana@example.test',
};

function createDatabase({ dueIds = [], updatedIds = dueIds, staff = [] } = {}) {
  const calls = [];
  return {
    calls,
    async query(sql, params = []) {
      calls.push({ sql, params });
      if (sql.includes('FROM reserves r')) return [[reservation]];
      if (sql.includes('FROM users')) return [staff];
      if (sql.startsWith('UPDATE reserves')) {
        return [{ affectedRows: updatedIds.includes(params[0]) ? 1 : 0 }];
      }
      if (sql.includes('FROM reserves')) return [dueIds.map((id) => ({ id }))];
      return [[]];
    },
  };
}

test('avisa o requisitante quando a reserva é autorizada', async (t) => {
  installEnvironment(t);
  const messages = installMailer(t);

  const result = await notifyRequesterOfDecision({ reservationId: 12, approved: true }, createDatabase());

  assert.deepEqual(result, { sent: 1 });
  assert.equal(messages[0].to, 'ana@example.test');
  assert.equal(messages[0].subject, 'Requisição Autorizada');
  assert.match(messages[0].text, /Período: 11\/01\/2027 a 15\/01\/2027/);
  assert.match(messages[0].html, /AUTORIZADA/);
  assert.match(messages[0].html, /href="https:\/\/lia\.example\.test\/lia\/frontend\/public\/perfil\/reserves"/);
});

test('avisa o requisitante quando a reserva é recusada', async (t) => {
  installEnvironment(t);
  const messages = installMailer(t);

  await notifyRequesterOfDecision({ reservationId: 12, approved: false }, createDatabase());

  assert.equal(messages[0].subject, 'Requisição Não Autorizada');
  assert.match(messages[0].html, /NÃO AUTORIZADA/);
});

test('o lembrete de véspera só procura reservas com material entregue', async (t) => {
  installEnvironment(t);
  const messages = installMailer(t);
  const db = createDatabase({
    dueIds: [12],
    staff: [{ email: 'gestor@example.test' }, { email: 'tecnico@example.test' }],
  });

  const result = await notifyReservationsEndingTomorrow(db);

  const search = db.calls.find(({ sql }) => sql.includes('INTERVAL 1 DAY'));
  assert.match(search.sql, /reserve_state_id = 7/);
  assert.deepEqual(db.calls.find(({ sql }) => sql.includes('user_type_id IN')).params, [[1, 2]]);
  assert.deepEqual(result, { sent: 3, failed: 0 });
  assert.deepEqual(messages.map(({ to }) => to).sort(), [
    'ana@example.test',
    'gestor@example.test',
    'tecnico@example.test',
  ]);
  assert.equal(messages.find(({ to }) => to === 'ana@example.test').subject, 'Lembrete: Devolução de Material Amanhã');
  assert.match(messages.find(({ to }) => to === 'tecnico@example.test').text, /Requisitante: Ana/);
});

test('só devolve as reservas que esta chamada passou a atraso', async () => {
  const db = createDatabase({ dueIds: [12, 13], updatedIds: [13] });

  const updated = await markOverdueReservations(db);

  assert.deepEqual(updated, [13]);
  const updates = db.calls.filter(({ sql }) => sql.startsWith('UPDATE reserves'));
  assert.equal(updates.length, 2);
  assert.match(updates[0].sql, /reserve_state_id = 7/);
});

test('o aviso de atraso vai para o requisitante e para a equipa', async (t) => {
  installEnvironment(t);
  const messages = installMailer(t);

  await notifyOverdueReservations([12], createDatabase({ staff: [{ email: 'gestor@example.test' }] }));

  assert.deepEqual(messages.map(({ subject }) => subject).sort(), [
    'A Sua Requisição Está em Atraso',
    'Requisição em Atraso',
  ]);
});

function createScheduleNotifications() {
  const calls = { overdue: [], reminders: 0 };
  return {
    calls,
    async markOverdueReservations() { return [12]; },
    async notifyOverdueReservations(ids) { calls.overdue.push(ids); },
    async notifyReservationsEndingTomorrow() {
      calls.reminders += 1;
      return { sent: 1, failed: 0 };
    },
  };
}

test('envia os lembretes uma vez por dia e só depois da hora configurada', async (t) => {
  installEnvironment(t, { RESERVATION_REMINDER_HOUR: '8' });
  const stateFile = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'lia-schedule-')), 'state.json');
  t.after(() => fs.rmSync(path.dirname(stateFile), { recursive: true, force: true }));
  const notifications = createScheduleNotifications();

  await runReservationSchedule({ now: new Date(2027, 0, 10, 7, 30), stateFile, notifications });
  assert.equal(notifications.calls.reminders, 0);

  await runReservationSchedule({ now: new Date(2027, 0, 10, 8, 5), stateFile, notifications });
  await runReservationSchedule({ now: new Date(2027, 0, 10, 15, 0), stateFile, notifications });
  assert.equal(notifications.calls.reminders, 1);

  await runReservationSchedule({ now: new Date(2027, 0, 11, 8, 0), stateFile, notifications });
  assert.equal(notifications.calls.reminders, 2);
  assert.equal(notifications.calls.overdue.length, 4);
});

function createReservationDatabase(state) {
  const connection = {
    async query(sql) {
      if (sql.startsWith('SELECT * FROM reserves')) {
        return [[{ id: 8, reserve_state_id: state, cost: 0, estimated_cost: 0, cost_center_id: null }]];
      }
      return [{}];
    },
    async beginTransaction() {},
    async commit() {},
    async rollback() {},
    release() {},
  };
  return { async getConnection() { return connection; }, async query() { return [[]]; } };
}

function createDecisionSpy() {
  const decisions = [];
  return {
    decisions,
    notifyInBackground(_description, task) { task(); },
    async notifyRequesterOfDecision(payload) { decisions.push(payload); },
  };
}

test('autorizar e recusar avisam o requisitante só quando o estado muda', async () => {
  const response = { status() { return this; }, json() { return this; } };

  const spy = createDecisionSpy();
  await createAdminReservationController(createReservationDatabase(1), undefined, spy)
    .authorize({ params: { id: '8' } }, response);
  await createAdminReservationController(createReservationDatabase(1), undefined, spy)
    .decline({ params: { id: '8' } }, response);
  await createAdminReservationController(createReservationDatabase(2), undefined, spy)
    .authorize({ params: { id: '8' } }, response);

  assert.deepEqual(spy.decisions, [
    { reservationId: 8, approved: true },
    { reservationId: 8, approved: false },
  ]);
});
