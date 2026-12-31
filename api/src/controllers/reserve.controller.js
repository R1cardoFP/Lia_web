const pool = require('../config/database.config');
const reservationNotificationService = require('../services/reservation-notification.service');
const { canUseCostCenter } = require('../services/cost-center.service');
const {
  calcularDisponibilidadeItem,
  calcularDisponibilidadeKit,
} = require('../services/shared-stock.service');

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
    errors[field] = ['A lista de equipamentos selecionados é inválida.'];
    return [];
  }

  const lines = [];
  value.forEach((line, index) => {
    if (!line || typeof line !== 'object' || Array.isArray(line)) {
      errors[`${field}.${index}.id`] = ['O equipamento selecionado é inválido.'];
      return;
    }

    const id = line.id;
    const quantity = line.quantity;
    if (!isInteger(id)) errors[`${field}.${index}.id`] = ['O identificador do equipamento deve ser um número inteiro.'];
    if (!isInteger(quantity) || Number(quantity) < 1) {
      errors[`${field}.${index}.quantity`] = ['A quantidade deve ser um número inteiro igual ou superior a 1.'];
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
    errors.description = ['O motivo da requisição é obrigatório.'];
  }
  if (!startDate) errors.start_date = ['A data de início não é válida.'];
  if (!endDate) errors.end_date = ['A data de fim não é válida.'];
  if (startDate && endDate && endDate < startDate) {
    errors.end_date = ['A data de fim deve ser igual ou posterior à data de início.'];
  }
  if (!isInteger(costCenterId)) errors.cost_center_id = ['Selecione um centro de custos válido.'];
  if (!isInteger(cyclicId)) errors.ciclica_id = ['Selecione uma periodicidade válida.'];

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

async function checkRequestedStock(
  connection, lines, entity, dates, startDate, endDate, typeLabel, peerContext = {},
) {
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

    const availability = typeLabel === 'Item'
      ? await calcularDisponibilidadeItem(
        connection,
        line.id,
        0,
        dates,
        startDate,
        endDate,
        {
          forUpdate: true,
          strictUnits: true,
          extraKitsByKitId: peerContext.requestedKitsByKitId,
        },
      )
      : await calcularDisponibilidadeKit(
        connection,
        line.id,
        0,
        dates,
        startDate,
        endDate,
        {
          forUpdate: true,
          strictUnits: true,
          extraItemsByItemId: peerContext.requestedItemsByItemId,
          extraKitsByKitId: new Map(
            [...(peerContext.requestedKitsByKitId ?? new Map()).entries()]
              .filter(([kitId]) => Number(kitId) !== Number(line.id)),
          ),
        },
      );
    const minimumAvailable = availability.minimumAvailable;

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
      message: 'Os dados fornecidos são inválidos.',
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

  const itemEntity = { table: 'item', nameColumn: 'nome' };
  const kitEntity = { table: 'kits', nameColumn: 'name' };
  const peerContext = {
    requestedItemsByItemId: new Map(validated.items.map((item) => [Number(item.id), Number(item.quantity)])),
    requestedKitsByKitId: new Map(validated.kits.map((kit) => [Number(kit.id), Number(kit.quantity)])),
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
    if (!(await canUseCostCenter(connection, validated.costCenterId, request.user.id))) {
      return await reject(422, {
        status: 'error',
        message: 'Centro de custos inválido ou não autorizado.',
        errors: { cost_center_id: ['Selecione um centro de custos que esteja autorizado a utilizar.'] },
      });
    }

    const itemCheck = await checkRequestedStock(
      connection, validated.items, itemEntity, dates,
      validated.startDate, validated.endDate, 'Item', peerContext,
    );
    if (itemCheck.error) {
      return await reject(itemCheck.error.status, {
        status: 'error',
        message: itemCheck.error.message,
      });
    }
    const kitCheck = await checkRequestedStock(
      connection, validated.kits, kitEntity, dates,
      validated.startDate, validated.endDate, 'Kit', peerContext,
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
    reserva_id: reservationId,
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

    // O nome vem com a reserva, mesmo que o centro esteja desativado ou a pessoa já não o possa usar
    const costCenterIds = [...new Set(reservations.map((r) => r.cost_center_id).filter((id) => id != null))];
    const [costCenters] = costCenterIds.length > 0
      ? await pool.query(
        `SELECT id, name FROM cost_centers WHERE id IN (${costCenterIds.map(() => '?').join(', ')})`,
        costCenterIds,
      )
      : [[]];

    const costCentersById = new Map(costCenters.map((center) => [String(center.id), center]));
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
      cost_center: costCentersById.get(String(reservation.cost_center_id)) ?? null,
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
              COALESCE(rs.description, 'Pendente') AS estado,
              cc.id AS cost_center_id, cc.name AS cost_center_name
         FROM reserves r
         LEFT JOIN reserve_states rs ON rs.id = r.reserve_state_id
         LEFT JOIN cost_centers cc ON cc.id = r.cost_center_id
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
        cost_center: reservation.cost_center_id == null
          ? null
          : { id: reservation.cost_center_id, name: reservation.cost_center_name },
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
