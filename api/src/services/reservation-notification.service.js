const nodemailer = require('nodemailer');
const pool = require('../config/database.config');

function createTransporter() {
  const host = process.env.MAIL_HOST;
  const port = Number(process.env.MAIL_PORT ?? 587);
  const encryption = (process.env.MAIL_ENCRYPTION ?? 'tls').toLowerCase();
  const username = process.env.MAIL_USERNAME;
  const password = process.env.MAIL_PASSWORD;

  if (!host || !Number.isInteger(port) || port < 1 || port > 65535) {
    throw new Error('Configuração SMTP inválida: define MAIL_HOST e MAIL_PORT.');
  }
  if (!['', 'tls', 'ssl'].includes(encryption)) {
    throw new Error('MAIL_ENCRYPTION tem de ser tls, ssl ou vazio.');
  }
  if (Boolean(username) !== Boolean(password)) {
    throw new Error('Configuração SMTP incompleta: define MAIL_USERNAME e MAIL_PASSWORD.');
  }

  return nodemailer.createTransport({
    host,
    port,
    secure: encryption === 'ssl',
    requireTLS: encryption === 'tls',
    ...(username ? { auth: { user: username, pass: password } } : {}),
    connectionTimeout: 10000,
    greetingTimeout: 10000,
    socketTimeout: 20000,
  });
}

function getReservationUrl(reservationId) {
  const appUrl = process.env.APP_URL;
  if (!appUrl) {
    throw new Error('APP_URL não está configurado.');
  }

  let parsedUrl;
  try {
    parsedUrl = new URL(appUrl);
  } catch {
    throw new Error('APP_URL tem de ser um endereço HTTP ou HTTPS válido.');
  }
  if (!['http:', 'https:'].includes(parsedUrl.protocol)) {
    throw new Error('APP_URL tem de usar HTTP ou HTTPS.');
  }

  return `${appUrl.replace(/\/+$/, '')}/admin/reserves/${encodeURIComponent(reservationId)}`;
}

function escapeHtml(value) {
  return String(value).replace(/[&<>"']/g, (character) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
  })[character]);
}

function createReservationEmailContent({ reservationId, description, requesterName }) {
  const reservationUrl = getReservationUrl(reservationId);
  const safeReservationId = escapeHtml(reservationId);
  const safeRequesterName = escapeHtml(requesterName || 'Não indicado');
  const safeDescription = escapeHtml(description || 'Sem descrição');
  const safeReservationUrl = escapeHtml(reservationUrl);

  return {
    subject: 'Nova Requisição Pendente de Aprovação',
    text: [
      `Nova requisição pendente (#${reservationId})`,
      'Estado: Pendente de aprovação',
      '',
      'Olá, Gestor!',
      'Existe um novo pedido de requisição pendente no sistema.',
      `Requisitante: ${requesterName || 'Não indicado'}`,
      `Detalhes do Pedido: ${description || 'Sem descrição'}`,
      `Analisar Requisição: ${reservationUrl}`,
      'Por favor, aceda à plataforma para aprovar ou rejeitar o pedido.',
    ].join('\n'),
    html: `<!doctype html>
<html lang="pt">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nova Requisição Pendente de Aprovação</title>
  </head>
  <body style="margin:0;padding:32px 16px;background-color:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#334155;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">Nova requisição pendente de aprovação na plataforma LIA.</div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
      <tr>
        <td align="center">
          <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;background-color:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
            <tr>
              <td style="padding:24px 32px;background-color:#12304a;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                  <tr>
                    <td style="color:#ffffff;font-size:19px;font-weight:bold;letter-spacing:1px;">LIA</td>
                    <td align="right" style="color:#cbd5e1;font-size:12px;letter-spacing:1px;">GESTÃO DE RESERVAS</td>
                  </tr>
                </table>
              </td>
            </tr>
            <tr>
              <td style="padding:32px 32px 12px;">
                <table role="presentation" cellspacing="0" cellpadding="0">
                  <tr>
                    <td style="padding:6px 10px;border-radius:20px;background-color:#fff7ed;color:#c2410c;font-size:11px;font-weight:bold;letter-spacing:.7px;">PENDENTE DE APROVAÇÃO</td>
                  </tr>
                </table>
                <h1 style="margin:16px 0 8px;color:#0f172a;font-size:25px;line-height:1.3;">Nova requisição</h1>
                <p style="margin:0;color:#64748b;font-size:14px;">Foi submetido um pedido que requer a sua análise.</p>
              </td>
            </tr>
            <tr>
              <td style="padding:20px 32px 8px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:8px;border-collapse:separate;">
                  <tr>
                    <td style="padding:14px 16px;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:13px;width:145px;">Número da reserva</td>
                    <td style="padding:14px 16px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:14px;font-weight:bold;">#${safeReservationId}</td>
                  </tr>
                  <tr>
                    <td style="padding:14px 16px;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:13px;vertical-align:top;">Requisitante</td>
                    <td style="padding:14px 16px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:14px;">${safeRequesterName}</td>
                  </tr>
                  <tr>
                    <td style="padding:14px 16px;color:#64748b;font-size:13px;vertical-align:top;">Detalhes do pedido</td>
                    <td style="padding:14px 16px;color:#0f172a;font-size:14px;line-height:1.6;white-space:pre-wrap;">${safeDescription}</td>
                  </tr>
                </table>
              </td>
            </tr>
            <tr>
              <td style="padding:24px 32px 12px;">
                <table role="presentation" cellspacing="0" cellpadding="0">
                  <tr>
                    <td align="center" style="border-radius:6px;background-color:#2563eb;">
                      <a href="${safeReservationUrl}" style="display:inline-block;padding:14px 22px;border:1px solid #2563eb;border-radius:6px;color:#ffffff;font-size:14px;font-weight:bold;text-decoration:none;">Analisar Requisição</a>
                    </td>
                  </tr>
                </table>
              </td>
            </tr>
            <tr>
              <td style="padding:8px 32px 28px;color:#64748b;font-size:13px;line-height:1.6;">
                Por favor, aceda à plataforma para aprovar ou rejeitar o pedido.
              </td>
            </tr>
            <tr>
              <td style="padding:18px 32px;border-top:1px solid #e2e8f0;background-color:#f8fafc;color:#94a3b8;font-size:11px;line-height:1.5;">
                Esta é uma notificação automática da plataforma de Gestão de Reservas LIA.
              </td>
            </tr>
          </table>
        </td>
      </tr>
    </table>
  </body>
</html>`,
  };
}

async function notifyManagersOfReservation({ reservationId, description, requesterName }) {
  const [managers] = await pool.query(
    `SELECT email
       FROM users
      WHERE user_type_id = 1
        AND email IS NOT NULL
        AND TRIM(email) <> ''`,
  );

  if (managers.length === 0) {
    return { skipped: true, reason: 'no_recipients' };
  }

  const fromAddress = process.env.MAIL_FROM_ADDRESS;
  if (!fromAddress) {
    throw new Error('MAIL_FROM_ADDRESS não está configurado.');
  }

  const transporter = createTransporter();
  const message = {
    from: {
      name: process.env.MAIL_FROM_NAME || 'Lia',
      address: fromAddress,
    },
    textEncoding: 'base64',
    ...createReservationEmailContent({ reservationId, description, requesterName }),
  };

  let results;
  try {
    results = await Promise.allSettled(
      managers.map(({ email }) => transporter.sendMail({ ...message, to: email })),
    );
  } finally {
    transporter.close();
  }

  const failed = results.filter((result) => result.status === 'rejected').length;
  if (failed > 0) {
    throw new Error(`Não foi possível enviar ${failed} de ${managers.length} emails aos gestores.`);
  }

  return { sent: results.length };
}

const STAFF_USER_TYPES = [1, 2];

function getMailFrom() {
  const fromAddress = process.env.MAIL_FROM_ADDRESS;
  if (!fromAddress) {
    throw new Error('MAIL_FROM_ADDRESS não está configurado.');
  }
  return {
    name: process.env.MAIL_FROM_NAME || 'Lia',
    address: fromAddress,
  };
}

function getAppUrl(pathname) {
  const appUrl = process.env.APP_URL;
  if (!appUrl) {
    throw new Error('APP_URL não está configurado.');
  }

  let parsedUrl;
  try {
    parsedUrl = new URL(appUrl);
  } catch {
    throw new Error('APP_URL tem de ser um endereço HTTP ou HTTPS válido.');
  }
  if (!['http:', 'https:'].includes(parsedUrl.protocol)) {
    throw new Error('APP_URL tem de usar HTTP ou HTTPS.');
  }

  return `${appUrl.replace(/\/+$/, '')}/${pathname.replace(/^\/+/, '')}`;
}

function formatDate(value) {
  if (!value) return 'Não indicada';
  const [year, month, day] = String(value).slice(0, 10).split('-');
  return year && month && day ? `${day}/${month}/${year}` : String(value);
}

const BADGE_STYLES = {
  success: 'background-color:#ecfdf5;color:#047857;',
  danger: 'background-color:#fef2f2;color:#b91c1c;',
  warning: 'background-color:#fff7ed;color:#c2410c;',
};

// Monta um email com o mesmo aspeto do email de nova requisição.
function createEmailContent({
  subject,
  preheader,
  badge,
  badgeStyle = 'warning',
  heading,
  intro,
  greeting,
  rows,
  buttonLabel,
  buttonUrl,
  closing,
}) {
  const safeButtonUrl = escapeHtml(buttonUrl);
  const rowsHtml = rows.map(([label, value], index) => {
    const border = index < rows.length - 1 ? 'border-bottom:1px solid #e2e8f0;' : '';
    return `                  <tr>
                    <td style="padding:14px 16px;${border}color:#64748b;font-size:13px;width:145px;vertical-align:top;">${escapeHtml(label)}</td>
                    <td style="padding:14px 16px;${border}color:#0f172a;font-size:14px;line-height:1.6;white-space:pre-wrap;">${escapeHtml(value)}</td>
                  </tr>`;
  }).join('\n');

  return {
    subject,
    text: [
      heading,
      '',
      greeting,
      intro,
      ...rows.map(([label, value]) => `${label}: ${value}`),
      `${buttonLabel}: ${buttonUrl}`,
      closing,
    ].join('\n'),
    html: `<!doctype html>
<html lang="pt">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>${escapeHtml(subject)}</title>
  </head>
  <body style="margin:0;padding:32px 16px;background-color:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#334155;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">${escapeHtml(preheader)}</div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
      <tr>
        <td align="center">
          <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;background-color:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
            <tr>
              <td style="padding:24px 32px;background-color:#12304a;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                  <tr>
                    <td style="color:#ffffff;font-size:19px;font-weight:bold;letter-spacing:1px;">LIA</td>
                    <td align="right" style="color:#cbd5e1;font-size:12px;letter-spacing:1px;">GESTÃO DE RESERVAS</td>
                  </tr>
                </table>
              </td>
            </tr>
            <tr>
              <td style="padding:32px 32px 12px;">
                <table role="presentation" cellspacing="0" cellpadding="0">
                  <tr>
                    <td style="padding:6px 10px;border-radius:20px;${BADGE_STYLES[badgeStyle] || BADGE_STYLES.warning}font-size:11px;font-weight:bold;letter-spacing:.7px;">${escapeHtml(badge)}</td>
                  </tr>
                </table>
                <h1 style="margin:16px 0 8px;color:#0f172a;font-size:25px;line-height:1.3;">${escapeHtml(heading)}</h1>
                <p style="margin:0;color:#64748b;font-size:14px;">${escapeHtml(greeting)} ${escapeHtml(intro)}</p>
              </td>
            </tr>
            <tr>
              <td style="padding:20px 32px 8px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:8px;border-collapse:separate;">
${rowsHtml}
                </table>
              </td>
            </tr>
            <tr>
              <td style="padding:24px 32px 12px;">
                <table role="presentation" cellspacing="0" cellpadding="0">
                  <tr>
                    <td align="center" style="border-radius:6px;background-color:#2563eb;">
                      <a href="${safeButtonUrl}" style="display:inline-block;padding:14px 22px;border:1px solid #2563eb;border-radius:6px;color:#ffffff;font-size:14px;font-weight:bold;text-decoration:none;">${escapeHtml(buttonLabel)}</a>
                    </td>
                  </tr>
                </table>
              </td>
            </tr>
            <tr>
              <td style="padding:8px 32px 28px;color:#64748b;font-size:13px;line-height:1.6;">
                ${escapeHtml(closing)}
              </td>
            </tr>
            <tr>
              <td style="padding:18px 32px;border-top:1px solid #e2e8f0;background-color:#f8fafc;color:#94a3b8;font-size:11px;line-height:1.5;">
                Esta é uma notificação automática da plataforma de Gestão de Reservas LIA.
              </td>
            </tr>
          </table>
        </td>
      </tr>
    </table>
  </body>
</html>`,
  };
}

function reservationRows(reservation, { withRequester = false } = {}) {
  return [
    ['Número da reserva', `#${reservation.id}`],
    ...(withRequester ? [['Requisitante', reservation.user_name || 'Não indicado']] : []),
    ['Motivo', reservation.description || 'Sem descrição'],
    ['Período', `${formatDate(reservation.start_date)} a ${formatDate(reservation.end_date)}`],
  ];
}

function createDecisionEmailContent({ reservation, approved }) {
  return createEmailContent({
    subject: approved ? 'Requisição Autorizada' : 'Requisição Não Autorizada',
    preheader: approved
      ? 'A sua requisição de material no LIA foi autorizada.'
      : 'A sua requisição de material no LIA não foi autorizada.',
    badge: approved ? 'AUTORIZADA' : 'NÃO AUTORIZADA',
    badgeStyle: approved ? 'success' : 'danger',
    heading: approved ? 'Requisição autorizada' : 'Requisição não autorizada',
    greeting: `Olá, ${reservation.user_name || 'Requisitante'}!`,
    intro: approved
      ? 'A sua requisição foi autorizada pelo LIA.'
      : 'A sua requisição não foi autorizada pelo LIA.',
    rows: reservationRows(reservation),
    buttonLabel: 'Ver as Minhas Reservas',
    buttonUrl: getAppUrl('perfil/reserves'),
    closing: approved
      ? 'Consulte os horários do técnico para combinar o levantamento do material.'
      : 'Se tiver dúvidas, contacte o técnico do LIA.',
  });
}

function createReturnReminderEmailContent({ reservation, audience }) {
  const forStaff = audience === 'staff';
  return createEmailContent({
    subject: forStaff ? 'Devolução de Material Prevista para Amanhã' : 'Lembrete: Devolução de Material Amanhã',
    preheader: 'O prazo de devolução de uma requisição termina amanhã.',
    badge: 'DEVOLUÇÃO AMANHÃ',
    heading: 'O prazo de devolução termina amanhã',
    greeting: forStaff ? 'Olá!' : `Olá, ${reservation.user_name || 'Requisitante'}!`,
    intro: forStaff
      ? 'Está prevista para amanhã a devolução do material desta requisição.'
      : 'Lembramos que o material desta requisição deve ser devolvido até amanhã.',
    rows: reservationRows(reservation, { withRequester: forStaff }),
    buttonLabel: forStaff ? 'Ver Requisição' : 'Ver as Minhas Reservas',
    buttonUrl: forStaff ? getReservationUrl(reservation.id) : getAppUrl('perfil/reserves'),
    closing: forStaff
      ? 'Esta reserva aparece no backoffice como material entregue.'
      : 'Consulte os horários do técnico para combinar a entrega do material.',
  });
}

function createOverdueEmailContent({ reservation, audience }) {
  const forStaff = audience === 'staff';
  return createEmailContent({
    subject: forStaff ? 'Requisição em Atraso' : 'A Sua Requisição Está em Atraso',
    preheader: 'O prazo de devolução de uma requisição terminou sem devolução do material.',
    badge: 'EM ATRASO',
    badgeStyle: 'danger',
    heading: 'Prazo de devolução ultrapassado',
    greeting: forStaff ? 'Olá!' : `Olá, ${reservation.user_name || 'Requisitante'}!`,
    intro: forStaff
      ? 'O prazo desta requisição terminou e o material ainda não foi devolvido.'
      : 'O prazo da sua requisição terminou e o material ainda não foi devolvido.',
    rows: reservationRows(reservation, { withRequester: forStaff }),
    buttonLabel: forStaff ? 'Ver Requisição' : 'Ver as Minhas Reservas',
    buttonUrl: forStaff ? getReservationUrl(reservation.id) : getAppUrl('perfil/reserves'),
    closing: forStaff
      ? 'A reserva passou ao estado Em Atraso.'
      : 'Por favor, devolva o material ao LIA o mais rapidamente possível.',
  });
}

async function sendEmails(recipients, content) {
  if (recipients.length === 0) return 0;
  const from = getMailFrom();
  const transporter = createTransporter();
  const message = { from, textEncoding: 'base64', ...content };

  let results;
  try {
    results = await Promise.allSettled(
      recipients.map((email) => transporter.sendMail({ ...message, to: email })),
    );
  } finally {
    transporter.close();
  }

  const failed = results.filter((result) => result.status === 'rejected').length;
  if (failed > 0) {
    throw new Error(`Não foi possível enviar ${failed} de ${recipients.length} emails.`);
  }
  return results.length;
}

function validEmail(email) {
  return typeof email === 'string' && email.trim() !== '';
}

async function getReservationsForEmail(db, reservationIds) {
  if (reservationIds.length === 0) return [];
  const [rows] = await db.query(
    `SELECT r.id, r.description, r.start_date, r.end_date,
            u.name AS user_name, u.email AS user_email
       FROM reserves r
       LEFT JOIN users u ON u.id = r.user_id
      WHERE r.id IN (?)`,
    [reservationIds],
  );
  return rows;
}

async function getStaffEmails(db) {
  const [staff] = await db.query(
    `SELECT email
       FROM users
      WHERE user_type_id IN (?)
        AND email IS NOT NULL
        AND TRIM(email) <> ''`,
    [STAFF_USER_TYPES],
  );
  return [...new Set(staff.map(({ email }) => email.trim()))];
}

// Envia ao requisitante e à equipa do LIA um email por reserva.
async function notifyReservations(db, reservations, createContent) {
  if (reservations.length === 0) return { sent: 0, failed: 0 };
  const staffEmails = await getStaffEmails(db);
  let sent = 0;
  let failed = 0;

  for (const reservation of reservations) {
    const deliveries = [];
    if (validEmail(reservation.user_email)) {
      deliveries.push(sendEmails(
        [reservation.user_email.trim()],
        createContent({ reservation, audience: 'requester' }),
      ));
    }
    deliveries.push(sendEmails(staffEmails, createContent({ reservation, audience: 'staff' })));

    const results = await Promise.allSettled(deliveries);
    results.forEach((result) => {
      if (result.status === 'fulfilled') {
        sent += result.value;
      } else {
        failed += 1;
        console.error(`Reserva ${reservation.id}: ${result.reason.message}`);
      }
    });
  }

  return { sent, failed };
}

async function notifyRequesterOfDecision({ reservationId, approved }, db = pool) {
  const [reservation] = await getReservationsForEmail(db, [reservationId]);
  if (!reservation || !validEmail(reservation.user_email)) {
    return { skipped: true, reason: 'no_recipients' };
  }
  const sent = await sendEmails(
    [reservation.user_email.trim()],
    createDecisionEmailContent({ reservation, approved }),
  );
  return { sent };
}

// Lembrete de véspera: só para reservas com o material entregue (estado 7).
async function notifyReservationsEndingTomorrow(db = pool) {
  const [rows] = await db.query(
    `SELECT id
       FROM reserves
      WHERE reserve_state_id = 7
        AND DATE(end_date) = CURDATE() + INTERVAL 1 DAY`,
  );
  const reservations = await getReservationsForEmail(db, rows.map(({ id }) => id));
  return notifyReservations(db, reservations, createReturnReminderEmailContent);
}

// Passa a "Em Atraso" (4) as reservas entregues (7) cujo prazo terminou.
// Devolve só as reservas que esta chamada alterou, para o aviso não ser enviado duas vezes.
async function markOverdueReservations(db = pool, { ids } = {}) {
  let candidates = ids;
  if (!candidates) {
    const [rows] = await db.query(
      `SELECT id
         FROM reserves
        WHERE reserve_state_id = 7
          AND DATE(end_date) < CURDATE()`,
    );
    candidates = rows.map(({ id }) => id);
  }

  const updated = [];
  for (const id of candidates) {
    const [result] = await db.query(
      `UPDATE reserves
          SET reserve_state_id = 4, updated_at = CURRENT_TIMESTAMP
        WHERE id = ? AND reserve_state_id = 7 AND DATE(end_date) < CURDATE()`,
      [id],
    );
    if (result && result.affectedRows === 1) updated.push(id);
  }
  return updated;
}

async function notifyOverdueReservations(reservationIds, db = pool) {
  const reservations = await getReservationsForEmail(db, reservationIds);
  return notifyReservations(db, reservations, createOverdueEmailContent);
}

// Envia emails sem atrasar a resposta ao pedido; os erros ficam só no registo.
function notifyInBackground(description, task) {
  Promise.resolve()
    .then(task)
    .catch((error) => console.error(`${description}: ${error.message}`));
}

module.exports = {
  createReservationEmailContent,
  createDecisionEmailContent,
  createReturnReminderEmailContent,
  createOverdueEmailContent,
  notifyManagersOfReservation,
  notifyRequesterOfDecision,
  notifyReservationsEndingTomorrow,
  markOverdueReservations,
  notifyOverdueReservations,
  notifyInBackground,
};
