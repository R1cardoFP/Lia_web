const pool = require('../config/database.config');
const reservationNotificationService = require('../services/reservation-notification.service');

const ESTADOS_RESERVA_BLOQUEANTES = [1, 2, 4, 7];

function isInteger(value) {
  return (typeof value === 'number' && Number.isInteger(value)) ||
    (typeof value === 'string' && /^-?\d+$/.test(value));
}

function parseDate(value) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return null;
  const date = new Date(`${value}T00:00:00Z`);
  return Number.isNaN(date.getTime()) || date.toISOString().slice(0, 10) !== value
    ? null
    : value;
}

function addDay(value) {
  const date = new Date(`${value}T00:00:00Z`);
  date.setUTCDate(date.getUTCDate() + 1);
  return date.toISOString().slice(0, 10);
}

function buildReservationDates(startDate, endDate, cyclicId) {
  const dates = [];
  for (let date = startDate; date <= endDate; date = addDay(date)) {
    const weekday = new Date(`${date}T00:00:00Z`).getUTCDay();
    if (cyclicId === 1 || weekday === cyclicId - 2) dates.push({ date, weekday });
  }
  return dates;
}

function normalizeLines(value, field, errors) {
  if (value == null) return [];
  if (!Array.isArray(value)) {
    errors[field] = ['The field must be an array.'];
    return [];
  }

  const lines = [];
  value.forEach((line, index) => {
    if (!line || typeof line !== 'object' || Array.isArray(line)) {
      errors[`${field}.${index}.id`] = ['The selected item is invalid.'];
      return;
    }

    const id = line.id;
    const quantity = line.quantity;
    if (!isInteger(id)) errors[`${field}.${index}.id`] = ['The ID must be an integer.'];
    if (!isInteger(quantity) || Number(quantity) < 1) {
      errors[`${field}.${index}.quantity`] = ['The quantity must be an integer of at least 1.'];
    }
    if (isInteger(id) && isInteger(quantity) && Number(quantity) >= 1) {
      lines.push({ id: Number(id), quantity: Number(quantity) });
    }
  });
  return lines;
}

function aggregateLines(lines) {
  const byId = new Map();
  for (const line of lines) {
    byId.set(line.id, (byId.get(line.id) ?? 0) + line.quantity);
  }
  return [...byId].map(([id, quantity]) => ({ id, quantity }));
}

function validateRequest(body) {
  const errors = {};
  const description = body.description;
  const startDate = parseDate(body.start_date);
  const endDate = parseDate(body.end_date);
  const costCenterId = body.cost_center_id;
  const cyclicId = body.ciclica_id;

  if (typeof description !== 'string' || description.trim().length === 0) {
    errors.description = ['The description field is required and must be a string.'];
  }
  if (!startDate) errors.start_date = ['The start date is not a valid date.'];
  if (!endDate) errors.end_date = ['The end date is not a valid date.'];
  if (startDate && endDate && endDate < startDate) {
    errors.end_date = ['The end date must be a date after or equal to start date.'];
  }
  if (!isInteger(costCenterId)) errors.cost_center_id = ['The cost center ID must be an integer.'];
  if (!isInteger(cyclicId)) errors.ciclica_id = ['The cyclic ID must be an integer.'];

  const items = normalizeLines(body.items, 'items', errors);
  const kits = normalizeLines(body.kits, 'kits', errors);

  return {
    errors,
    description,
    startDate,
    endDate,
    costCenterId: Number(costCenterId),
    cyclicId: Number(cyclicId),
    items: aggregateLines(items),
    kits: aggregateLines(kits),
  };
}

function activeOnDate(reservation, date, weekday) {
  const startDate = String(reservation.start_date).slice(0, 10);
  const endDate = String(reservation.end_date).slice(0, 10);
  if (date < startDate || date > endDate) return false;
  return reservation.ciclica_id == null || Number(reservation.ciclica_id) === 1 ||
    weekday === Number(reservation.ciclica_id) - 2;
}

async function getStockAndReservations(connection, entity, entityId, startDate, endDate) {
  // Conta apenas unidades soltas quando a reserva é de um item individual
  const standaloneFilter = entity.onlyStandaloneUnits ? ' AND unity.kit_unity_id IS NULL' : '';
  const [availableUnits] = await connection.query(
    `SELECT unity.id
       FROM \`${entity.unitTable}\` unity
      WHERE unity.\`${entity.foreignKey}\` = ? AND unity.\`${entity.stateColumn}\` = 1${standaloneFilter}
      FOR UPDATE`,
    [entityId],
  );
  const [reservations] = await connection.query(
    `SELECT r.start_date, r.end_date, pivot.quantity, r.ciclica_id
       FROM \`${entity.pivotTable}\` pivot
       INNER JOIN reserves r ON pivot.reserve_id = r.id
      WHERE pivot.\`${entity.foreignKey}\` = ?
        AND r.reserve_state_id IN (?, ?, ?, ?)
        AND r.start_date <= ? AND r.end_date >= ?`,
    [entityId, ...ESTADOS_RESERVA_BLOQUEANTES, endDate, startDate],
  );
  return { totalStock: availableUnits.length, reservations };
}

async function checkRequestedStock(connection, lines, entity, dates, startDate, endDate, typeLabel) {
  let totalCostCents = 0;
  for (const line of lines) {
    const [products] = await connection.query(
      `SELECT id, \`${entity.nameColumn}\` AS name, price_day
         FROM \`${entity.table}\`
        WHERE id = ? LIMIT 1`,
      [line.id],
    );
    const product = products[0];
    if (!product) {
      return {
        error: {
          status: 404,
          message: `${typeLabel} ID ${line.id} não encontrado.`,
        },
      };
    }

    const { totalStock, reservations } = await getStockAndReservations(
      connection, entity, line.id, startDate, endDate,
    );
    let minimumAvailable = totalStock;
    for (const { date, weekday } of dates) {
      const occupied = reservations.reduce((total, reservation) =>
        total + (activeOnDate(reservation, date, weekday) ? Number(reservation.quantity) : 0), 0);
      minimumAvailable = Math.min(minimumAvailable, totalStock - occupied);
    }

    if (line.quantity > minimumAvailable) {
      const displayName = typeLabel === 'Item' ? 'O item' : 'O kit';
      return {
        error: {
          status: 422,
          message: `${displayName} '${product.name}' não tem stock suficiente. Máximo disponível: ${minimumAvailable}`,
        },
      };
    }
    if (product.price_day == null) {
      const displayName = typeLabel === 'Item' ? 'O item' : 'O kit';
      return {
        error: {
          status: 422,
          message: `${displayName} '${product.name}' não tem um preço diário definido no sistema. Contacte o administrador.`,
        },
      };
    }
    const priceCents = Math.round(Number(product.price_day) * 100);
    line.price_day = (priceCents / 100).toFixed(2);
    totalCostCents += priceCents * dates.length * line.quantity;
  }
  return { totalCostCents };
}

async function createReservation(request, response) {
  const user = request.user ?? {};
  const profileErrors = {};
  if (typeof user.name !== 'string' || user.name.trim() === '') {
    profileErrors.name = ['O nome é obrigatório.'];
  }
  if (!/^\d{9}$/.test(String(user.phone ?? '').trim())) {
    profileErrors.phone = ['O telemóvel deve ter exatamente 9 dígitos.'];
  }
  const userType = String(user.tipo_user ?? '').trim();
  const hasCourse = typeof user.curso === 'string' && user.curso.trim() !== '';
  const hasStudentNumber = String(user.n_aluno ?? '').trim() !== '';
  const validExplicitType = ['1', '2', '3', '4'].includes(userType);
  // Na app móvel tipo_user pode não existir, sendo aceite quando curso e número estão preenchidos
  if (!validExplicitType && !(userType === '' && hasCourse && hasStudentNumber)) {
    profileErrors.tipo_user = ['Indique o tipo de utilizador no seu perfil.'];
  }
  if (userType === '1' || (userType === '' && (!hasCourse || !hasStudentNumber))) {
    if (!hasCourse) {
      profileErrors.curso = ['Indique o curso no seu perfil.'];
    }
    if (!hasStudentNumber) {
      profileErrors.n_aluno = ['Indique o número de aluno no seu perfil.'];
    }
  }
  if (Number(user.user_type_id) === 6) {
    profileErrors.profile = ['O perfil ainda não está completo.'];
  }

  if (Object.keys(profileErrors).length > 0) {
    return response.status(422).json({
      status: 'error',
      message: 'Complete o seu perfil antes de fazer uma reserva.',
      errors: profileErrors,
    });
  }

  const body = request.body ?? {};
  const validated = validateRequest(body);
  if (Object.keys(validated.errors).length > 0) {
    return response.status(422).json({
      message: 'The given data was invalid.',
      errors: validated.errors,
    });
  }

  if (validated.items.length === 0 && validated.kits.length === 0) {
    return response.status(422).json({
      status: 'error',
      message: 'Adicione pelo menos um kit ou um item para poder concluir!',
    });
  }

  const dates = buildReservationDates(
    validated.startDate,
    validated.endDate,
    validated.cyclicId,
  );
  if (validated.cyclicId !== 1 && dates.length === 0) {
    return response.status(422).json({
      status: 'error',
      message: 'O dia de semana selecionado não existe dentro do período de datas fornecido.',
    });
  }

  const itemEntity = {
    table: 'item',
    nameColumn: 'nome',
    unitTable: 'item_unity',
    stateColumn: 'item_unity_state_id',
    pivotTable: 'item_reserve',
    foreignKey: 'item_id',
    onlyStandaloneUnits: true,
  };
  const kitEntity = {
    table: 'kits',
    nameColumn: 'name',
    unitTable: 'kit_unity',
    stateColumn: 'kit_unity_state_id',
    pivotTable: 'kit_reserve',
    foreignKey: 'kit_id',
  };

  let connection;
  let transactionStarted = false;
  let reservationId;
  async function reject(status, body) {
    if (transactionStarted) {
      try {
        await connection.rollback();
      } catch (rollbackError) {
        console.error(rollbackError);
      }
      transactionStarted = false;
    }
    return response.status(status).json(body);
  }

  try {
    connection = await pool.getConnection();
    await connection.beginTransaction();
    transactionStarted = true;
    const itemCheck = await checkRequestedStock(
      connection, validated.items, itemEntity, dates,
      validated.startDate, validated.endDate, 'Item',
    );
    if (itemCheck.error) {
      return await reject(itemCheck.error.status, {
        status: 'error',
        message: itemCheck.error.message,
      });
    }
    const kitCheck = await checkRequestedStock(
      connection, validated.kits, kitEntity, dates,
      validated.startDate, validated.endDate, 'Kit',
    );
    if (kitCheck.error) {
      return await reject(kitCheck.error.status, {
        status: 'error',
        message: kitCheck.error.message,
      });
    }

    const estimatedCost = (itemCheck.totalCostCents + kitCheck.totalCostCents) / 100;
    const [reserveResult] = await connection.query(
      `INSERT INTO reserves
        (description, cost_center_id, ciclica_id, user_id, start_date, end_date,
         cost, estimated_cost, reserve_state_id, delivery_date, return_date,
         created_at, updated_at)
       VALUES (?, ?, ?, ?, ?, ?, 0, ?, 1, NULL, NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)`,
      [
        validated.description,
        validated.costCenterId,
        validated.cyclicId,
        request.user.id,
        validated.startDate,
        validated.endDate,
        estimatedCost,
      ],
    );
    reservationId = reserveResult.insertId;

    for (const kit of validated.kits) {
      await connection.query(
        'INSERT INTO kit_reserve (reserve_id, kit_id, quantity, price_day) VALUES (?, ?, ?, ?)',
        [reservationId, kit.id, kit.quantity, kit.price_day],
      );
    }
    for (const item of validated.items) {
      await connection.query(
        'INSERT INTO item_reserve (reserve_id, item_id, quantity, price_day) VALUES (?, ?, ?, ?)',
        [reservationId, item.id, item.quantity, item.price_day],
      );
    }
    await connection.commit();
    transactionStarted = false;
  } catch (error) {
    if (connection && transactionStarted) {
      try {
        await connection.rollback();
      } catch (rollbackError) {
        console.error(rollbackError);
      }
    }
    console.error(error);
    return response.status(500).json({
      status: 'error',
      message: `Erro ao salvar reserva: ${error.message}`,
    });
  } finally {
    if (connection) connection.release();
  }

  let notificationWarning;
  try {
    const notification = await reservationNotificationService.notifyManagersOfReservation({
      reservationId,
      description: validated.description,
      requesterName: request.user.name,
    });
    if (notification.skipped) {
      notificationWarning = 'Não existem gestores com email válido para notificar.';
    }
  } catch (error) {
    console.error(`Reserva ${reservationId} criada, mas a notificação por email falhou: ${error.message}`);
    notificationWarning = 'A reserva foi criada, mas não foi possível notificar os gestores por email.';
  }

  return response.status(201).json({
    status: 'success',
    message: 'Reserva efetuada com sucesso!',
    ...(notificationWarning ? { warning: notificationWarning } : {}),
  });
}

async function getReservationHistory(request, response) {
  try {
    const [reservations] = await pool.query(
      'SELECT * FROM reserves WHERE user_id = ? ORDER BY created_at DESC',
      [request.user.id],
    );
    if (reservations.length === 0) {
      return response.status(200).json({ status: 'success', data: [] });
    }

    const hoje = new Date().toISOString().slice(0, 10);
    const atrasadasIds = reservations
      .filter((r) => Number(r.reserve_state_id) === 7 && r.end_date && String(r.end_date).slice(0, 10) < hoje)
      .map((r) => r.id);
    if (atrasadasIds.length > 0) {
      const atualizadas = await reservationNotificationService.markOverdueReservations(
        pool, { ids: atrasadasIds },
      );
      reservations.forEach((r) => {
        if (atualizadas.includes(r.id)) r.reserve_state_id = 4;
      });
      if (atualizadas.length > 0) {
        reservationNotificationService.notifyInBackground(
          'Reservas passaram a atraso, mas o aviso por email falhou',
          () => reservationNotificationService.notifyOverdueReservations(atualizadas),
        );
      }
    }

    const reservationIds = reservations.map((reservation) => reservation.id);
    const placeholders = reservationIds.map(() => '?').join(', ');
    const stateIds = [...new Set(reservations.map((reservation) => reservation.reserve_state_id))];
    const [states] = await pool.query(
      `SELECT * FROM reserve_states
        WHERE id IN (${stateIds.map(() => '?').join(', ')})`,
      stateIds,
    );
    const [itemReserves] = await pool.query(
      `SELECT * FROM item_reserve
        WHERE reserve_id IN (${placeholders})`,
      reservationIds,
    );
    const [kitReserves] = await pool.query(
      `SELECT * FROM kit_reserve
        WHERE reserve_id IN (${placeholders})`,
      reservationIds,
    );

    const itemIds = [...new Set(itemReserves.map((itemReserve) => itemReserve.item_id))];
    const kitIds = [...new Set(kitReserves.map((kitReserve) => kitReserve.kit_id))];
    const [items] = itemIds.length > 0
      ? await pool.query(
        `SELECT * FROM item WHERE id IN (${itemIds.map(() => '?').join(', ')})`,
        itemIds,
      )
      : [[]];
    const [kits] = kitIds.length > 0
      ? await pool.query(
        `SELECT * FROM kits WHERE id IN (${kitIds.map(() => '?').join(', ')})`,
        kitIds,
      )
      : [[]];

    const statesById = new Map(states.map((state) => [String(state.id), state]));
    const itemsById = new Map(items.map((item) => [String(item.id), item]));
    const kitsById = new Map(kits.map((kit) => [String(kit.id), kit]));
    const itemReservesByReservation = new Map();
    const kitReservesByReservation = new Map();

    for (const itemReserve of itemReserves) {
      const reservationKey = String(itemReserve.reserve_id);
      const entries = itemReservesByReservation.get(reservationKey) ?? [];
      const item = itemsById.get(String(itemReserve.item_id));
      entries.push({
        ...itemReserve,
        item: item
          ? { ...item, price_day: itemReserve.price_day ?? item.price_day }
          : null,
      });
      itemReservesByReservation.set(reservationKey, entries);
    }
    for (const kitReserve of kitReserves) {
      const reservationKey = String(kitReserve.reserve_id);
      const entries = kitReservesByReservation.get(reservationKey) ?? [];
      const kit = kitsById.get(String(kitReserve.kit_id));
      entries.push({
        ...kitReserve,
        kit: kit
          ? { ...kit, price_day: kitReserve.price_day ?? kit.price_day }
          : null,
      });
      kitReservesByReservation.set(reservationKey, entries);
    }

    const data = reservations.map((reservation) => ({
      ...reservation,
      reserve_state: statesById.get(String(reservation.reserve_state_id)) ?? null,
      item_reserves: itemReservesByReservation.get(String(reservation.id)) ?? [],
      kit_reserves: kitReservesByReservation.get(String(reservation.id)) ?? [],
    }));

    return response.status(200).json({ status: 'success', data });
  } catch (error) {
    console.error(error);
    return response.status(500).json({
      status: 'error',
      message: `Erro ao carregar o histórico: ${error.message}`,
    });
  }
}

async function getReservationDetails(request, response) {
  try {
    const [reservations] = await pool.query(
      `SELECT r.id, r.reserve_state_id, r.description, r.start_date, r.end_date,
              r.estimated_cost, r.is_paid, r.ciclica_id,
              COALESCE(rs.description, 'Pendente') AS estado
         FROM reserves r
         LEFT JOIN reserve_states rs ON rs.id = r.reserve_state_id
        WHERE r.id = ? AND r.user_id = ?
        LIMIT 1`,
      [request.params.id, request.user.id],
    );
    const reservation = reservations[0];
    if (!reservation) {
      return response.status(404).json({
        status: 'error',
        message: 'Reserva não encontrada ou erro ao carregar dados.',
      });
    }

    const [items] = await pool.query(
      `SELECT i.id, i.nome, i.model, i.image, COALESCE(ir.price_day, i.price_day) AS price_day, ir.quantity
         FROM item_reserve ir
         LEFT JOIN item i ON i.id = ir.item_id
        WHERE ir.reserve_id = ?`,
      [reservation.id],
    );
    const [kits] = await pool.query(
      `SELECT k.id, k.name, k.description, k.image, COALESCE(kr.price_day, k.price_day) AS price_day, kr.quantity
         FROM kit_reserve kr
         LEFT JOIN kits k ON k.id = kr.kit_id
        WHERE kr.reserve_id = ?`,
      [reservation.id],
    );

    return response.status(200).json({
      status: 'success',
      data: {
        id: reservation.id,
        reserve_state_id: reservation.reserve_state_id,
        description: reservation.description,
        start_date: reservation.start_date,
        end_date: reservation.end_date,
        estimated_cost: reservation.estimated_cost,
        is_paid: reservation.is_paid,
        ciclica_id: reservation.ciclica_id,
        estado: reservation.estado,
        itens: items.filter((item) => item.id != null).map((item) => ({
          id: item.id,
          nome: item.nome ?? 'Equipamento Desconhecido',
          model: item.model ?? 'N/A',
          image: item.image ?? null,
          quantidade: item.quantity ?? 1,
          price_day: item.price_day ?? 0,
        })),
        kits: kits.filter((kit) => kit.id != null).map((kit) => ({
          id: kit.id,
          nome: kit.name ?? 'Kit Desconhecido',
          description: kit.description ?? '',
          image: kit.image ?? null,
          quantidade: kit.quantity ?? 1,
          price_day: kit.price_day ?? 0,
        })),
      },
    });
  } catch (error) {
    console.error(error);
    return response.status(404).json({
      status: 'error',
      message: 'Reserva não encontrada ou erro ao carregar dados.',
    });
  }
}

async function cancelReservation(request, response) {
  let connection;
  let transactionStarted = false;
  async function reject(status, message) {
    if (transactionStarted) {
      try {
        await connection.rollback();
      } catch (rollbackError) {
        console.error(rollbackError);
      }
      transactionStarted = false;
    }
    return response.status(status).json({ status: 'error', message });
  }

  try {
    connection = await pool.getConnection();
    await connection.beginTransaction();
    transactionStarted = true;

    const [reservations] = await connection.query(
      'SELECT id, user_id, reserve_state_id FROM reserves WHERE id = ? FOR UPDATE',
      [request.params.id],
    );
    const reservation = reservations[0];
    if (!reservation) {
      return await reject(404, 'Reserva não encontrada.');
    }
    if (Number(reservation.user_id) !== Number(request.user.id)) {
      return await reject(403, 'Não tens permissão para cancelar esta reserva.');
    }
    if (Number(reservation.reserve_state_id) !== 1) {
      return await reject(400, 'Apenas reservas pendentes podem ser canceladas.');
    }

    await connection.query(
      `UPDATE reserves
          SET reserve_state_id = 10, updated_at = CURRENT_TIMESTAMP
        WHERE id = ? AND user_id = ? AND reserve_state_id = 1`,
      [reservation.id, request.user.id],
    );
    await connection.commit();
    transactionStarted = false;
    return response.status(200).json({
      status: 'success',
      message: 'A reserva foi cancelada com sucesso.',
    });
  } catch (error) {
    if (connection && transactionStarted) {
      try {
        await connection.rollback();
      } catch (rollbackError) {
        console.error(rollbackError);
      }
    }
    console.error(error);
    return response.status(500).json({
      status: 'error',
      message: `Erro ao tentar cancelar a reserva: ${error.message}`,
    });
  } finally {
    if (connection) connection.release();
  }
}

module.exports = {
  createReservation,
  getReservationHistory,
  getReservationDetails,
  cancelReservation,
};
