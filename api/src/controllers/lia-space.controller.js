const { randomBytes } = require('node:crypto');
const bcrypt = require('bcryptjs');
const nodemailer = require('nodemailer');
const pool = require('../config/database.config');

// Envia email de convite com link de definição de palavra-passe (best-effort)
async function enviarConviteBolseiro(email, token) {
  const host = process.env.MAIL_HOST;
  if (!host || host === 'smtp.example.com') return;
  const port = Number(process.env.MAIL_PORT ?? 587);
  const secure = process.env.MAIL_ENCRYPTION === 'ssl' || port === 465;
  const appUrl = (process.env.APP_URL ?? 'http://localhost:8000').replace(/\/$/, '');
  const resetUrl = `${appUrl}/password/reset/${token}?email=${encodeURIComponent(email)}`;
  const transporter = nodemailer.createTransport({
    host,
    port,
    secure,
    auth: process.env.MAIL_USERNAME
      ? { user: process.env.MAIL_USERNAME, pass: process.env.MAIL_PASSWORD ?? '' }
      : undefined,
  });
  await transporter.sendMail({
    from: `"${process.env.MAIL_FROM_NAME ?? 'Lia'}" <${process.env.MAIL_FROM_ADDRESS ?? 'no-reply@example.com'}>`,
    to: email,
    subject: 'Convite LIA — Definir palavra-passe',
    text: `Foi criada uma conta de bolseiro no LIA para este email.\nDefina a sua palavra-passe em: ${resetUrl}`,
  });
}

function formatDateYmd(value) {
  if (!value) return null;
  if (value instanceof Date) return value.toISOString().slice(0, 10);
  return String(value).slice(0, 10);
}

// Valida formato YYYY-MM-DD real e garante start_date <= end_date
function validarIntervaloDatas(startDate, endDate) {
  const normalizar = (valor) => {
    if (typeof valor !== 'string') return null;
    const texto = valor.trim().slice(0, 10);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(texto)) return null;
    const data = new Date(`${texto}T00:00:00Z`);
    if (Number.isNaN(data.getTime()) || data.toISOString().slice(0, 10) !== texto) return null;
    return texto;
  };
  const inicio = normalizar(startDate);
  const fim = normalizar(endDate);
  if (!inicio || !fim || inicio > fim) {
    return { ok: false, message: 'Período de datas inválido.' };
  }
  return { ok: true, startDate: inicio, endDate: fim };
}

// Verifica se já existe alguma reserva sobreposta para o posto no intervalo indicado
async function existeSobreposicao(db, spaceId, startDate, endDate, ignoreReserveId = null) {
  const params = [spaceId, endDate, startDate];
  let sql = `SELECT sr.id
       FROM lia_space_space_reserve lssr
       INNER JOIN space_reserves sr ON sr.id = lssr.space_reserve_id
      WHERE lssr.lia_space_id = ?
        AND DATE(sr.start_date) <= ?
        AND DATE(sr.end_date) >= ?`;
  if (ignoreReserveId != null) {
    sql += ' AND sr.id <> ?';
    params.push(ignoreReserveId);
  }
  sql += ' LIMIT 1';
  const [overlaps] = await db.query(sql, params);
  return overlaps.length > 0;
}

async function obterPosto(request, response) {
  try {
    const spaceCode = request.params.spaceCode;
    const [spaces] = await pool.query(
      'SELECT * FROM lia_spaces WHERE space_code = ? LIMIT 1',
      [spaceCode],
    );
    const space = spaces[0] ?? null;

    let itens = [];
    let reservas = [];
    let bolseiros = [];
    let activeReserve = null;

    if (space) {
      [itens] = await pool.query(
        'SELECT * FROM space_items WHERE lia_space_id = ?',
        [space.id],
      );
      const [upcoming] = await pool.query(
        `SELECT sr.start_date, sr.end_date
           FROM lia_space_space_reserve lssr
           INNER JOIN space_reserves sr ON sr.id = lssr.space_reserve_id
          WHERE lssr.lia_space_id = ?
            AND DATE(sr.end_date) >= CURDATE()`,
        [space.id],
      );
      reservas = upcoming.map((r) => ({
        start_date: formatDateYmd(r.start_date),
        end_date: formatDateYmd(r.end_date),
      }));

      [bolseiros] = await pool.query(
        `SELECT sr.description, sr.start_date AS data_inicio, sr.end_date AS data_fim,
                u.id, u.name AS bolseiro, u.email
           FROM lia_space_space_reserve lssr
           INNER JOIN space_reserves sr ON sr.id = lssr.space_reserve_id
           INNER JOIN users u ON u.id = sr.occupant_id
          WHERE lssr.lia_space_id = ?
            AND DATE(sr.start_date) <= CURDATE()
            AND DATE(sr.end_date) >= CURDATE()`,
        [space.id],
      );

      const [ativas] = await pool.query(
        `SELECT sr.*
           FROM lia_space_space_reserve lssr
           INNER JOIN space_reserves sr ON sr.id = lssr.space_reserve_id
          WHERE lssr.lia_space_id = ?
            AND DATE(sr.start_date) <= CURDATE()
            AND DATE(sr.end_date) >= CURDATE()
          ORDER BY sr.id DESC LIMIT 1`,
        [space.id],
      );
      if (ativas[0]) {
        activeReserve = ativas[0];
      } else {
        const [todas] = await pool.query(
          `SELECT sr.*
             FROM lia_space_space_reserve lssr
             INNER JOIN space_reserves sr ON sr.id = lssr.space_reserve_id
            WHERE lssr.lia_space_id = ?
            ORDER BY sr.id DESC LIMIT 1`,
          [space.id],
        );
        activeReserve = todas[0] ?? null;
      }
    }

    const [costCenters] = await pool.query('SELECT id, name FROM cost_centers WHERE active = 1');
    const [bolseiroUsers] = await pool.query(
      'SELECT id, name, email FROM users WHERE user_type_id = 5',
    );
    const [allUsers] = await pool.query('SELECT id, name, email FROM users');

    return response.status(200).json({
      status: 'success',
      data: {
        space,
        itens,
        reservas,
        bolseiros,
        activeReserve,
        costCenters,
        bolseiroUsers,
        allUsers,
      },
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({ status: 'error', message: error.message });
  }
}

async function listarPostos(request, response) {
  try {
    const query = request.query ?? {};
    const hoje = new Date().toISOString().slice(0, 10);
    const inicioParam = query.date ?? query.start_date ?? hoje;
    const fimParam = query.date ?? query.end_date ?? inicioParam;
    const periodo = validarIntervaloDatas(inicioParam, fimParam);
    if (!periodo.ok) {
      return response.status(422).json({ status: 'error', message: periodo.message });
    }

    // Lista todos os postos ativos e identifica quais estão ocupados na data/período
    const [spaces] = await pool.query(
      'SELECT id, space_code, description, cost FROM lia_spaces WHERE space_code IS NOT NULL ORDER BY space_code ASC',
    );
    const [ocupados] = await pool.query(
      `SELECT DISTINCT lssr.lia_space_id
         FROM lia_space_space_reserve lssr
         INNER JOIN space_reserves sr ON sr.id = lssr.space_reserve_id
        WHERE DATE(sr.start_date) <= ? AND DATE(sr.end_date) >= ?`,
      [periodo.endDate, periodo.startDate],
    );
    const ocupadosIds = new Set(ocupados.map((row) => Number(row.lia_space_id)));

    const postos = spaces.map((space) => {
      const ocupado = ocupadosIds.has(Number(space.id));
      return {
        ...space,
        ocupado,
        disponivel: !ocupado,
      };
    });

    return response.status(200).json({ status: 'success', data: postos });
  } catch (error) {
    console.error(error);
    return response.status(500).json({ status: 'error', message: error.message });
  }
}

async function listarReservasEspaco(request, response) {
  try {
    const postoId = request.query?.id;
    const params = [];
    let sql = 'SELECT * FROM space_reserves';
    const conditions = [];
    if (postoId) {
      conditions.push('space_code = ?');
      params.push(postoId);
    }
    if (request.query?.start_date && request.query?.end_date) {
      conditions.push('start_date BETWEEN ? AND ? AND end_date BETWEEN ? AND ?');
      params.push(
        request.query.start_date,
        request.query.end_date,
        request.query.start_date,
        request.query.end_date,
      );
    }
    if (conditions.length > 0) {
      sql += ` WHERE ${conditions.join(' AND ')}`;
    }

    const [reservas] = await pool.query(sql, params);
    const [users] = await pool.query('SELECT id, name, email FROM users');
    const [pivots] = reservas.length > 0
      ? await pool.query(
        `SELECT space_reserve_id, user_id FROM space_reserve_user
          WHERE space_reserve_id IN (${reservas.map(() => '?').join(', ')})`,
        reservas.map((r) => r.id),
      )
      : [[]];

    const usersById = new Map(users.map((u) => [Number(u.id), u]));
    const pivotByReserve = new Map();
    for (const p of pivots) {
      const list = pivotByReserve.get(Number(p.space_reserve_id)) ?? [];
      const u = usersById.get(Number(p.user_id));
      if (u) list.push({ id: u.id, name: u.name });
      pivotByReserve.set(Number(p.space_reserve_id), list);
    }

    const reservasComUsers = reservas.map((r) => {
      const occupant = usersById.get(Number(r.occupant_id)) ?? null;
      return {
        ...r,
        start_date: formatDateYmd(r.start_date),
        end_date: formatDateYmd(r.end_date),
        occupant_name: occupant ? occupant.name : 'Desconhecido',
        occupant_email: occupant ? occupant.email : '',
        users: pivotByReserve.get(Number(r.id)) ?? [],
      };
    });

    return response.status(200).json({
      status: 'success',
      data: { reservas: reservasComUsers, users },
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({ status: 'error', message: error.message });
  }
}

async function verificarDisponibilidade(request, response) {
  try {
    const { spaceID, start_date: startDate, end_date: endDate } = request.body ?? {};
    if (!spaceID) {
      return response.status(400).json({ message: 'Nenhum espaço foi selecionado' });
    }
    const [spaces] = await pool.query(
      'SELECT * FROM lia_spaces WHERE space_code = ? LIMIT 1',
      [spaceID],
    );
    const space = spaces[0];
    if (!space) {
      return response.status(400).json({ message: 'Espaço inativo' });
    }
    if (!startDate || !endDate) {
      return response.status(400).json({
        message: 'Tem de preencher ambas as datas para verificar a disponibilidade',
      });
    }
    const periodo = validarIntervaloDatas(startDate, endDate);
    if (!periodo.ok) {
      return response.status(422).json({ status: 'error', message: periodo.message });
    }

    const ocupado = await existeSobreposicao(pool, space.id, periodo.startDate, periodo.endDate);
    return response.status(200).json({ available: !ocupado });
  } catch (error) {
    console.error(error);
    return response.status(500).json({ status: 'error', message: error.message });
  }
}

async function criarReservaEspaco(request, response) {
  const spaceId = Number(request.params.spaceId);
  const {
    description,
    start_date: startDate,
    end_date: endDate,
    cost_center_id: costCenterId,
    occupant_id: occupantId,
    occupant_email: occupantEmail,
    origin,
  } = request.body ?? {};

  if (!description || String(description).trim() === '') {
    return response.status(422).json({
      status: 'error',
      message: 'A descrição é obrigatória.',
      errors: { description: ['A descrição é obrigatória.'] },
    });
  }

  const periodo = validarIntervaloDatas(startDate, endDate);
  if (!periodo.ok) {
    return response.status(422).json({
      status: 'error',
      message: periodo.message,
      errors: { start_date: [periodo.message] },
    });
  }

  let connection;
  let tx = false;
  try {
    connection = await pool.getConnection();
    await connection.beginTransaction();
    tx = true;

    // Bloqueia o posto na transação para evitar reservas simultâneas sobrepostas
    const [spaces] = await connection.query(
      'SELECT * FROM lia_spaces WHERE id = ? LIMIT 1 FOR UPDATE',
      [spaceId],
    );
    const space = spaces[0];
    if (!space) {
      await connection.rollback();
      tx = false;
      return response.status(404).json({
        status: 'error',
        message: 'O posto selecionado não foi encontrado.',
      });
    }

    if (await existeSobreposicao(connection, space.id, periodo.startDate, periodo.endDate)) {
      await connection.rollback();
      tx = false;
      return response.status(409).json({
        status: 'error',
        message: 'O posto já está reservado para o período selecionado.',
      });
    }

    let occupantUserId = null;
    let convitePendente = null;
    if (occupantEmail && String(occupantEmail).trim() !== '') {
      const email = String(occupantEmail).trim();
      const [existing] = await connection.query(
        'SELECT id FROM users WHERE email = ? LIMIT 1',
        [email],
      );
      if (existing[0]) {
        occupantUserId = existing[0].id;
      } else {
        // Cria conta com palavra-passe aleatória forte e token de convite em password_resets
        const randomPassword = randomBytes(24).toString('hex');
        const passwordHash = await bcrypt.hash(randomPassword, 10);
        const [createdUser] = await connection.query(
          `INSERT INTO users (name, email, password, user_type_id, user_status_id, image, created_at, updated_at)
           VALUES (?, ?, ?, 5, 1, 'images/empty.png', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)`,
          [email.split('@')[0], email, passwordHash],
        );
        occupantUserId = createdUser.insertId;
        const inviteToken = randomBytes(32).toString('hex');
        const tokenHash = await bcrypt.hash(inviteToken, 10);
        await connection.query('DELETE FROM password_resets WHERE email = ?', [email]);
        await connection.query(
          'INSERT INTO password_resets (email, token, created_at) VALUES (?, ?, CURRENT_TIMESTAMP)',
          [email, tokenHash],
        );
        convitePendente = { email, token: inviteToken };
      }
    } else if (occupantId) {
      const [found] = await connection.query(
        'SELECT id FROM users WHERE id = ? LIMIT 1',
        [occupantId],
      );
      if (found[0]) occupantUserId = found[0].id;
    }

    if (!occupantUserId) {
      await connection.rollback();
      tx = false;
      return response.status(404).json({
        status: 'error',
        message: 'O utilizador selecionado não foi encontrado.',
      });
    }

    const [costCenters] = await connection.query(
      'SELECT * FROM cost_centers WHERE id = ? AND active = 1 LIMIT 1',
      [costCenterId],
    );
    const costCenter = costCenters[0];
    if (!costCenter) {
      await connection.rollback();
      tx = false;
      return response.status(422).json({
        status: 'error',
        message: 'Centro de custo inválido.',
        errors: { cost_center_id: ['Centro de custo inválido.'] },
      });
    }

    const ownerUserId = origin === 'user' ? occupantUserId : request.user.id;
    const cost = Number(space.cost ?? 0);
    const [reserveResult] = await connection.query(
      `INSERT INTO space_reserves
        (description, start_date, end_date, cost, occupant_id, user_id, cost_center_id, space_code, created_at, updated_at)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)`,
      [description, periodo.startDate, periodo.endDate, cost, occupantUserId, ownerUserId, costCenter.id, space.space_code],
    );
    const reserveId = reserveResult.insertId;

    await connection.query(
      'INSERT INTO lia_space_space_reserve (lia_space_id, space_reserve_id) VALUES (?, ?)',
      [space.id, reserveId],
    );
    await connection.query(
      'INSERT INTO space_reserve_user (space_reserve_id, user_id) VALUES (?, ?)',
      [reserveId, request.user.id],
    );
    await connection.query(
      `UPDATE cost_centers
          SET total_cost = COALESCE(total_cost, 0) + ?,
              total_debt = COALESCE(total_debt, 0) + ?,
              updated_at = CURRENT_TIMESTAMP
        WHERE id = ?`,
      [cost, cost, costCenter.id],
    );

    await connection.commit();
    tx = false;
    if (convitePendente) {
      enviarConviteBolseiro(convitePendente.email, convitePendente.token).catch((err) => {
        console.error('Erro ao enviar convite de bolseiro:', err.message);
      });
    }
    return response.status(201).json({
      status: 'success',
      message: 'Reserva realizada!',
      data: { id: reserveId },
    });
  } catch (error) {
    if (connection && tx) await connection.rollback();
    console.error(error);
    return response.status(500).json({ status: 'error', message: error.message });
  } finally {
    if (connection) connection.release();
  }
}

async function atualizarReservaEspaco(request, response) {
  const spaceCode = request.params.spaceCode;
  const {
    description,
    start_date: startDate,
    end_date: endDate,
    occupant_id: occupantId,
  } = request.body ?? {};

  const periodo = validarIntervaloDatas(startDate, endDate);
  if (!periodo.ok) {
    return response.status(422).json({
      status: 'error',
      message: periodo.message,
      errors: { start_date: [periodo.message] },
    });
  }

  let connection;
  let tx = false;
  try {
    connection = await pool.getConnection();
    await connection.beginTransaction();
    tx = true;

    const [spaces] = await connection.query(
      'SELECT id FROM lia_spaces WHERE space_code = ? LIMIT 1 FOR UPDATE',
      [spaceCode],
    );
    const [reserves] = await connection.query(
      'SELECT * FROM space_reserves WHERE space_code = ? ORDER BY id DESC LIMIT 1',
      [spaceCode],
    );
    if (!reserves[0]) {
      await connection.rollback();
      tx = false;
      return response.status(404).json({ status: 'error', message: 'Reserva não encontrada.' });
    }
    const [users] = await connection.query('SELECT id FROM users WHERE id = ? LIMIT 1', [occupantId]);
    if (!users[0]) {
      await connection.rollback();
      tx = false;
      return response.status(422).json({
        status: 'error',
        message: 'Utilizador inválido.',
        errors: { occupant_id: ['Utilizador inválido.'] },
      });
    }

    // Impede sobreposição com outras reservas do mesmo posto dentro da transação
    if (spaces[0] && await existeSobreposicao(
      connection, spaces[0].id, periodo.startDate, periodo.endDate, reserves[0].id,
    )) {
      await connection.rollback();
      tx = false;
      return response.status(409).json({
        status: 'error',
        message: 'O posto já está reservado para o período selecionado.',
      });
    }

    await connection.query(
      `UPDATE space_reserves
          SET description = ?, start_date = ?, end_date = ?, occupant_id = ?, user_id = ?,
              updated_at = CURRENT_TIMESTAMP
        WHERE id = ?`,
      [description, periodo.startDate, periodo.endDate, users[0].id, request.user.id, reserves[0].id],
    );

    await connection.commit();
    tx = false;
    return response.status(200).json({ status: 'success', message: 'Reserva Atualizada!' });
  } catch (error) {
    if (connection && tx) await connection.rollback();
    console.error(error);
    return response.status(500).json({ status: 'error', message: error.message });
  } finally {
    if (connection) connection.release();
  }
}

async function pesquisarEquipamentos(request, response) {
  try {
    const search = String(request.query?.search ?? '').trim();
    let itens;
    let kits;

    if (search) {
      const like = `%${search}%`;
      [itens] = await pool.query(
        `SELECT iu.id, i.nome AS name, iu.lia_code, 'item' AS type
           FROM item_unity iu
           INNER JOIN item i ON i.id = iu.item_id
          WHERE i.nome LIKE ? OR iu.lia_code LIKE ?`,
        [like, like],
      );
      [kits] = await pool.query(
        `SELECT ku.id, k.name, ku.lia_code, 'kit' AS type
           FROM kit_unity ku
           INNER JOIN kits k ON k.id = ku.kit_id
          WHERE k.name LIKE ? OR ku.lia_code LIKE ?`,
        [like, like],
      );
    } else {
      [itens] = await pool.query(
        `SELECT iu.id, i.nome AS name, iu.lia_code, 'item' AS type
           FROM item_unity iu
           INNER JOIN item i ON i.id = iu.item_id`,
      );
      [kits] = await pool.query(
        `SELECT ku.id, k.name, ku.lia_code, 'kit' AS type
           FROM kit_unity ku
           INNER JOIN kits k ON k.id = ku.kit_id`,
      );
    }

    return response.status(200).json({
      status: 'success',
      data: [...itens, ...kits],
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({ status: 'error', message: error.message });
  }
}

async function criarPosto(request, response) {
  const spaceCode = request.params.spaceCode;
  const {
    description, pc, teclado, rato, lia_code: liaCode, cost, itens = [], lia_codes: liaCodes = [],
  } = request.body ?? {};

  let connection;
  let tx = false;
  try {
    connection = await pool.getConnection();
    await connection.beginTransaction();
    tx = true;

    for (let i = 0; i < itens.length; i += 1) {
      const code = liaCodes[i];
      const [dup] = await connection.query(
        'SELECT id FROM space_items WHERE lia_code = ? LIMIT 1',
        [code],
      );
      if (dup.length > 0) {
        await connection.rollback();
        tx = false;
        return response.status(422).json({
          status: 'error',
          message: 'O item já está associado a outro posto de trabalho.',
        });
      }
    }

    const [created] = await connection.query(
      `INSERT INTO lia_spaces
        (description, pc, teclado, rato, lia_code, cost, space_code, created_at, updated_at)
       VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)`,
      [description, pc, teclado, rato, liaCode, Number(cost ?? 0), spaceCode],
    );
    const spaceId = created.insertId;

    for (let i = 0; i < itens.length; i += 1) {
      await connection.query(
        `INSERT INTO space_items (lia_space_id, lia_code, description, created_at, updated_at)
         VALUES (?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)`,
        [spaceId, liaCodes[i], itens[i]],
      );
    }

    await connection.commit();
    tx = false;
    return response.status(201).json({ status: 'success', message: 'Novo espaço criado' });
  } catch (error) {
    if (connection && tx) await connection.rollback();
    console.error(error);
    return response.status(500).json({ status: 'error', message: error.message });
  } finally {
    if (connection) connection.release();
  }
}

async function atualizarPosto(request, response) {
  const spaceCode = request.params.spaceCode;
  const {
    description,
    pc,
    teclado,
    rato,
    lia_code: liaCode,
    cost,
    itens = [],
    kits = [],
    lia_codes: liaCodes = [],
  } = request.body ?? {};

  let connection;
  let tx = false;
  try {
    connection = await pool.getConnection();
    await connection.beginTransaction();
    tx = true;

    const [spaces] = await connection.query(
      'SELECT * FROM lia_spaces WHERE space_code = ? LIMIT 1',
      [spaceCode],
    );
    const space = spaces[0];
    if (!space) {
      await connection.rollback();
      tx = false;
      return response.status(404).json({ status: 'error', message: 'Posto não encontrado.' });
    }

    await connection.query('DELETE FROM space_items WHERE lia_space_id = ?', [space.id]);

    const entries = [];
    itens.forEach((desc, idx) => entries.push({ description: desc, code: liaCodes[idx], kind: 'item' }));
    kits.forEach((desc, idx) => entries.push({ description: desc, code: liaCodes[idx], kind: 'kit' }));

    for (const entry of entries) {
      const [dup] = await connection.query(
        'SELECT id FROM space_items WHERE lia_code = ? LIMIT 1',
        [entry.code],
      );
      if (dup.length > 0) {
        await connection.rollback();
        tx = false;
        return response.status(422).json({
          status: 'error',
          message: entry.kind === 'kit'
            ? 'O kit já está associado a outro posto de trabalho.'
            : 'O item já está associado a outro posto de trabalho.',
        });
      }
      await connection.query(
        `INSERT INTO space_items (lia_space_id, lia_code, description, created_at, updated_at)
         VALUES (?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)`,
        [space.id, entry.code, entry.description],
      );
    }

    await connection.query(
      `UPDATE lia_spaces
          SET description = ?, pc = ?, teclado = ?, rato = ?, lia_code = ?, cost = ?,
              space_code = ?, updated_at = CURRENT_TIMESTAMP
        WHERE id = ?`,
      [description, pc, teclado, rato, liaCode, Number(cost ?? 0), spaceCode, space.id],
    );

    await connection.commit();
    tx = false;
    return response.status(200).json({ status: 'success', message: 'Espaço Atualizado!' });
  } catch (error) {
    if (connection && tx) await connection.rollback();
    console.error(error);
    return response.status(500).json({ status: 'error', message: error.message });
  } finally {
    if (connection) connection.release();
  }
}

async function desativarPosto(request, response) {
  let connection;
  let tx = false;
  try {
    const spaceCode = request.params.spaceCode;
    connection = await pool.getConnection();
    await connection.beginTransaction();
    tx = true;

    const [spaces] = await connection.query(
      'SELECT id FROM lia_spaces WHERE space_code = ? LIMIT 1 FOR UPDATE',
      [spaceCode],
    );
    if (!spaces[0]) {
      await connection.rollback();
      tx = false;
      return response.status(404).json({ status: 'error', message: 'Posto não encontrado.' });
    }

    // Encerra apenas atribuições em curso hoje, preservando todo o histórico anterior
    await connection.query(
      `UPDATE space_reserves sr
         INNER JOIN lia_space_space_reserve lssr ON lssr.space_reserve_id = sr.id
          SET sr.end_date = CURDATE(), sr.updated_at = CURRENT_TIMESTAMP
        WHERE lssr.lia_space_id = ?
          AND DATE(sr.start_date) <= CURDATE()
          AND DATE(sr.end_date) > CURDATE()`,
      [spaces[0].id],
    );
    await connection.query(
      `UPDATE lia_spaces
          SET space_code = NULL, updated_at = CURRENT_TIMESTAMP
        WHERE id = ?`,
      [spaces[0].id],
    );

    await connection.commit();
    tx = false;
    return response.status(200).json({ status: 'success', message: 'Posto desativado.' });
  } catch (error) {
    if (connection && tx) await connection.rollback();
    console.error(error);
    return response.status(500).json({ status: 'error', message: error.message });
  } finally {
    if (connection) connection.release();
  }
}

async function meuPosto(request, response) {
  try {
    const userId = request.user.id;
    const hoje = new Date().toISOString().slice(0, 10);

    // Consulta todas as atribuições de posto do bolseiro autenticado
    const [linhas] = await pool.query(
      `SELECT sr.id, sr.description, sr.start_date, sr.end_date, sr.cost,
              sr.space_code, sr.cost_center_id,
              ls.description AS space_description, ls.pc, ls.teclado, ls.rato,
              cc.name AS cost_center_name
         FROM space_reserves sr
         LEFT JOIN lia_space_space_reserve lssr ON lssr.space_reserve_id = sr.id
         LEFT JOIN lia_spaces ls ON ls.id = lssr.lia_space_id
         LEFT JOIN cost_centers cc ON cc.id = sr.cost_center_id
        WHERE sr.occupant_id = ?
        ORDER BY sr.start_date DESC, sr.id DESC`,
      [userId],
    );

    const historico = linhas.map((row) => {
      const startDate = formatDateYmd(row.start_date);
      const endDate = formatDateYmd(row.end_date);
      return {
        ...row,
        start_date: startDate,
        end_date: endDate,
        ativo: Boolean(startDate && endDate && startDate <= hoje && endDate >= hoje),
      };
    });

    const postoAtual = historico.find((item) => item.ativo) ?? null;

    return response.status(200).json({
      status: 'success',
      data: {
        posto_atual: postoAtual,
        historico,
      },
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({ status: 'error', message: error.message });
  }
}

module.exports = {
  obterPosto,
  listarPostos,
  listarReservasEspaco,
  meuPosto,
  verificarDisponibilidade,
  criarReservaEspaco,
  atualizarReservaEspaco,
  pesquisarEquipamentos,
  criarPosto,
  atualizarPosto,
  desativarPosto,
};
