const pool = require('../config/database.config');
const reservationNotificationService = require('../services/reservation-notification.service');

const TERMINAL_STATES = [5, 6, 8, 9, 10];
const LIST_FILTERS = {
  all: null,
  pending: [1],
  delayed: [4, 9],
  ongoing: [7, 8],
  unauthorized: [3],
  completed: [5, 6],
};

function apiError(status, message) {
  const error = new Error(message);
  error.status = status;
  return error;
}

function integerId(value) {
  return /^[1-9]\d*$/.test(String(value)) ? Number(value) : null;
}

function datePart(value) {
  const date = value || new Date();
  return [
    date.getFullYear(),
    String(date.getMonth() + 1).padStart(2, '0'),
    String(date.getDate()).padStart(2, '0'),
  ].join('-');
}

function positiveIds(value) {
  if (!Array.isArray(value)) return [];
  return value.map(integerId).filter(Boolean);
}

async function transaction(db, callback) {
  const connection = await db.getConnection();
  try {
    await connection.beginTransaction();
    const result = await callback(connection);
    await connection.commit();
    return result;
  } catch (error) {
    await connection.rollback();
    throw error;
  } finally {
    connection.release();
  }
}

async function lockedReservation(connection, id) {
  const [rows] = await connection.query(
    'SELECT * FROM reserves WHERE id = ? FOR UPDATE',
    [id],
  );
  if (!rows.length) throw apiError(404, 'Reserva não encontrada.');
  return rows[0];
}

async function releaseReservationResources(connection, id, reserve) {
  await connection.query(
    'DELETE iur FROM item_unity_reserve iur JOIN item_reserve ir ON ir.id = iur.item_reserve_id WHERE ir.reserve_id = ?',
    [id],
  );
  await connection.query(
    'DELETE kur FROM kit_unity_reserve kur JOIN kit_reserve kr ON kr.id = kur.kit_reserve_id WHERE kr.reserve_id = ?',
    [id],
  );
  const cost = Number(reserve.cost || 0);
  if (reserve.cost_center_id && cost > 0) {
    await connection.query(
      `UPDATE cost_centers SET total_cost = GREATEST(0, total_cost - ?),
              total_debt = IF(?, total_debt, GREATEST(0, total_debt - ?)) WHERE id = ?`,
      [cost, Number(reserve.is_paid) === 1 ? 1 : 0, cost, reserve.cost_center_id],
    );
  }
}

async function getReservationList(db, filter) {
  if (!Object.prototype.hasOwnProperty.call(LIST_FILTERS, filter)) {
    throw apiError(422, 'Filtro de reservas inválido.');
  }

  if (filter === 'delayed') {
    const overdueIds = await reservationNotificationService.markOverdueReservations(db);
    if (overdueIds.length > 0) {
      reservationNotificationService.notifyInBackground(
        'Reservas passaram a atraso, mas o aviso por email falhou',
        () => reservationNotificationService.notifyOverdueReservations(overdueIds, db),
      );
    }
  }

  const states = LIST_FILTERS[filter];
  const where = states ? 'WHERE r.reserve_state_id IN (?)' : '';
  const [rows] = await db.query(
    `SELECT r.*, u.name AS user_name, u.n_aluno AS user_n_aluno, u.email AS user_email,
            u.phone AS user_phone, c.dia_semana AS ciclica_dia_semana,
            rs.description AS state_description
       FROM reserves r
       LEFT JOIN users u ON u.id = r.user_id
       LEFT JOIN ciclica c ON c.id = r.ciclica_id
       LEFT JOIN reserve_states rs ON rs.id = r.reserve_state_id
       ${where}
      ORDER BY r.created_at DESC`,
    states ? [states] : [],
  );
  return rows.map((row) => ({
    ...row,
    user: {
      id: row.user_id,
      name: row.user_name,
      n_aluno: row.user_n_aluno,
      email: row.user_email,
      phone: row.user_phone,
    },
    ciclica: row.ciclica_id == null ? null : { id: row.ciclica_id, dia_semana: row.ciclica_dia_semana },
    reserveState: { id: row.reserve_state_id, description: row.state_description },
  }));
}

async function getReservationDetails(db, id) {
  const [reserves] = await db.query(
    `SELECT r.*, u.name AS user_name, u.n_aluno AS user_n_aluno, u.email AS user_email,
            u.phone AS user_phone, c.dia_semana AS ciclica_dia_semana,
            rs.description AS state_description, cc.name AS cost_center_name
       FROM reserves r
       LEFT JOIN users u ON u.id = r.user_id
       LEFT JOIN ciclica c ON c.id = r.ciclica_id
       LEFT JOIN reserve_states rs ON rs.id = r.reserve_state_id
       LEFT JOIN cost_centers cc ON cc.id = r.cost_center_id
      WHERE r.id = ? LIMIT 1`,
    [id],
  );
  if (!reserves.length) throw apiError(404, 'Reserva não encontrada.');
  const row = reserves[0];
  const reserve = {
    ...row,
    user: { id: row.user_id, name: row.user_name, n_aluno: row.user_n_aluno, email: row.user_email, phone: row.user_phone },
    ciclica: row.ciclica_id == null ? null : { id: row.ciclica_id, dia_semana: row.ciclica_dia_semana },
    reserveState: { id: row.reserve_state_id, description: row.state_description },
    costCenter: row.cost_center_id == null ? null : { id: row.cost_center_id, name: row.cost_center_name },
  };
  const [itemLines] = await db.query(
    `SELECT ir.*, i.nome AS item_nome, i.model AS item_model,
            COALESCE(ir.price_day, i.price_day) AS item_price_day
       FROM item_reserve ir LEFT JOIN item i ON i.id = ir.item_id
      WHERE ir.reserve_id = ? ORDER BY ir.id`,
    [id],
  );
  const [kitLines] = await db.query(
    `SELECT kr.*, k.name AS kit_name, k.description AS kit_description,
            COALESCE(kr.price_day, k.price_day) AS kit_price_day
       FROM kit_reserve kr LEFT JOIN kits k ON k.id = kr.kit_id
      WHERE kr.reserve_id = ? ORDER BY kr.id`,
    [id],
  );
  const [assignedItems] = await db.query(
    `SELECT iur.item_reserve_id, iu.id, iu.item_id, iu.kit_unity_id, iu.lia_code, iu.ipvc_ref
       FROM item_unity_reserve iur JOIN item_unity iu ON iu.id = iur.item_unity_id
       JOIN item_reserve ir ON ir.id = iur.item_reserve_id WHERE ir.reserve_id = ?`,
    [id],
  );
  const [assignedKits] = await db.query(
    `SELECT kur.kit_reserve_id, ku.id, ku.kit_id, ku.lia_code
       FROM kit_unity_reserve kur JOIN kit_unity ku ON ku.id = kur.kit_unity_id
       JOIN kit_reserve kr ON kr.id = kur.kit_reserve_id WHERE kr.reserve_id = ?`,
    [id],
  );
  const [activeItems] = await db.query(
    `SELECT DISTINCT iur.item_unity_id AS id FROM item_unity_reserve iur
       JOIN item_reserve ir ON ir.id = iur.item_reserve_id JOIN reserves r ON r.id = ir.reserve_id
      WHERE r.reserve_state_id IN (4, 7) AND r.id <> ?`,
    [id],
  );
  const [activeKits] = await db.query(
    `SELECT DISTINCT kur.kit_unity_id AS id FROM kit_unity_reserve kur
       JOIN kit_reserve kr ON kr.id = kur.kit_reserve_id JOIN reserves r ON r.id = kr.reserve_id
      WHERE r.reserve_state_id IN (4, 7) AND r.id <> ?`,
    [id],
  );
  const [availableItems] = await db.query(
    `SELECT iu.id, iu.item_id, iu.kit_unity_id, iu.lia_code, iu.ipvc_ref
       FROM item_unity iu WHERE iu.item_unity_state_id = 1`,
  );
  const [availableKits] = await db.query(
    `SELECT ku.id, ku.kit_id, ku.lia_code FROM kit_unity ku WHERE ku.kit_unity_state_id = 1`,
  );
  const [kitContents] = await db.query(
    `SELECT iu.id, iu.kit_unity_id, iu.item_unity_state_id, ku.kit_id
       FROM item_unity iu JOIN kit_unity ku ON ku.id = iu.kit_unity_id`,
  );
  const activeItemIds = new Set(activeItems.map((unit) => Number(unit.id)));
  const activeKitIds = new Set(activeKits.map((unit) => Number(unit.id)));
  const unavailableKitIds = new Set(kitContents
    .filter((unit) => Number(unit.item_unity_state_id) !== 1 || activeItemIds.has(Number(unit.id)))
    .map((unit) => Number(unit.kit_unity_id)));
  const activeKitContents = new Set(kitContents
    .filter((unit) => activeKitIds.has(Number(unit.kit_unity_id)))
    .map((unit) => Number(unit.id)));
  const reservationKitIds = new Set(kitLines.map((line) => Number(line.kit_id)));
  const assignedItemIds = new Set(assignedItems.map((unit) => Number(unit.id)));
  const reservedItemIds = new Set(kitContents
    .filter((unit) => reservationKitIds.has(Number(unit.kit_id)))
    .map((unit) => Number(unit.id)));
  const unavailableItems = new Set([...activeItemIds, ...activeKitContents, ...reservedItemIds]);

  const reserve_itens = itemLines.map((line) => {
    const assigned_unities = assignedItems.filter((unit) => Number(unit.item_reserve_id) === Number(line.id));
    return {
      ...line,
      item: { id: line.item_id, nome: line.item_nome, model: line.item_model, price_day: line.item_price_day },
      assigned_unities,
      assigned_count: assigned_unities.length,
      available_unities: availableItems.filter((unit) =>
        Number(unit.item_id) === Number(line.item_id) && !unavailableItems.has(Number(unit.id)) && !assignedItemIds.has(Number(unit.id))),
    };
  });
  const reserve_kits = kitLines.map((line) => {
    const assigned_unities = assignedKits.filter((unit) => Number(unit.kit_reserve_id) === Number(line.id));
    return {
      ...line,
      kit: { id: line.kit_id, name: line.kit_name, description: line.kit_description, price_day: line.kit_price_day },
      assigned_unities,
      assigned_count: assigned_unities.length,
      available_unities: availableKits.filter((unit) =>
        Number(unit.kit_id) === Number(line.kit_id) &&
        !activeKitIds.has(Number(unit.id)) && !unavailableKitIds.has(Number(unit.id))),
    };
  });

  return {
    reserve,
    reserve_itens,
    reserve_kits,
    itens: [...new Map(itemLines.map((line) => [line.item_id, {
      id: line.item_id, nome: line.item_nome, model: line.item_model, price_day: line.item_price_day,
    }])).values()],
    kits: [...new Map(kitLines.map((line) => [line.kit_id, {
      id: line.kit_id, name: line.kit_name, description: line.kit_description, price_day: line.kit_price_day,
    }])).values()],
  };
}

function assignmentLines(input) {
  if (!input || typeof input !== 'object' || Array.isArray(input)) return [];
  const lines = [];
  for (const [lineKey, values] of Object.entries(input)) {
    const lineId = integerId(lineKey);
    if (!lineId || !Array.isArray(values)) throw apiError(422, 'Atribuição de unidades inválida.');
    const ids = values.filter((value) => value !== '' && value != null).map(integerId);
    if (ids.some((value) => !value)) throw apiError(422, 'Atribuição de unidades inválida.');
    lines.push({ lineId, ids });
  }
  return lines;
}

function validateUniqueIds(itemIds, kitIds) {
  if (itemIds.length + kitIds.length === 0) throw apiError(422, 'Selecione pelo menos uma unidade para entregar.');
  if (new Set(itemIds).size !== itemIds.length) throw apiError(422, 'Erro de Atribuição: selecionou o mesmo item mais do que uma vez nesta reserva.');
  if (new Set(kitIds).size !== kitIds.length) throw apiError(422, 'Erro de Atribuição: selecionou a mesma mala (Kit) mais do que uma vez nesta reserva.');
}

function validateUniqueReferences(units) {
  for (const field of ['lia_code', 'ipvc_ref']) {
    const references = units
      .map((unit) => unit[field])
      .filter((value) => typeof value === 'string' && value.trim())
      .map((value) => value.trim().toLowerCase());
    if (new Set(references).size !== references.length) {
      const label = field === 'lia_code' ? 'LIA' : 'IPVC';
      throw apiError(422, `Erro de Atribuição: as referências ${label} das unidades entregues têm de ser diferentes.`);
    }
  }
}

function createAdminReservationController(
  db = pool,
  clock = () => new Date(),
  notifications = reservationNotificationService,
) {
  function notifyDecision(id, approved) {
    notifications.notifyInBackground(
      `Reserva ${id} ${approved ? 'autorizada' : 'recusada'}, mas a notificação por email falhou`,
      () => notifications.notifyRequesterOfDecision({ reservationId: id, approved }, db),
    );
  }

  async function deliver(id, body) {
    const itemAssignments = assignmentLines(body.atribuicao);
    const kitAssignments = assignmentLines(body.atribuicao_kit);
    const itemIds = itemAssignments.flatMap((line) => line.ids);
    const kitIds = kitAssignments.flatMap((line) => line.ids);
    validateUniqueIds(itemIds, kitIds);

    await transaction(db, async (connection) => {
      const reserve = await lockedReservation(connection, id);
      if (Number(reserve.reserve_state_id) !== 2) throw apiError(409, 'A reserva não está autorizada para entrega.');
      const today = datePart(clock());
      const startDate = String(reserve.start_date).slice(0, 10);
      const endDate = String(reserve.end_date).slice(0, 10);
      if (today < startDate || today > endDate) {
        throw apiError(409, 'A entrega só pode ser realizada durante o período autorizado da reserva.');
      }
      const selectedUnits = [];
      for (const assignment of itemAssignments) {
        const [lines] = await connection.query(
          'SELECT id, item_id, quantity FROM item_reserve WHERE id = ? AND reserve_id = ? FOR UPDATE',
          [assignment.lineId, id],
        );
        if (!lines.length) throw apiError(422, 'O item selecionado não pertence a esta reserva.');
        const [counts] = await connection.query('SELECT COUNT(*) AS count FROM item_unity_reserve WHERE item_reserve_id = ?', [assignment.lineId]);
        if (assignment.ids.length > Math.max(0, Number(lines[0].quantity || 1) - Number(counts[0].count))) {
          throw apiError(422, 'A quantidade de unidades atribuídas excede a quantidade pedida.');
        }
        for (const unitId of assignment.ids) {
          const [units] = await connection.query(
            'SELECT id, lia_code, ipvc_ref FROM item_unity WHERE id = ? AND item_id = ? AND item_unity_state_id = 1 FOR UPDATE',
            [unitId, lines[0].item_id],
          );
          if (!units.length) throw apiError(422, 'Uma das unidades de item não está disponível ou não corresponde ao pedido.');
          selectedUnits.push(units[0]);
        }
      }
      for (const assignment of kitAssignments) {
        const [lines] = await connection.query(
          'SELECT id, kit_id, quantity FROM kit_reserve WHERE id = ? AND reserve_id = ? FOR UPDATE',
          [assignment.lineId, id],
        );
        if (!lines.length) throw apiError(422, 'O kit selecionado não pertence a esta reserva.');
        const [counts] = await connection.query('SELECT COUNT(*) AS count FROM kit_unity_reserve WHERE kit_reserve_id = ?', [assignment.lineId]);
        if (assignment.ids.length > Math.max(0, Number(lines[0].quantity || 1) - Number(counts[0].count))) {
          throw apiError(422, 'A quantidade de unidades atribuídas excede a quantidade pedida.');
        }
        for (const unitId of assignment.ids) {
          const [units] = await connection.query(
            'SELECT id, lia_code, ipvc_ref FROM kit_unity WHERE id = ? AND kit_id = ? AND kit_unity_state_id = 1 FOR UPDATE',
            [unitId, lines[0].kit_id],
          );
          if (!units.length) throw apiError(422, 'Uma das unidades de kit não está disponível ou não corresponde ao pedido.');
          selectedUnits.push(units[0]);
          const [incomplete] = await connection.query(
            'SELECT id FROM item_unity WHERE kit_unity_id = ? AND item_unity_state_id <> 1 LIMIT 1',
            [unitId],
          );
          if (incomplete.length) throw apiError(422, 'O kit selecionado contém peças indisponíveis.');
        }
      }
      validateUniqueReferences(selectedUnits);
      if (itemIds.length && kitIds.length) {
        const [conflicts] = await connection.query(
          'SELECT id FROM item_unity WHERE id IN (?) AND kit_unity_id IN (?) LIMIT 1',
          [itemIds, kitIds],
        );
        if (conflicts.length) throw apiError(422, 'Erro de Atribuição: uma peça selecionada já se encontra dentro de uma das malas selecionadas.');
      }
      if (itemIds.length) {
        const [alreadyAssigned] = await connection.query(
          `SELECT iur.item_unity_id FROM item_unity_reserve iur
             JOIN item_reserve ir ON ir.id = iur.item_reserve_id
            WHERE iur.item_unity_id IN (?) AND ir.reserve_id = ? LIMIT 1`,
          [itemIds, id],
        );
        if (alreadyAssigned.length) throw apiError(409, 'Uma das unidades de item já está atribuída nesta reserva.');
        const [insideRequestedKit] = await connection.query(
          `SELECT iu.id FROM item_unity iu
             JOIN kit_unity ku ON ku.id = iu.kit_unity_id
             JOIN kit_reserve kr ON kr.kit_id = ku.kit_id
            WHERE iu.id IN (?) AND kr.reserve_id = ? LIMIT 1`,
          [itemIds, id],
        );
        if (insideRequestedKit.length) throw apiError(422, 'Uma peça dentro de um kit pedido não pode ser atribuída individualmente.');
      }
      if (kitIds.length) {
        const [alreadyAssigned] = await connection.query(
          `SELECT kur.kit_unity_id FROM kit_unity_reserve kur
             JOIN kit_reserve kr ON kr.id = kur.kit_reserve_id
            WHERE kur.kit_unity_id IN (?) AND kr.reserve_id = ? LIMIT 1`,
          [kitIds, id],
        );
        if (alreadyAssigned.length) throw apiError(409, 'Uma das unidades de kit já está atribuída nesta reserva.');
      }
      if (itemIds.length) {
        const [busyItems] = await connection.query(
          `SELECT iur.item_unity_id FROM item_unity_reserve iur
             JOIN item_reserve ir ON ir.id = iur.item_reserve_id JOIN reserves r ON r.id = ir.reserve_id
            WHERE iur.item_unity_id IN (?) AND r.reserve_state_id IN (4, 7) AND r.id <> ? LIMIT 1`,
          [itemIds, id],
        );
        if (busyItems.length) throw apiError(409, 'Erro de Atribuição: um dos itens selecionados já se encontra atribuído a outra reserva em curso.');
        const [busyKitContents] = await connection.query(
          `SELECT iu.id FROM item_unity iu
             JOIN kit_unity_reserve kur ON kur.kit_unity_id = iu.kit_unity_id
             JOIN kit_reserve kr ON kr.id = kur.kit_reserve_id JOIN reserves r ON r.id = kr.reserve_id
            WHERE iu.id IN (?) AND r.reserve_state_id IN (4, 7) AND r.id <> ? LIMIT 1`,
          [itemIds, id],
        );
        if (busyKitContents.length) throw apiError(409, 'Erro de Atribuição: uma das peças selecionadas está dentro de um kit entregue noutra reserva em curso.');
      }
      if (kitIds.length) {
        const [busyKits] = await connection.query(
          `SELECT kur.kit_unity_id FROM kit_unity_reserve kur
             JOIN kit_reserve kr ON kr.id = kur.kit_reserve_id JOIN reserves r ON r.id = kr.reserve_id
            WHERE kur.kit_unity_id IN (?) AND r.reserve_state_id IN (4, 7) AND r.id <> ? LIMIT 1`,
          [kitIds, id],
        );
        if (busyKits.length) throw apiError(409, 'Erro de Atribuição: uma das malas selecionadas já se encontra atribuída a outra reserva em curso.');
        const [busyContents] = await connection.query(
          `SELECT iur.item_unity_id FROM item_unity_reserve iur
             JOIN item_reserve ir ON ir.id = iur.item_reserve_id JOIN reserves r ON r.id = ir.reserve_id
             JOIN item_unity iu ON iu.id = iur.item_unity_id
            WHERE iu.kit_unity_id IN (?) AND r.reserve_state_id IN (4, 7) AND r.id <> ? LIMIT 1`,
          [kitIds, id],
        );
        if (busyContents.length) throw apiError(409, 'O kit contém uma peça atribuída individualmente a outra reserva em curso.');
      }
      for (const assignment of itemAssignments) {
        for (const unitId of assignment.ids) {
          await connection.query('INSERT INTO item_unity_reserve (item_reserve_id, item_unity_id) VALUES (?, ?)', [assignment.lineId, unitId]);
        }
      }
      for (const assignment of kitAssignments) {
        for (const unitId of assignment.ids) {
          await connection.query('INSERT INTO kit_unity_reserve (kit_reserve_id, kit_unity_id) VALUES (?, ?)', [assignment.lineId, unitId]);
        }
      }
      await connection.query(
        'UPDATE reserves SET reserve_state_id = 7, delivery_date = ? WHERE id = ?',
        [datePart(clock()), id],
      );
    });
  }

  async function authorize(id) {
    const changed = await transaction(db, async (connection) => {
      const reserve = await lockedReservation(connection, id);
      if (Number(reserve.reserve_state_id) === 1) {
        const oldCost = Number(reserve.cost || 0);
        const cost = Number(reserve.estimated_cost || 0);
        await connection.query('UPDATE reserves SET cost = ? WHERE id = ?', [cost, id]);
        if (reserve.cost_center_id) {
          await connection.query(
            `UPDATE cost_centers
                SET total_cost = GREATEST(0, total_cost - ? + ?),
                    total_debt = GREATEST(0, total_debt - ? + ?)
              WHERE id = ?`,
            [oldCost, cost, oldCost, cost, reserve.cost_center_id],
          );
        }
      }
      await connection.query('UPDATE reserves SET reserve_state_id = 2 WHERE id = ?', [id]);
      return Number(reserve.reserve_state_id) !== 2;
    });
    if (changed) notifyDecision(id, true);
  }

  async function decline(id) {
    await transaction(db, async (connection) => {
      const reserve = await lockedReservation(connection, id);
      if (Number(reserve.reserve_state_id) !== 1) {
        throw apiError(409, 'Apenas reservas pendentes podem ser recusadas.');
      }
      await releaseReservationResources(connection, id, reserve);
      await connection.query(
        'UPDATE reserves SET reserve_state_id = 3, cost = 0 WHERE id = ?',
        [id],
      );
    });
    notifyDecision(id, false);
  }

  async function receive(id, body) {
    const brokenItems = positiveIds(body.broken_items);
    const brokenKits = positiveIds(body.broken_kits);
    if ((body.broken_items != null && !Array.isArray(body.broken_items)) ||
        (body.broken_kits != null && !Array.isArray(body.broken_kits))) {
      throw apiError(422, 'Lista de unidades avariadas inválida.');
    }
    if (new Set(brokenItems).size !== brokenItems.length || new Set(brokenKits).size !== brokenKits.length) {
      throw apiError(422, 'Uma unidade avariada foi selecionada mais do que uma vez.');
    }

    return transaction(db, async (connection) => {
      const reserve = await lockedReservation(connection, id);
      if (![4, 7].includes(Number(reserve.reserve_state_id))) throw apiError(409, 'A reserva não está em estado de devolução.');
      const [itemUnits] = await connection.query(
        `SELECT iu.id, iu.kit_unity_id FROM item_unity_reserve iur
           JOIN item_reserve ir ON ir.id = iur.item_reserve_id JOIN item_unity iu ON iu.id = iur.item_unity_id
          WHERE ir.reserve_id = ?`,
        [id],
      );
      const [kitUnits] = await connection.query(
        `SELECT ku.id FROM kit_unity_reserve kur
           JOIN kit_reserve kr ON kr.id = kur.kit_reserve_id JOIN kit_unity ku ON ku.id = kur.kit_unity_id
          WHERE kr.reserve_id = ?`,
        [id],
      );
      const validItems = new Set(itemUnits.map((unit) => Number(unit.id)));
      const validKits = new Set(kitUnits.map((unit) => Number(unit.id)));
      if (brokenItems.some((unitId) => !validItems.has(unitId)) || brokenKits.some((unitId) => !validKits.has(unitId))) {
        throw apiError(422, 'A unidade selecionada não pertence a esta reserva.');
      }
      const notes = typeof body.return_notes === 'string' ? body.return_notes.trim() : '';
      const issue = notes || `Avaria registada na devolução da Reserva #${id}`;
      const incompleteKits = new Set(itemUnits
        .filter((unit) => brokenItems.includes(Number(unit.id)) && unit.kit_unity_id)
        .map((unit) => Number(unit.kit_unity_id)));
      for (const unit of itemUnits) {
        const broken = brokenItems.includes(Number(unit.id));
        await connection.query(
          'UPDATE item_unity SET item_unity_state_id = ?, observacoes = ? WHERE id = ?',
          [broken ? 4 : 1, broken ? issue : null, unit.id],
        );
      }
      for (const unit of kitUnits) {
        const broken = brokenKits.includes(Number(unit.id)) || incompleteKits.has(Number(unit.id));
        const kitNote = broken
          ? (brokenKits.includes(Number(unit.id)) ? issue : `Mala incompleta/bloqueada devido a avaria de um item interno (Reserva #${id})`)
          : null;
        await connection.query(
          'UPDATE kit_unity SET kit_unity_state_id = ?, observacoes = ? WHERE id = ?',
          [broken ? 4 : 1, kitNote, unit.id],
        );
        await connection.query(
          'UPDATE item_unity SET item_unity_state_id = ?, observacoes = ? WHERE kit_unity_id = ?',
          [broken ? 4 : 1, broken ? `Bloqueado devido a avaria/falha no Kit (Reserva #${id})` : null, unit.id],
        );
      }
      const today = datePart(clock());
      const returnedState = String(reserve.end_date).slice(0, 10) >= today ? 8 : 9;
      // Sem danos marcados nem problema descrito, a reserva fica logo finalizada
      const hasProblems = Boolean(notes || body.broken_items?.length || body.broken_kits?.length);
      const newState = hasProblems ? returnedState : completedState(reserve);
      await connection.query(
        'UPDATE reserves SET return_date = ?, return_notes = ?, reserve_state_id = ? WHERE id = ?',
        [today, notes || reserve.return_notes || null, newState, id],
      );
      return { reserve_state_id: newState };
    });
  }

  // Concluída (5) ou Concluída Fora de Prazo (6)
  function completedState(reserve) {
    return String(reserve.end_date).slice(0, 10) >= datePart(clock()) ? 5 : 6;
  }

  async function finalize(id) {
    await transaction(db, async (connection) => {
      const reserve = await lockedReservation(connection, id);
      if (![8, 9].includes(Number(reserve.reserve_state_id))) throw apiError(409, 'A reserva ainda não pode ser finalizada.');
      await connection.query('UPDATE reserves SET reserve_state_id = ? WHERE id = ?', [completedState(reserve), id]);
    });
  }

  async function pay(id) {
    await transaction(db, async (connection) => {
      const reserve = await lockedReservation(connection, id);
      const cost = Number(reserve.cost || 0);
      if (cost <= 0 || Number(reserve.is_paid) === 1) throw apiError(409, 'Esta reserva já se encontra paga ou não tem valor a cobrar.');
      await connection.query('UPDATE reserves SET is_paid = 1 WHERE id = ?', [id]);
      if (reserve.cost_center_id) {
        await connection.query(
          'UPDATE cost_centers SET total_debt = GREATEST(0, total_debt - ?) WHERE id = ?',
          [cost, reserve.cost_center_id],
        );
      }
    });
  }

  async function cancel(id) {
    await transaction(db, async (connection) => {
      const reserve = await lockedReservation(connection, id);
      if (TERMINAL_STATES.includes(Number(reserve.reserve_state_id))) {
        throw apiError(409, 'Esta reserva já está concluída, devolvida ou cancelada — não pode ser cancelada.');
      }
      await releaseReservationResources(connection, id, reserve);
      await connection.query('UPDATE reserves SET reserve_state_id = 10, cost = 0 WHERE id = ?', [id]);
    });
  }

  function handler(callback, successMessage) {
    return async (request, response) => {
      try {
        const data = await callback(request);
        const message = typeof successMessage === 'function' ? successMessage(data) : successMessage;
        return response.status(200).json({ status: 'success', message, data: data ?? null });
      } catch (error) {
        if (!error.status) console.error(error);
        return response.status(error.status || 500).json({
          status: 'error',
          message: error.status ? error.message : 'Erro ao processar a operação da reserva.',
        });
      }
    };
  }

  return {
    list: handler(async (request) => getReservationList(db, request.query.filter || 'all')),
    details: handler(async (request) => getReservationDetails(db, integerId(request.params.id) || (() => { throw apiError(422, 'ID de reserva inválido.'); })())),
    authorize: handler(async (request) => authorize(integerId(request.params.id) || (() => { throw apiError(422, 'ID de reserva inválido.'); })()), 'Reserva autorizada com sucesso!'),
    decline: handler(async (request) => decline(integerId(request.params.id) || (() => { throw apiError(422, 'ID de reserva inválido.'); })()), 'Reserva recusada.'),
    deliver: handler(async (request) => deliver(integerId(request.params.id) || (() => { throw apiError(422, 'ID de reserva inválido.'); })(), request.body || {}), 'Equipamentos entregues e atribuídos com sucesso!'),
    receive: handler(async (request) => receive(integerId(request.params.id) || (() => { throw apiError(422, 'ID de reserva inválido.'); })(), request.body || {}), (data) => ([5, 6].includes(data.reserve_state_id)
      ? 'Material recebido. A reserva fica concluída!'
      : 'Material recebido e estados sincronizados com sucesso!')),
    finalize: handler(async (request) => finalize(integerId(request.params.id) || (() => { throw apiError(422, 'ID de reserva inválido.'); })()), 'Reserva finalizada com sucesso e processo fechado!'),
    pay: handler(async (request) => pay(integerId(request.params.id) || (() => { throw apiError(422, 'ID de reserva inválido.'); })()), 'Reserva marcada como paga!'),
    cancel: handler(async (request) => cancel(integerId(request.params.id) || (() => { throw apiError(422, 'ID de reserva inválido.'); })()), 'Reserva cancelada. As unidades atribuídas voltaram a ficar disponíveis.'),
  };
}

const controller = createAdminReservationController();
module.exports = {
  ...controller,
  createAdminReservationController,
  getReservationList,
  getReservationDetails,
  validateUniqueIds,
};
