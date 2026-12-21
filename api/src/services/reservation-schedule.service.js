const fs = require('node:fs');
const path = require('node:path');
const reservationNotificationService = require('./reservation-notification.service');

const STATE_FILE = path.join(__dirname, '..', '..', 'storage', 'reservation-schedule.json');
const CHECK_INTERVAL_MS = 15 * 60 * 1000;

function localDate(now) {
  return [
    now.getFullYear(),
    String(now.getMonth() + 1).padStart(2, '0'),
    String(now.getDate()).padStart(2, '0'),
  ].join('-');
}

function reminderHour() {
  const hour = Number(process.env.RESERVATION_REMINDER_HOUR ?? 8);
  return Number.isInteger(hour) && hour >= 0 && hour <= 23 ? hour : 8;
}

function readState(stateFile) {
  try {
    return JSON.parse(fs.readFileSync(stateFile, 'utf8'));
  } catch {
    return {};
  }
}

function writeState(stateFile, state) {
  fs.mkdirSync(path.dirname(stateFile), { recursive: true });
  fs.writeFileSync(stateFile, JSON.stringify(state, null, 2));
}

// Uma execução: marca e avisa as reservas em atraso e, uma vez por dia
// a partir da hora configurada, envia os lembretes de devolução de véspera.
async function runReservationSchedule({
  now = new Date(),
  stateFile = STATE_FILE,
  notifications = reservationNotificationService,
} = {}) {
  const result = { overdue: 0, reminders: null };

  const overdueIds = await notifications.markOverdueReservations();
  result.overdue = overdueIds.length;
  if (overdueIds.length > 0) {
    await notifications.notifyOverdueReservations(overdueIds);
  }

  const today = localDate(now);
  const state = readState(stateFile);
  if (now.getHours() >= reminderHour() && state.lastReminderDate !== today) {
    // Guarda a data antes de enviar, para um reinício da API não repetir os emails.
    writeState(stateFile, { ...state, lastReminderDate: today });
    result.reminders = await notifications.notifyReservationsEndingTomorrow();
  }

  return result;
}

function startReservationSchedule({ intervalMs = CHECK_INTERVAL_MS } = {}) {
  if (process.env.RESERVATION_NOTIFICATIONS_ENABLED === 'false') {
    console.log('Avisos automáticos de reservas desativados (RESERVATION_NOTIFICATIONS_ENABLED=false).');
    return null;
  }

  let running = false;
  async function tick() {
    if (running) return;
    running = true;
    try {
      await runReservationSchedule();
    } catch (error) {
      console.error(`Erro nos avisos automáticos de reservas: ${error.message}`);
    } finally {
      running = false;
    }
  }

  const firstRun = setTimeout(tick, 5000);
  const timer = setInterval(tick, intervalMs);
  return {
    stop() {
      clearTimeout(firstRun);
      clearInterval(timer);
    },
  };
}

module.exports = { runReservationSchedule, startReservationSchedule };
