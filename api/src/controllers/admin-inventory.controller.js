const pool = require('../config/database.config');

const ITEM_FIELDS = [
  'nome', 'model', 'preco', 'price_day', 'quantity', 'categoria_id',
  'observation', 'acessorio', 'image',
];
const KIT_FIELDS = ['name', 'description', 'price', 'price_day', 'quantity', 'image'];

function respondError(response, status, message, errors = {}) {
  return response.status(status).json({ status: 'error', message, errors });
}

function invalid(message, field) {
  return { status: 422, message, errors: field ? { [field]: [message] } : {} };
}

function hasDuplicates(values) {
  return new Set(values.filter((value) => value != null && value !== '')).size
    !== values.filter((value) => value != null && value !== '').length;
}

async function findItemUnitConflicts(connection, units, excludedIds = []) {
  const clauses = [];
  const values = [];
  for (const field of ['lia_code', 'ipvc_ref', 'serial_number']) {
    const identifiers = units.map((unit) => unit[field]).filter((value) => value != null && value !== '');
    if (identifiers.length) {
      clauses.push(`${field} IN (${identifiers.map(() => '?').join(',')})`);
      values.push(...identifiers);
    }
  }
  if (!clauses.length) return [];
  const exclusion = excludedIds.length
    ? ` AND id NOT IN (${excludedIds.map(() => '?').join(',')})`
    : '';
  const [rows] = await connection.query(
    `SELECT id FROM item_unity WHERE (${clauses.join(' OR ')})${exclusion} LIMIT 1`,
    [...values, ...excludedIds],
  );
  return rows;
}

function hasDuplicateUnitIdentifiers(units) {
  return ['lia_code', 'ipvc_ref', 'serial_number'].some((field) =>
    hasDuplicates(units.map((unit) => unit[field])));
}

function validPrice(value) {
  return value !== undefined && value !== null && value !== '' &&
    Number.isFinite(Number(value)) && Number(value) >= 0;
}

function validCode(value) {
  return typeof value === 'string' && value.trim().length > 0 && value.trim().length <= 190;
}

function validAcquisitionDate(value) {
  if (value == null || value === '') return true;
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const date = new Date(`${value}T00:00:00Z`);
  return !Number.isNaN(date.getTime()) &&
    date.toISOString().slice(0, 10) === value &&
    value <= new Date().toISOString().slice(0, 10);
}

function validateUnits(units, quantity, field = 'lia_codes') {
  if (!Array.isArray(units) || units.length !== Number(quantity) || units.length < 1) {
    return invalid('A quantidade de unidades não corresponde à quantidade indicada.', field);
  }
  const invalidDateIndex = units.findIndex((unit) => !validAcquisitionDate(unit.data_aquisicao));
  if (invalidDateIndex !== -1) {
    return invalid(
      'A data de aquisição deve ser válida no formato AAAA-MM-DD e não pode ser futura.',
      `data_aquisicao.${invalidDateIndex}`,
    );
  }
  const codes = units.map((unit) => unit.lia_code);
  if (codes.some((code) => typeof code !== 'string' || !code.trim()) || hasDuplicates(codes)) {
    return invalid('Os códigos LIA são obrigatórios e não podem repetir-se.', field);
  }
  return null;
}

function queryError(error, response, message) {
  console.error(error);
  return respondError(response, 500, message);
}

async function findItem(connection, id, lock = false) {
  const [rows] = await connection.query(
    `SELECT i.*, c.description AS category_description, c.image AS category_image
       FROM item i LEFT JOIN item_categories c ON c.id = i.categoria_id
      WHERE i.id = ? ${lock ? 'FOR UPDATE' : ''}`,
    [id],
  );
  if (!rows[0]) return null;
  const { category_description, category_image, ...item } = rows[0];
  return {
    ...item,
    itemCategorie: category_description == null
      ? null
      : { id: item.categoria_id, description: category_description, image: category_image },
  };
}

async function findKit(connection, id, lock = false) {
  const [rows] = await connection.query(
    `SELECT * FROM kits WHERE id = ? ${lock ? 'FOR UPDATE' : ''}`,
    [id],
  );
  return rows[0] || null;
}

async function getItemUnity(connection, id, lock = false) {
  const [rows] = await connection.query(
    `SELECT iu.*,
            (SELECT r.id
               FROM item_unity_reserve iur
               INNER JOIN item_reserve ir ON ir.id = iur.item_reserve_id
               INNER JOIN reserves r ON r.id = ir.reserve_id
              WHERE iur.item_unity_id = iu.id AND r.reserve_state_id IN (4, 7)
              LIMIT 1) AS active_reservation_id
       FROM item_unity iu WHERE iu.id = ? ${lock ? 'FOR UPDATE' : ''}`,
    [id],
  );
  if (!rows[0]) return null;
  const unit = rows[0];
  const [items] = await connection.query(
    `SELECT i.*, c.description AS category_description, c.image AS category_image
       FROM item i LEFT JOIN item_categories c ON c.id = i.categoria_id
      WHERE i.id = ?`,
    [unit.item_id],
  );
  const [states] = await connection.query(
    'SELECT id, description FROM item_unity_states WHERE id = ?',
    [unit.item_unity_state_id],
  );
  let kitUnity = null;
  if (unit.kit_unity_id) {
    const [kits] = await connection.query(
      `SELECT ku.*, k.name AS kit_name
         FROM kit_unity ku LEFT JOIN kits k ON k.id = ku.kit_id WHERE ku.id = ?`,
      [unit.kit_unity_id],
    );
    if (kits[0]) {
      const { kit_name, ...linkedKitUnity } = kits[0];
      kitUnity = { ...linkedKitUnity, kit: kit_name ? { name: kit_name } : null };
    }
  }
  const item = items[0] || null;
  if (item) {
    const { category_description, category_image, ...fields } = item;
    item.itemCategorie = category_description == null
      ? null
      : { id: item.categoria_id, description: category_description, image: category_image };
    Object.assign(item, fields);
  }
  return {
    ...unit,
    item,
    itemUnityState: states[0] || null,
    kitUnity,
  };
}

async function itemUnitList(request, response) {
  try {
    const stateId = request.query.state_id ?? 1;
    const search = String(request.query.search ?? '');
    const sort = request.query.sort === 'lia'
      ? 'iu.lia_code'
      : 'i.nome, iu.lia_code';
    const stateFilter = stateId === 'available'
      ? 'iu.item_unity_state_id IN (1, 2, 4) AND iu.kit_unity_id IS NULL'
      : 'iu.item_unity_state_id = ?';
    const parameters = stateId === 'available'
      ? [search, `%${search}%`, `%${search}%`, `%${search}%`]
      : [Number(stateId), search, `%${search}%`, `%${search}%`, `%${search}%`];
    const [rows] = await pool.query(
      `SELECT iu.id FROM item_unity iu
         INNER JOIN item i ON i.id = iu.item_id
        WHERE ${stateFilter}
          AND (? = '' OR iu.lia_code LIKE ? OR i.nome LIKE ? OR i.model LIKE ?)
        ORDER BY ${sort}`,
      parameters,
    );
    const data = [];
    for (const row of rows) {
      const unit = await getItemUnity(pool, row.id);
      if (unit?.item) data.push(unit);
    }
    return response.json({ status: 'success', data });
  } catch (error) {
    return queryError(error, response, 'Erro ao carregar as unidades de itens.');
  }
}

async function itemUnitDetail(request, response) {
  try {
    const unidade = await getItemUnity(pool, request.params.id);
    if (!unidade) return respondError(response, 404, 'Unidade não encontrada.');
    const [rows] = await pool.query(
      `SELECT iu.id, iu.item_id, iu.kit_unity_id, iu.item_unity_state_id, iu.lia_code, iu.ipvc_ref,
              iu.serial_number, iu.data_aquisicao, iu.observacoes,
              (SELECT r.id FROM item_unity_reserve iur
                INNER JOIN item_reserve ir ON ir.id = iur.item_reserve_id
                INNER JOIN reserves r ON r.id = ir.reserve_id
               WHERE iur.item_unity_id = iu.id AND r.reserve_state_id IN (4, 7) LIMIT 1) AS active_reservation_id
         FROM item_unity iu WHERE iu.item_id = ? ORDER BY iu.id`,
      [unidade.item_id],
    );
    return response.json({ status: 'success', data: { unidade, item: unidade.item, unidadesDoItem: rows } });
  } catch (error) {
    return queryError(error, response, 'Erro ao carregar a unidade.');
  }
}

async function updateItemUnit(request, response) {
  const {
    lia_code: code, item_unity_state_id: stateId, data_aquisicao: acquired,
    ipvc_ref: reference, serial_number: serial, observacoes: observations,
  } = request.body;
  if (!validAcquisitionDate(acquired)) {
    return respondError(response, 422, 'A data de aquisição é inválida.', {
      data_aquisicao: ['A data deve ter o formato AAAA-MM-DD e não pode ser futura.'],
    });
  }
  if (!validCode(code) || ![1, 2, 3, 4].includes(Number(stateId))) {
    return respondError(response, 422, 'Dados da unidade inválidos.', {
      lia_code: !code ? ['O código LIA é obrigatório.'] : [],
      item_unity_state_id: ![1, 2, 3, 4].includes(Number(stateId)) ? ['Estado inválido.'] : [],
    });
  }
  try {
    const [rows] = await pool.query('SELECT id FROM item_unity WHERE id = ?', [request.params.id]);
    if (!rows[0]) return respondError(response, 404, 'Unidade não encontrada.');
    const [duplicates] = await pool.query(
      `SELECT id FROM item_unity
        WHERE id <> ? AND (lia_code = ? OR (? <> '' AND ipvc_ref = ?) OR (? <> '' AND serial_number = ?))
        LIMIT 1`,
      [request.params.id, code.trim(), reference || '', reference || '', serial || '', serial || ''],
    );
    if (duplicates[0]) return respondError(response, 409, 'Código LIA, referência IPVC ou número de série já utilizado.');

    const connection = await pool.getConnection();
    try {
      await connection.beginTransaction();
      const unit = await getItemUnity(connection, request.params.id, true);
      if (!unit) {
        await connection.rollback();
        return respondError(response, 404, 'Unidade não encontrada.');
      }
      await connection.query(
        `UPDATE item_unity
            SET lia_code = ?, item_unity_state_id = ?, data_aquisicao = ?, ipvc_ref = ?,
                serial_number = ?, observacoes = ?, updated_at = NOW()
          WHERE id = ?`,
        [code.trim(), Number(stateId), acquired || null, reference || null, serial || null,
          observations || null, request.params.id],
      );
      if (unit.kit_unity_id) {
        const [badUnits] = await connection.query(
          'SELECT id FROM item_unity WHERE kit_unity_id = ? AND item_unity_state_id <> 1 LIMIT 1',
          [unit.kit_unity_id],
        );
        // Um kit em manutenção (4) só muda de estado na página do kit
        await connection.query(
          'UPDATE kit_unity SET kit_unity_state_id = ?, updated_at = NOW() WHERE id = ? AND kit_unity_state_id <> 4',
          [Number(stateId) !== 1 || badUnits.length ? 2 : 1, unit.kit_unity_id],
        );
      }
      await connection.commit();
      return response.json({ status: 'success' });
    } catch (error) {
      await connection.rollback();
      throw error;
    } finally {
      connection.release();
    }
  } catch (error) {
    return queryError(error, response, 'Erro ao atualizar a unidade.');
  }
}

async function annulItemUnit(request, response) {
  const connection = await pool.getConnection();
  try {
    await connection.beginTransaction();
    const [rows] = await connection.query(
      'SELECT id, item_id, kit_unity_id, item_unity_state_id FROM item_unity WHERE id = ? FOR UPDATE',
      [request.params.id],
    );
    const unit = rows[0];
    if (!unit) {
      await connection.rollback();
      return respondError(response, 404, 'Unidade não encontrada.');
    }
    if (Number(unit.item_unity_state_id) === 3) {
      await connection.rollback();
      return respondError(response, 409, 'Esta unidade já se encontra anulada.');
    }
    await connection.query(
      'UPDATE item_unity SET item_unity_state_id = 3, updated_at = NOW() WHERE id = ?',
      [unit.id],
    );
    if (unit.kit_unity_id) {
      await connection.query(
        'UPDATE kit_unity SET kit_unity_state_id = 2, updated_at = NOW() WHERE id = ?',
        [unit.kit_unity_id],
      );
    }
    await connection.query(
      'UPDATE item SET quantity = GREATEST(quantity - 1, 0), updated_at = NOW() WHERE id = ?',
      [unit.item_id],
    );
    await connection.commit();
    return response.json({ status: 'success' });
  } catch (error) {
    await connection.rollback();
    return queryError(error, response, 'Erro ao anular a unidade.');
  } finally {
    connection.release();
  }
}

async function createItem(request, response) {
  const { item = {}, units } = request.body;
  const unitError = validateUnits(units, item.quantity);
  if (unitError) return respondError(response, unitError.status, unitError.message, unitError.errors);
  if (typeof item.nome !== 'string' || !item.nome.trim() || item.nome.length > 190 ||
      typeof item.model !== 'string' || !item.model.trim() || item.model.length > 190 ||
      !Number.isInteger(Number(item.categoria_id)) || Number(item.categoria_id) < 1 ||
      !Number.isInteger(Number(item.quantity)) || Number(item.quantity) < 1 ||
      !validPrice(item.preco) || !validPrice(item.price_day) ||
      units.some((unit) => !validCode(unit.lia_code) ||
        (unit.ipvc_ref && String(unit.ipvc_ref).length > 190) ||
        (unit.serial_number && String(unit.serial_number).length > 190))) {
    return respondError(response, 422, 'Preencha os campos obrigatórios do item.');
  }
  const connection = await pool.getConnection();
  try {
    await connection.beginTransaction();
    const [categories] = await connection.query(
      'SELECT id FROM item_categories WHERE id = ? FOR UPDATE',
      [item.categoria_id],
    );
    if (!categories[0]) {
      await connection.rollback();
      return respondError(response, 422, 'A categoria selecionada é inválida.', {
        categoria_id: ['A categoria selecionada é inválida.'],
      });
    }
    const codes = units.map((unit) => unit.lia_code.trim());
    if (hasDuplicates(codes) || hasDuplicateUnitIdentifiers(units)) {
      await connection.rollback();
      return respondError(response, 422, 'Os códigos LIA, as referências IPVC e os números de série têm de ser diferentes.');
    }
    if ((await findItemUnitConflicts(connection, units)).length) {
      await connection.rollback();
      return respondError(response, 409, 'Os códigos LIA, as referências IPVC e os números de série têm de ser diferentes e não podem já estar utilizados.');
    }
    const [result] = await connection.query(
      `INSERT INTO item (${ITEM_FIELDS.join(', ')}, created_at, updated_at)
       VALUES (${ITEM_FIELDS.map(() => '?').join(', ')}, NOW(), NOW())`,
      ITEM_FIELDS.map((field) => item[field] ?? null),
    );
    for (const unit of units) {
      await connection.query(
        `INSERT INTO item_unity
           (lia_code, item_id, kit_unity_id, item_unity_state_id, data_aquisicao, ipvc_ref, serial_number, created_at, updated_at)
         VALUES (?, ?, NULL, 1, ?, ?, ?, NOW(), NOW())`,
        [unit.lia_code.trim(), result.insertId, unit.data_aquisicao || null,
          unit.ipvc_ref || null, unit.serial_number || null],
      );
    }
    await connection.commit();
    return response.status(201).json({ status: 'success', data: { id: result.insertId } });
  } catch (error) {
    await connection.rollback();
    if (error.code === 'ER_DUP_ENTRY') {
      return respondError(response, 409, 'Os códigos LIA, as referências IPVC e os números de série têm de ser diferentes e não podem já estar utilizados.');
    }
    return queryError(error, response, 'Erro ao criar item e unidades.');
  } finally {
    connection.release();
  }
}

async function itemDetail(request, response) {
  try {
    const item = await findItem(pool, request.params.id);
    if (!item) return respondError(response, 404, 'Item não encontrado.');
    const [units] = await pool.query(
      'SELECT id, item_id, kit_unity_id, item_unity_state_id, lia_code, ipvc_ref, serial_number, data_aquisicao, observacoes FROM item_unity WHERE item_id = ? ORDER BY id',
      [request.params.id],
    );
    return response.json({ status: 'success', data: { item, units } });
  } catch (error) {
    return queryError(error, response, 'Erro ao carregar o item.');
  }
}

async function updateItem(request, response) {
  const { item = {}, current_units: currentUnits = [], new_units: newUnits = [] } = request.body;
  const quantity = Number(item.quantity);
  if (!Number.isInteger(quantity) || quantity < 1 || !Array.isArray(currentUnits) || !Array.isArray(newUnits)) {
    return respondError(response, 422, 'Dados de unidades inválidos.');
  }
  if (typeof item.nome !== 'string' || !item.nome.trim() ||
      typeof item.model !== 'string' || !item.model.trim() ||
      !Number.isInteger(Number(item.categoria_id)) || Number(item.categoria_id) < 1 ||
      !validPrice(item.preco) || !validPrice(item.price_day)) {
    return respondError(response, 422, 'Dados do item inválidos.');
  }
  if ([...currentUnits, ...newUnits].some((unit) =>
    unit && !validAcquisitionDate(unit.data_aquisicao))) {
    return respondError(response, 422, 'A data de aquisição é inválida.', {
      data_aquisicao: ['A data deve ter o formato AAAA-MM-DD e não pode ser futura.'],
    });
  }
  if (hasDuplicateUnitIdentifiers([...currentUnits, ...newUnits])) {
    return respondError(response, 422, 'Os códigos LIA não podem repetir-se.');
  }
  const connection = await pool.getConnection();
  try {
    await connection.beginTransaction();
    const existing = await findItem(connection, request.params.id, true);
    if (!existing) {
      await connection.rollback();
      return respondError(response, 404, 'Item não encontrado.');
    }
    const [physicalUnits] = await connection.query(
      'SELECT id FROM item_unity WHERE item_id = ? AND item_unity_state_id IN (1, 2, 4) ORDER BY id FOR UPDATE',
      [request.params.id],
    );
    const validIds = new Set(physicalUnits.map((unit) => Number(unit.id)));
    if (currentUnits.length !== validIds.size ||
        currentUnits.some((unit) => !validIds.has(Number(unit.id)))) {
      await connection.rollback();
      return respondError(response, 409, 'A lista de unidades foi alterada. Atualize a página e tente novamente.');
    }
    if (quantity < validIds.size || quantity !== validIds.size + newUnits.length) {
      await connection.rollback();
      return respondError(response, 422, 'A quantidade deve corresponder às unidades existentes e às novas.');
    }
    const [categories] = await connection.query(
      'SELECT id FROM item_categories WHERE id = ? FOR UPDATE',
      [item.categoria_id],
    );
    if (!categories[0]) {
      await connection.rollback();
      return respondError(response, 422, 'A categoria selecionada é inválida.', {
        categoria_id: ['A categoria selecionada é inválida.'],
      });
    }
    const newCodes = newUnits.map((unit) => unit.lia_code);
    if (newCodes.some((code) => !validCode(code)) ||
        newUnits.some((unit) => (unit.ipvc_ref && String(unit.ipvc_ref).length > 190) ||
          (unit.serial_number && String(unit.serial_number).length > 190))) {
      await connection.rollback();
      return respondError(response, 422, 'O código LIA é obrigatório.', { novos_lias: ['O código LIA é obrigatório.'] });
    }
    const allUnits = [...currentUnits, ...newUnits];
    const duplicateRows = await findItemUnitConflicts(
      connection,
      allUnits,
      currentUnits.map((unit) => Number(unit.id)),
    );
    if (duplicateRows.length || hasDuplicateUnitIdentifiers(allUnits)) {
      await connection.rollback();
      return respondError(response, 409, 'Código LIA, referência IPVC ou número de série já utilizado.');
    }
    for (const field of ITEM_FIELDS) {
      if (field !== 'quantity' || quantity >= validIds.size) {
        await connection.query(`UPDATE item SET ${field} = ?, updated_at = NOW() WHERE id = ?`, [
          item[field] ?? null, request.params.id,
        ]);
      }
    }
    for (const unit of currentUnits) {
      await connection.query(
        `UPDATE item_unity
            SET lia_code = ?, ipvc_ref = ?, serial_number = ?, data_aquisicao = ?, updated_at = NOW()
          WHERE id = ? AND item_id = ?`,
        [unit.lia_code, unit.ipvc_ref || null, unit.serial_number || null,
          unit.data_aquisicao || null, unit.id, request.params.id],
      );
    }
    for (const unit of newUnits) {
      await connection.query(
        `INSERT INTO item_unity
           (lia_code, item_id, kit_unity_id, item_unity_state_id, data_aquisicao, ipvc_ref, serial_number, created_at, updated_at)
         VALUES (?, ?, NULL, 1, ?, ?, ?, NOW(), NOW())`,
        [unit.lia_code.trim(), request.params.id, unit.data_aquisicao || null,
          unit.ipvc_ref || null, unit.serial_number || null],
      );
    }
    await connection.commit();
    return response.json({ status: 'success' });
  } catch (error) {
    await connection.rollback();
    if (error.code === 'ER_DUP_ENTRY') return respondError(response, 409, 'Código LIA, referência IPVC ou número de série já utilizado.');
    return queryError(error, response, 'Erro ao atualizar item e unidades.');
  } finally {
    connection.release();
  }
}

async function kitUnitList(request, response) {
  const stateId = Number(request.query.state_id ?? 1);
  const search = String(request.query.search ?? '');
  const order = request.query.sort === 'lia' ? 'ku.lia_code' : 'k.name, ku.lia_code';
  try {
    const [rows] = await pool.query(
      `SELECT ku.id FROM kit_unity ku INNER JOIN kits k ON k.id = ku.kit_id
        WHERE ku.kit_unity_state_id = ?
          AND (? = '' OR ku.lia_code LIKE ? OR k.name LIKE ?)
        ORDER BY ${order}`,
      [stateId, search, `%${search}%`, `%${search}%`],
    );
    const data = [];
    for (const row of rows) {
      const [units] = await pool.query(
        `SELECT ku.*, k.name, k.description, k.price, k.price_day, k.quantity, k.image
           FROM kit_unity ku INNER JOIN kits k ON k.id = ku.kit_id WHERE ku.id = ?`,
        [row.id],
      );
      if (units[0]) data.push({ ...units[0], kit: {
        id: units[0].kit_id, name: units[0].name, description: units[0].description,
        price: units[0].price, price_day: units[0].price_day,
        quantity: units[0].quantity, image: units[0].image,
      } });
    }
    return response.json({ status: 'success', data });
  } catch (error) {
    return queryError(error, response, 'Erro ao carregar as unidades de kits.');
  }
}

async function kitUnitDetail(request, response) {
  try {
    const [rows] = await pool.query(
      `SELECT ku.*, k.name, k.description, k.price, k.price_day, k.quantity, k.image
         FROM kit_unity ku INNER JOIN kits k ON k.id = ku.kit_id WHERE ku.id = ?`,
      [request.params.id],
    );
    if (!rows[0]) return respondError(response, 404, 'Unidade de kit não encontrada.');
    const unit = rows[0];
    const [state] = await pool.query('SELECT id, description FROM kit_unity_states WHERE id = ?', [unit.kit_unity_state_id]);
    const [linkedUnits] = await pool.query(
      `SELECT iu.id, iu.item_id, iu.kit_unity_id, iu.item_unity_state_id, iu.lia_code,
              iu.data_aquisicao, iu.ipvc_ref, iu.serial_number, iu.observacoes,
              i.nome, i.model, i.price_day AS item_price_day,
              ius.description AS state_description
         FROM item_unity iu INNER JOIN item i ON i.id = iu.item_id
         LEFT JOIN item_unity_states ius ON ius.id = iu.item_unity_state_id
        WHERE iu.kit_unity_id = ? ORDER BY iu.id`,
      [unit.id],
    );
    const itemUnities = linkedUnits.map((row) => ({
      ...row,
      item: { id: row.item_id, nome: row.nome, model: row.model, price_day: row.item_price_day },
      itemUnityState: row.state_description ? { id: row.item_unity_state_id, description: row.state_description } : null,
    }));
    const [kitUnits] = await pool.query(
      `SELECT ku.*, kus.description AS state_description,
              (SELECT r.id FROM kit_unity_reserve kur
                INNER JOIN kit_reserve kr ON kr.id = kur.kit_reserve_id
                INNER JOIN reserves r ON r.id = kr.reserve_id
               WHERE kur.kit_unity_id = ku.id AND r.reserve_state_id IN (4, 7) LIMIT 1) AS active_reservation_id
         FROM kit_unity ku
         LEFT JOIN kit_unity_states kus ON kus.id = ku.kit_unity_state_id
        WHERE ku.kit_id = ? ORDER BY ku.id`,
      [unit.kit_id],
    );
    const [freeItems] = await pool.query(
      `SELECT iu.id, iu.item_id, iu.kit_unity_id, iu.item_unity_state_id, iu.lia_code,
              iu.data_aquisicao, iu.ipvc_ref, iu.serial_number, iu.observacoes,
              i.nome, i.model, i.price_day AS item_price_day
         FROM item_unity iu INNER JOIN item i ON i.id = iu.item_id
        WHERE iu.item_unity_state_id IN (1, 2, 4) AND iu.kit_unity_id IS NULL ORDER BY i.nome, iu.lia_code`,
    );
    const kit = {
      id: unit.kit_id, name: unit.name, description: unit.description, price: unit.price,
      price_day: unit.price_day, quantity: unit.quantity, image: unit.image,
    };
    const unidade = {
      ...unit,
      kit,
      kitUnityState: state[0] || null,
      itemUnities,
    };
    return response.json({
      status: 'success',
      data: {
        unidade, kit, itemUnities, unidadesDoKit: kitUnits,
        itensLivres: freeItems.map((row) => ({
          ...row,
          item: { id: row.item_id, nome: row.nome, model: row.model, price_day: row.item_price_day },
        })),
      },
    });
  } catch (error) {
    return queryError(error, response, 'Erro ao carregar a unidade de kit.');
  }
}

async function updateKitUnit(request, response) {
  const { lia_code: code, ipvc_ref: reference, kit_unity_state_id: requestedState, observacoes: observations } = request.body;
  const itemIds = request.body.items_kept;
  if (!validCode(code) || ![1, 2, 3, 4].includes(Number(requestedState)) ||
      !Array.isArray(itemIds) || itemIds.length === 0 || hasDuplicates(itemIds.map(String))) {
    return respondError(response, 422, 'Código LIA, estado e pelo menos um item são obrigatórios.');
  }
  const connection = await pool.getConnection();
  try {
    await connection.beginTransaction();
    const [units] = await connection.query(
      'SELECT id, kit_id FROM kit_unity WHERE id = ? FOR UPDATE',
      [request.params.id],
    );
    if (!units[0]) {
      await connection.rollback();
      return respondError(response, 404, 'Unidade de kit não encontrada.');
    }
    const [duplicates] = await connection.query(
      'SELECT id FROM kit_unity WHERE id <> ? AND (lia_code = ? OR (? <> "" AND ipvc_ref = ?)) LIMIT 1',
      [request.params.id, code.trim(), reference || '', reference || ''],
    );
    if (duplicates[0]) {
      await connection.rollback();
      return respondError(response, 409, 'Código LIA ou referência IPVC já utilizado.');
    }
    const [components] = await connection.query(
      `SELECT id, item_unity_state_id, kit_unity_id FROM item_unity
        WHERE id IN (${itemIds.map(() => '?').join(',')}) FOR UPDATE`,
      itemIds,
    );
    if (components.length !== itemIds.length ||
        components.some((item) => item.kit_unity_id != null && Number(item.kit_unity_id) !== Number(request.params.id))) {
      await connection.rollback();
      return respondError(response, 409, 'Um ou mais itens já pertencem a outra unidade de kit.');
    }
    await connection.query(
      'UPDATE item_unity SET kit_unity_id = NULL, updated_at = NOW() WHERE kit_unity_id = ?',
      [request.params.id],
    );
    await connection.query(
      `UPDATE item_unity SET kit_unity_id = ?, updated_at = NOW()
        WHERE id IN (${itemIds.map(() => '?').join(',')})`,
      [request.params.id, ...itemIds],
    );
    // Com itens indisponíveis a mala fica oculta (2), exceto se foi pedida manutenção (4)
    const state = Number(requestedState) !== 4 && components.some((item) => Number(item.item_unity_state_id) !== 1)
      ? 2 : Number(requestedState);
    await connection.query(
      `UPDATE kit_unity SET lia_code = ?, ipvc_ref = ?, observacoes = ?,
              kit_unity_state_id = ?, updated_at = NOW()
        WHERE id = ?`,
      [code.trim(), reference || null, observations || null, state, request.params.id],
    );
    await connection.commit();
    return response.json({ status: 'success', data: { forced_hidden: state === 2 && Number(requestedState) === 1 } });
  } catch (error) {
    await connection.rollback();
    if (error.code === 'ER_DUP_ENTRY') return respondError(response, 409, 'Código LIA ou referência IPVC já utilizado.');
    return queryError(error, response, 'Erro ao atualizar a unidade de kit.');
  } finally {
    connection.release();
  }
}

async function annulKitUnit(request, response) {
  const connection = await pool.getConnection();
  try {
    await connection.beginTransaction();
    const [rows] = await connection.query(
      'SELECT id, kit_id, kit_unity_state_id FROM kit_unity WHERE id = ? FOR UPDATE',
      [request.params.id],
    );
    if (!rows[0]) {
      await connection.rollback();
      return respondError(response, 404, 'Unidade de kit não encontrada.');
    }
    if (Number(rows[0].kit_unity_state_id) === 3) {
      await connection.rollback();
      return respondError(response, 409, 'Esta unidade já se encontra anulada.');
    }
    await connection.query('UPDATE kit_unity SET kit_unity_state_id = 3, updated_at = NOW() WHERE id = ?', [request.params.id]);
    await connection.query('UPDATE kits SET quantity = GREATEST(quantity - 1, 0), updated_at = NOW() WHERE id = ?', [rows[0].kit_id]);
    await connection.query('UPDATE item_unity SET kit_unity_id = NULL, updated_at = NOW() WHERE kit_unity_id = ?', [request.params.id]);
    await connection.commit();
    return response.json({ status: 'success' });
  } catch (error) {
    await connection.rollback();
    return queryError(error, response, 'Erro ao anular a unidade de kit.');
  } finally {
    connection.release();
  }
}

async function createKit(request, response) {
  const { kit = {}, units } = request.body;
  const unitError = validateUnits(units, kit.quantity);
  if (unitError) return respondError(response, unitError.status, unitError.message, unitError.errors);
  if (typeof kit.name !== 'string' || !kit.name.trim() || kit.name.length > 190 ||
      typeof kit.description !== 'string' || !kit.description.trim() || kit.description.length > 1100 ||
      !Number.isInteger(Number(kit.quantity)) || Number(kit.quantity) < 1 ||
      !validPrice(kit.price) || !validPrice(kit.price_day) ||
      units.some((unit) => !validCode(unit.lia_code) ||
        (unit.ipvc_ref && String(unit.ipvc_ref).length > 190))) {
    return respondError(response, 422, 'Os dados obrigatórios do kit são inválidos.');
  }
  if (units.some((unit) => !Array.isArray(unit.items) || unit.items.length === 0)) {
    return respondError(response, 422, 'Cada unidade de kit deve conter pelo menos um item.');
  }
  const connection = await pool.getConnection();
  let hasHiddenUnits = false;
  try {
    await connection.beginTransaction();
    const codes = units.map((unit) => unit.lia_code.trim());
    if (hasDuplicates(codes)) {
      await connection.rollback();
      return respondError(response, 422, 'Os códigos LIA não podem repetir-se.');
    }
    const references = units.map((unit) => unit.ipvc_ref).filter((value) => value != null && value !== '');
    if (hasDuplicates(references)) {
      await connection.rollback();
      return respondError(response, 422, 'As referências IPVC não podem repetir-se.');
    }
    const referenceClause = references.length
      ? ` OR ipvc_ref IN (${references.map(() => '?').join(',')})`
      : '';
    const [existingCodes] = await connection.query(
      `SELECT id FROM kit_unity
        WHERE lia_code IN (${codes.map(() => '?').join(',')})${referenceClause}`,
      [...codes, ...references],
    );
    if (existingCodes.length) {
      await connection.rollback();
      return respondError(response, 409, 'Código LIA já utilizado.');
    }
    const [result] = await connection.query(
      `INSERT INTO kits (${KIT_FIELDS.join(', ')}, created_at, updated_at)
       VALUES (${KIT_FIELDS.map(() => '?').join(', ')}, NOW(), NOW())`,
      KIT_FIELDS.map((field) => kit[field] ?? null),
    );
    for (const unit of units) {
      const ids = unit.items.map(Number);
      if (ids.some((id) => !Number.isInteger(id) || id < 1) || hasDuplicates(ids.map(String))) {
        await connection.rollback();
        return respondError(response, 422, 'Os itens associados a cada kit devem ser válidos e únicos.');
      }
      const [items] = await connection.query(
        `SELECT id, item_unity_state_id, kit_unity_id FROM item_unity
          WHERE id IN (${ids.map(() => '?').join(',')}) FOR UPDATE`,
        ids,
      );
      if (items.length !== ids.length || items.some((item) => item.kit_unity_id != null)) {
        await connection.rollback();
        return respondError(response, 409, 'Um ou mais itens já pertencem a outra unidade de kit.');
      }
      const state = items.some((item) => Number(item.item_unity_state_id) !== 1) ? 2 : 1;
      hasHiddenUnits = hasHiddenUnits || state !== 1;
      const [kitUnity] = await connection.query(
        `INSERT INTO kit_unity
           (lia_code, kit_id, kit_unity_state_id, ipvc_ref, created_at, updated_at)
         VALUES (?, ?, ?, ?, NOW(), NOW())`,
        [unit.lia_code.trim(), result.insertId, state, unit.ipvc_ref || null],
      );
      await connection.query(
        `UPDATE item_unity SET kit_unity_id = ?, updated_at = NOW()
          WHERE id IN (${ids.map(() => '?').join(',')})`,
        [kitUnity.insertId, ...ids],
      );
    }
    await connection.commit();
    return response.status(201).json({
      status: 'success',
      data: { id: result.insertId, has_hidden_units: hasHiddenUnits },
    });
  } catch (error) {
    await connection.rollback();
    if (error.code === 'ER_DUP_ENTRY') return respondError(response, 409, 'Código LIA ou referência IPVC já utilizado.');
    return queryError(error, response, 'Erro ao criar kit e unidades.');
  } finally {
    connection.release();
  }
}

async function kitDetail(request, response) {
  try {
    const kit = await findKit(pool, request.params.id);
    if (!kit) return respondError(response, 404, 'Kit não encontrado.');
    return response.json({ status: 'success', data: { kit } });
  } catch (error) {
    return queryError(error, response, 'Erro ao carregar o kit.');
  }
}

async function updateKit(request, response) {
  const kit = request.body.kit || {};
  if (typeof kit.name !== 'string' || !kit.name.trim() || kit.name.length > 190 ||
      typeof kit.description !== 'string' || !kit.description.trim() || kit.description.length > 1100 ||
      !validPrice(kit.price) || !validPrice(kit.price_day)) {
    return respondError(response, 422, 'Os dados do kit são inválidos.');
  }
  try {
    const [result] = await pool.query(
      `UPDATE kits SET ${KIT_FIELDS.filter((field) => field !== 'quantity').map((field) => `${field} = ?`).join(', ')},
              updated_at = NOW() WHERE id = ?`,
      [...KIT_FIELDS.filter((field) => field !== 'quantity').map((field) => kit[field] ?? null), request.params.id],
    );
    const [rows] = await pool.query('SELECT id FROM kits WHERE id = ?', [request.params.id]);
    if (!rows[0]) return respondError(response, 404, 'Kit não encontrado.');
    return response.json({ status: 'success', data: { id: result.insertId || request.params.id } });
  } catch (error) {
    return queryError(error, response, 'Erro ao atualizar o kit.');
  }
}

module.exports = {
  itemUnitList, itemUnitDetail, updateItemUnit, annulItemUnit, createItem, itemDetail, updateItem,
  kitUnitList, kitUnitDetail, updateKitUnit, annulKitUnit, createKit, kitDetail, updateKit,
};
