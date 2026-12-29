const pool = require('../config/database.config');

function respondError(response, status, message, errors = {}) {
  return response.status(status).json({ status: 'error', message, errors });
}

function dateText(value) {
  return value instanceof Date
    ? `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, '0')}-${String(value.getDate()).padStart(2, '0')}`
    : String(value).slice(0, 10);
}

function validDate(value) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const parsed = new Date(`${value}T00:00:00Z`);
  return !Number.isNaN(parsed.getTime()) && parsed.toISOString().slice(0, 10) === value;
}

function addDays(value, days) {
  const date = new Date(`${value}T00:00:00Z`);
  date.setUTCDate(date.getUTCDate() + days);
  return date.toISOString().slice(0, 10);
}

function dateForWeekday(weekday, now = new Date()) {
  const date = new Date(now.getFullYear(), now.getMonth(), now.getDate());
  let days = (weekday - date.getDay() + 7) % 7;
  if (days === 0) days = 7;
  date.setDate(date.getDate() + days);
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

async function listarCategorias(_request, response) {
  try {
    const [rows] = await pool.query('SELECT id, description, image FROM item_categories ORDER BY id ASC');
    return response.json({ status: 'success', data: rows });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao carregar categorias.');
  }
}

async function obterCategoria(request, response) {
  try {
    const [rows] = await pool.query(
      'SELECT id, description, image FROM item_categories WHERE id = ? LIMIT 1',
      [request.params.id],
    );
    if (!rows[0]) return respondError(response, 404, 'Categoria não encontrada.');
    return response.json({ status: 'success', data: rows[0] });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao carregar categoria.');
  }
}

function validCategoryImagePath(value) {
  return typeof value === 'string' &&
    /^images\/categories\/[A-Za-z0-9_-]+\.(jpe?g|png|webp)$/i.test(value.trim());
}

async function criarCategoria(request, response) {
  const { description, image } = request.body ?? {};
  const validDescription = typeof description === 'string' && description.trim() !== '';
  const validImage = validCategoryImagePath(image);
  if (!validDescription || !validImage) {
    return respondError(response, 422, 'Dados da categoria inválidos.', {
      description: !validDescription ? ['A categoria deve ter um nome'] : [],
      image: !validImage ? ['A imagem da categoria deve estar em images/categories nos formatos JPEG, PNG ou WebP.'] : [],
    });
  }
  try {
    const [result] = await pool.query(
      'INSERT INTO item_categories (description, image, created_at, updated_at) VALUES (?, ?, NOW(), NOW())',
      [description.trim(), image.trim()],
    );
    const [rows] = await pool.query(
      'SELECT id, description, image FROM item_categories WHERE id = ?',
      [result.insertId],
    );
    return response.status(201).json({ status: 'success', data: rows[0] });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao criar categoria.');
  }
}

async function atualizarCategoria(request, response) {
  const { description, image } = request.body ?? {};
  const validDescription = typeof description === 'string' && description.trim() !== '';
  const validImage = validCategoryImagePath(image);
  if (!validDescription || !validImage) {
    return respondError(response, 422, 'Dados da categoria inválidos.', {
      description: !validDescription ? ['A categoria deve ter um nome'] : [],
      image: !validImage ? ['A imagem da categoria deve estar em images/categories nos formatos JPEG, PNG ou WebP.'] : [],
    });
  }
  try {
    const [existing] = await pool.query('SELECT id FROM item_categories WHERE id = ? LIMIT 1', [request.params.id]);
    if (!existing[0]) return respondError(response, 404, 'Categoria não encontrada.');
    await pool.query(
      'UPDATE item_categories SET description = ?, image = ?, updated_at = NOW() WHERE id = ?',
      [description.trim(), image.trim(), request.params.id],
    );
    const [rows] = await pool.query(
      'SELECT id, description, image FROM item_categories WHERE id = ?',
      [request.params.id],
    );
    return response.json({ status: 'success', data: rows[0] });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao atualizar categoria.');
  }
}

async function eliminarCategoria(request, response) {
  try {
    const [items] = await pool.query('SELECT id FROM item WHERE categoria_id = ? LIMIT 1', [request.params.id]);
    if (items.length) return respondError(response, 409, 'Existem itens com esta categoria!');
    const [result] = await pool.query('DELETE FROM item_categories WHERE id = ?', [request.params.id]);
    if (!result.affectedRows) return respondError(response, 404, 'Categoria não encontrada.');
    return response.json({ status: 'success' });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao eliminar categoria.');
  }
}

async function listarCentrosCusto(_request, response) {
  try {
    const [centros] = await pool.query(
      'SELECT id, name, total_cost, total_debt, active FROM cost_centers ORDER BY id ASC',
    );
    const [costCenterUsers] = await pool.query('SELECT id, cost_center_id, user_id FROM cost_center_user');
    const [users] = await pool.query(
      'SELECT id, name, email, n_aluno, curso, tipo_user, user_type_id, user_status_id, phone, image FROM users',
    );
    return response.json({
      status: 'success',
      data: { centros, cost_center_user: costCenterUsers, users },
    });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao carregar centros de custo.');
  }
}

async function listarUtilizadoresCentro(_request, response) {
  try {
    const [users] = await pool.query(
      'SELECT id, name, email, n_aluno, curso, tipo_user, user_type_id, user_status_id, phone, image FROM users',
    );
    return response.json({ status: 'success', data: users });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao carregar utilizadores.');
  }
}

async function criarCentroCusto(request, response) {
  const { name, user_id: userId } = request.body;
  if (typeof name !== 'string' || !name.trim() || name.trim().length > 255) {
    return respondError(response, 422, 'O nome do centro deve ter entre 1 e 255 caracteres.', {
      name: ['O nome do centro deve ter entre 1 e 255 caracteres.'],
    });
  }
  if (userId == null || !/^\d+$/.test(String(userId))) {
    return respondError(response, 422, 'Selecione um responsável válido.', { user_id: ['Selecione um responsável válido.'] });
  }

  let connection;
  try {
    connection = await pool.getConnection();
    await connection.beginTransaction();
    const [users] = await connection.query('SELECT id FROM users WHERE id = ? LIMIT 1', [userId]);
    if (!users[0]) {
      await connection.rollback();
      return respondError(response, 422, 'Selecione um responsável válido.', { user_id: ['Selecione um responsável válido.'] });
    }
    const [result] = await connection.query(
      'INSERT INTO cost_centers (name, total_cost, total_debt, created_at, updated_at) VALUES (?, 0, 0, NOW(), NOW())',
      [name.trim()],
    );
    await connection.query(
      'INSERT INTO cost_center_user (cost_center_id, user_id) VALUES (?, ?)',
      [result.insertId, userId],
    );
    await connection.commit();
    return response.status(201).json({ status: 'success', data: { id: result.insertId } });
  } catch (error) {
    if (connection) await connection.rollback();
    console.error(error);
    return respondError(response, 500, 'Erro ao criar centro de custo.');
  } finally {
    if (connection) connection.release();
  }
}

async function atualizarCentroCusto(request, response) {
  const id = Number(request.params.id);
  const { name, user_ids: rawUserIds } = request.body || {};
  if (!Number.isSafeInteger(id) || id < 1) {
    return respondError(response, 422, 'Centro de custo inválido.');
  }
  if (typeof name !== 'string' || !name.trim() || name.trim().length > 255) {
    return respondError(response, 422, 'O nome do centro deve ter entre 1 e 255 caracteres.', {
      name: ['O nome do centro deve ter entre 1 e 255 caracteres.'],
    });
  }
  if (id === 1 && Object.prototype.hasOwnProperty.call(request.body || {}, 'user_ids')) {
    return respondError(response, 409, 'As autorizações do centro de custo padrão não podem ser alteradas.');
  }

  const userIds = rawUserIds ?? [];
  if (!Array.isArray(userIds) || userIds.some((userId) =>
    !/^[1-9]\d*$/.test(String(userId)) || !Number.isSafeInteger(Number(userId)))) {
    return respondError(response, 422, 'Lista de utilizadores autorizados inválida.', {
      user_ids: ['Selecione utilizadores válidos.'],
    });
  }
  const normalizedUserIds = userIds.map(Number);
  if (new Set(normalizedUserIds).size !== normalizedUserIds.length) {
    return respondError(response, 422, 'A lista contém utilizadores repetidos.', {
      user_ids: ['Não repita utilizadores.'],
    });
  }

  let connection;
  try {
    connection = await pool.getConnection();
    await connection.beginTransaction();
    const [centros] = await connection.query(
      'SELECT id FROM cost_centers WHERE id = ? FOR UPDATE',
      [id],
    );
    if (!centros[0]) {
      await connection.rollback();
      return respondError(response, 404, 'Centro de custo não encontrado.');
    }

    if (normalizedUserIds.length) {
      const [users] = await connection.query(
        'SELECT id FROM users WHERE id IN (?)',
        [normalizedUserIds],
      );
      if (users.length !== normalizedUserIds.length) {
        await connection.rollback();
        return respondError(response, 422, 'Um ou mais utilizadores selecionados não existem.', {
          user_ids: ['Selecione utilizadores válidos.'],
        });
      }
    }

    await connection.query(
      'UPDATE cost_centers SET name = ?, updated_at = NOW() WHERE id = ?',
      [name.trim(), id],
    );
    if (id !== 1) {
      await connection.query('DELETE FROM cost_center_user WHERE cost_center_id = ?', [id]);
      for (const userId of normalizedUserIds) {
        await connection.query(
          'INSERT INTO cost_center_user (cost_center_id, user_id) VALUES (?, ?)',
          [id, userId],
        );
      }
    }
    await connection.commit();
    return response.json({ status: 'success' });
  } catch (error) {
    if (connection) await connection.rollback();
    console.error(error);
    return respondError(response, 500, 'Erro ao atualizar centro de custo.');
  } finally {
    if (connection) connection.release();
  }
}

async function pagarCentroCusto(request, response) {
  let connection;
  try {
    connection = await pool.getConnection();
    await connection.beginTransaction();
    const [centros] = await connection.query(
      'SELECT id FROM cost_centers WHERE id = ? LIMIT 1 FOR UPDATE',
      [request.params.id],
    );
    if (!centros[0]) {
      await connection.rollback();
      return respondError(response, 404, 'Centro de custo não encontrado.');
    }
    // Liquida a dívida do centro e marca como pagas as respetivas reservas em aberto
    await connection.query(
      `UPDATE reserves
          SET is_paid = 1, updated_at = NOW()
        WHERE cost_center_id = ?
          AND is_paid = 0
          AND cost > 0
          AND reserve_state_id NOT IN (3, 10)`,
      [request.params.id],
    );
    await connection.query(
      'UPDATE cost_centers SET total_debt = 0, updated_at = NOW() WHERE id = ?',
      [request.params.id],
    );
    await connection.commit();
    return response.json({ status: 'success' });
  } catch (error) {
    if (connection) await connection.rollback();
    console.error(error);
    return respondError(response, 500, 'Erro ao liquidar dívida do centro de custo.');
  } finally {
    if (connection) connection.release();
  }
}

async function definirEstadoCentroCusto(request, response, active) {
  const id = Number(request.params.id);
  if (!Number.isSafeInteger(id) || id < 1) return respondError(response, 422, 'Centro de custo inválido.');
  if (id === 1 && !active) return respondError(response, 409, 'Não é possível desativar este centro!');

  try {
    const [centros] = await pool.query('SELECT id FROM cost_centers WHERE id = ? LIMIT 1', [id]);
    if (!centros[0]) return respondError(response, 404, 'Centro de custo não encontrado.');
    await pool.query(
      'UPDATE cost_centers SET active = ?, updated_at = NOW() WHERE id = ?',
      [active ? 1 : 0, id],
    );
    return response.json({ status: 'success' });
  } catch (error) {
    console.error(error);
    return respondError(
      response,
      500,
      active ? 'Erro ao reativar centro de custo.' : 'Erro ao desativar centro de custo.',
    );
  }
}

async function eliminarCentroCusto(request, response) {
  return definirEstadoCentroCusto(request, response, false);
}

async function reativarCentroCusto(request, response) {
  return definirEstadoCentroCusto(request, response, true);
}

async function obterReservasCentroCusto(request, response) {
  const id = Number(request.params.id);
  if (!Number.isSafeInteger(id) || id < 1) return respondError(response, 422, 'Centro de custo inválido.');

  try {
    const [centros] = await pool.query(
      'SELECT id, name, active FROM cost_centers WHERE id = ? LIMIT 1',
      [id],
    );
    if (!centros[0]) return respondError(response, 404, 'Centro de custo não encontrado.');

    const [reservas] = await pool.query(
      `SELECT r.*, u.name AS user_name, rs.description AS reserve_state_description
         FROM reserves r
         LEFT JOIN users u ON u.id = r.user_id
         LEFT JOIN reserve_states rs ON rs.id = r.reserve_state_id
        WHERE r.cost_center_id = ?
        ORDER BY r.start_date DESC, r.id DESC`,
      [id],
    );
    const [itens] = await pool.query(
      `SELECT i.nome AS nome, COUNT(*) AS total
         FROM item_reserve ir
         INNER JOIN reserves r ON r.id = ir.reserve_id
         INNER JOIN item i ON i.id = ir.item_id
        WHERE r.cost_center_id = ?
        GROUP BY ir.item_id, i.nome`,
      [request.params.id],
    );
    const [kits] = await pool.query(
      `SELECT k.name AS nome, COUNT(*) AS total
         FROM kit_reserve kr
         INNER JOIN reserves r ON r.id = kr.reserve_id
         INNER JOIN kits k ON k.id = kr.kit_id
        WHERE r.cost_center_id = ?
        GROUP BY kr.kit_id, k.name`,
      [request.params.id],
    );
    const topEquipamentos = [...itens, ...kits.map((kit) => ({
      ...kit,
      nome: `${kit.nome ?? 'Kit Desconhecido'} (Kit)`,
    }))]
      .sort((left, right) => Number(right.total) - Number(left.total))
      .slice(0, 5);
    return response.json({
      status: 'success',
      data: {
        centro: centros[0],
        reserves: reservas.map(({ user_name: userName, reserve_state_description: stateDescription, ...reserve }) => ({
          ...reserve,
          user: { name: userName },
          reserveState: { description: stateDescription },
        })),
        topEquipamentos,
      },
    });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao carregar reservas do centro de custo.');
  }
}

// Pendente (custo por calcular), Não Autorizada e Cancelada não contam para os totais do centro.
const ESTADOS_FORA_DOS_TOTAIS = { pendentes: 1, nao_autorizadas: 3, canceladas: 10 };

function dataValida(value) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const date = new Date(`${value}T00:00:00Z`);
  return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

async function obterResumoCentroCusto(request, response) {
  const id = Number(request.params.id);
  const { start_date: startDate, end_date: endDate } = request.query || {};
  if (!Number.isSafeInteger(id) || id < 1) return respondError(response, 422, 'Centro de custo inválido.');
  if (!dataValida(startDate) || !dataValida(endDate) || startDate > endDate) {
    return respondError(response, 422, 'O intervalo de datas é inválido.', {
      start_date: ['Indique um período válido.'],
    });
  }

  try {
    const [centros] = await pool.query(
      'SELECT id, name, active FROM cost_centers WHERE id = ? LIMIT 1',
      [id],
    );
    if (!centros[0]) return respondError(response, 404, 'Centro de custo não encontrado.');

    const [reservas] = await pool.query(
      `SELECT r.id, r.description, r.start_date, r.end_date, r.cost, r.is_paid, r.reserve_state_id,
              u.name AS user_name, rs.description AS reserve_state_description
         FROM reserves r
         LEFT JOIN users u ON u.id = r.user_id
         LEFT JOIN reserve_states rs ON rs.id = r.reserve_state_id
        WHERE r.cost_center_id = ?
          AND DATE(r.start_date) BETWEEN ? AND ?
        ORDER BY r.start_date ASC, r.id ASC`,
      [id, startDate, endDate],
    );

    const estadosExcluidos = Object.values(ESTADOS_FORA_DOS_TOTAIS);
    const totais = {
      reservas: reservas.length,
      contabilizadas: 0,
      custo_total: 0,
      pago: 0,
      por_pagar: 0,
      pendentes: 0,
      nao_autorizadas: 0,
      canceladas: 0,
    };
    let custoCentimos = 0;
    let pagoCentimos = 0;
    for (const reserva of reservas) {
      const estado = Number(reserva.reserve_state_id);
      const chaveExcluida = Object.keys(ESTADOS_FORA_DOS_TOTAIS)
        .find((chave) => ESTADOS_FORA_DOS_TOTAIS[chave] === estado);
      if (chaveExcluida) {
        totais[chaveExcluida] += 1;
        continue;
      }
      const centimos = Math.round(Number(reserva.cost || 0) * 100);
      totais.contabilizadas += 1;
      custoCentimos += centimos;
      if (Number(reserva.is_paid) === 1) pagoCentimos += centimos;
    }
    totais.custo_total = custoCentimos / 100;
    totais.pago = pagoCentimos / 100;
    totais.por_pagar = (custoCentimos - pagoCentimos) / 100;

    return response.json({
      status: 'success',
      data: {
        centro: centros[0],
        periodo: { start_date: startDate, end_date: endDate },
        reserves: reservas.map(({ user_name: userName, reserve_state_description: stateDescription, ...reserve }) => ({
          ...reserve,
          conta_para_totais: !estadosExcluidos.includes(Number(reserve.reserve_state_id)),
          user: { name: userName },
          reserveState: { description: stateDescription },
        })),
        totais,
      },
    });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao gerar o resumo do centro de custo.');
  }
}

async function listarUtilizadores(_request, response) {
  try {
    const [users] = await pool.query('SELECT * FROM users ORDER BY id ASC');
    return response.json({
      status: 'success',
      data: users.map(({ password, remember_token: _rememberToken, ...user }) => user),
    });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao carregar utilizadores.');
  }
}

async function obterUtilizador(request, response) {
  try {
    const [users] = await pool.query(
      `SELECT u.*, ut.description AS user_type_description, us.description AS user_status_description
         FROM users u
         LEFT JOIN user_types ut ON ut.id = u.user_type_id
         LEFT JOIN user_statuses us ON us.id = u.user_status_id
        WHERE u.id = ? LIMIT 1`,
      [request.params.id],
    );
    if (!users[0]) return respondError(response, 404, 'Utilizador não encontrado.');
    const {
      password,
      remember_token: _rememberToken,
      user_type_description: userTypeDescription,
      user_status_description: userStatusDescription,
      ...user
    } = users[0];
    user.userType = { description: userTypeDescription };
    user.userStatus = { description: userStatusDescription };
    const [reservas] = await pool.query(
      `SELECT r.*, c.dia_semana AS ciclica_dia_semana,
              rs.description AS reserve_state_description
         FROM reserves r
         LEFT JOIN ciclica c ON c.id = r.ciclica_id
         LEFT JOIN reserve_states rs ON rs.id = r.reserve_state_id`,
    );
    const reserves = reservas.map((reserve) => {
      const { ciclica_dia_semana: diaSemana, reserve_state_description: stateDescription, ...data } = reserve;
      return {
        ...data,
        ciclica: { dia_semana: diaSemana },
        reserveState: { description: stateDescription },
      };
    });
    const [userTypes] = await pool.query('SELECT * FROM user_types');
    return response.json({
      status: 'success',
      data: {
        user,
        reserves,
        user_types: userTypes,
        gestor_count: (await pool.query('SELECT COUNT(*) AS total FROM users WHERE user_type_id = 1'))[0][0].total,
      },
    });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao carregar utilizador.');
  }
}

async function atualizarTipoUtilizador(request, response) {
  const userTypeId = request.body.user_type_id;
  if (!/^\d+$/.test(String(userTypeId ?? ''))) {
    return respondError(response, 422, 'Tipo de utilizador inválido.', { user_type_id: ['Tipo de utilizador inválido.'] });
  }
  try {
    const [users] = await pool.query('SELECT id, user_type_id FROM users WHERE id = ? LIMIT 1', [request.params.id]);
    if (!users[0]) return respondError(response, 404, 'Utilizador não encontrado.');
    const [[count]] = await pool.query('SELECT COUNT(*) AS total FROM users WHERE user_type_id = 1');
    if (Number(count.total) === 1 && Number(users[0].user_type_id) === 1) {
      return respondError(response, 409, 'É necessário existir pelo menos 1 gestor!');
    }
    const [types] = await pool.query('SELECT id FROM user_types WHERE id = ? LIMIT 1', [userTypeId]);
    if (!types[0]) return respondError(response, 422, 'Tipo de utilizador inválido.', { user_type_id: ['Tipo de utilizador inválido.'] });
    await pool.query('UPDATE users SET user_type_id = ?, updated_at = NOW() WHERE id = ?', [userTypeId, request.params.id]);
    return response.json({ status: 'success' });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao atualizar utilizador.');
  }
}

async function limparDisponibilidadeExpirada() {
  await pool.query('DELETE FROM disponibilidade WHERE data_expiracao < NOW()');
}

async function listarDisponibilidadeAdmin(_request, response) {
  try {
    if (_request.query?.purge_expired === '1' || _request.query?.purge_expired === 1) {
      await limparDisponibilidadeExpirada();
    }
    const [rows] = await pool.query(
      'SELECT id, data, descricao, data_expiracao, entredatas FROM disponibilidade ORDER BY id ASC',
    );
    return response.json({
      status: 'success',
      data: rows.map((row) => ({ ...row, data: dateText(row.data), data_expiracao: row.data_expiracao ? dateText(row.data_expiracao) : null })),
    });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao carregar disponibilidade.');
  }
}

async function obterDisponibilidade(request, response) {
  try {
    const [rows] = await pool.query(
      'SELECT id, data, descricao, data_expiracao, entredatas FROM disponibilidade WHERE id = ? LIMIT 1',
      [request.params.id],
    );
    if (!rows[0]) return respondError(response, 404, 'Horário não encontrado.');
    const row = rows[0];
    return response.json({
      status: 'success',
      data: { ...row, data: dateText(row.data), data_expiracao: row.data_expiracao ? dateText(row.data_expiracao) : null },
    });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao carregar horário.');
  }
}

async function atualizarDisponibilidade(request, response) {
  const { descricao } = request.body;
  if (typeof descricao !== 'string' || !descricao.trim()) {
    return respondError(response, 422, 'É necessário introduzir uma descrição!', {
      descricao: ['É necessário introduzir uma descrição!'],
    });
  }
  try {
    const [rows] = await pool.query('SELECT entredatas FROM disponibilidade WHERE id = ? LIMIT 1', [request.params.id]);
    if (!rows[0]) return respondError(response, 404, 'Horário não encontrado.');
    if (rows[0].entredatas !== null) {
      await pool.query('UPDATE disponibilidade SET descricao = ? WHERE entredatas = ?', [
        descricao.trim(), rows[0].entredatas,
      ]);
    }
    await pool.query('UPDATE disponibilidade SET descricao = ? WHERE id = ?', [descricao.trim(), request.params.id]);
    return response.json({ status: 'success' });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao atualizar horário.');
  }
}

async function eliminarDisponibilidade(request, response) {
  try {
    const [rows] = await pool.query('SELECT entredatas FROM disponibilidade WHERE id = ? LIMIT 1', [request.params.id]);
    if (!rows[0]) return respondError(response, 404, 'Horário não encontrado.');
    if (rows[0].entredatas !== null) {
      await pool.query('DELETE FROM disponibilidade WHERE entredatas = ?', [rows[0].entredatas]);
    }
    await pool.query('DELETE FROM disponibilidade WHERE id = ?', [request.params.id]);
    return response.json({ status: 'success' });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao eliminar horário.');
  }
}

async function eliminarTodaDisponibilidade(_request, response) {
  try {
    await pool.query('TRUNCATE TABLE disponibilidade');
    return response.json({ status: 'success' });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao eliminar horários.');
  }
}

async function criarDisponibilidade(request, response) {
  const { tipo, descricao, data, dia_semana: weekday, semanas, data_inicio: startDate, data_fim: endDate } = request.body;
  const errors = {};
  if (!['unico', 'recorrente', 'entredatas'].includes(tipo)) errors.tipo = ['É necessário escolher um tipo de horário!'];
  if (typeof descricao !== 'string' || !descricao.trim()) errors.descricao = ['É necessário introduzir uma descrição!'];

  if (tipo === 'unico' && !validDate(data)) errors.data = ['É necessário introduzir uma data válida!'];
  if (tipo === 'recorrente') {
    if (!/^\d+$/.test(String(weekday ?? '')) || Number(weekday) < 0 || Number(weekday) > 6) {
      errors.dia_semana = ['O dia da semana deve estar entre 0 (Domingo) e 6 (Sábado)!'];
    }
    if (!/^\d+$/.test(String(semanas ?? '')) || Number(semanas) < 1 || Number(semanas) > 520) {
      errors.semanas = ['O número de semanas deve ser pelo menos 1!'];
    }
  }
  if (tipo === 'entredatas' && (!validDate(startDate) || !validDate(endDate) || startDate > endDate)) {
    errors.data_inicio = ['O intervalo de datas é inválido!'];
    errors.data_fim = ['O intervalo de datas é inválido!'];
  }
  if (Object.keys(errors).length) return respondError(response, 422, 'Dados de disponibilidade inválidos.', errors);

  try {
    let rows = [];
    if (tipo === 'unico') {
      const [[existing]] = await pool.query('SELECT id FROM disponibilidade WHERE data = ? LIMIT 1', [data]);
      if (existing) return respondError(response, 422, 'Já existe um horário com esta data!', { data: ['Já existe um horário com esta data!'] });
      rows = [{ data, descricao: descricao.trim(), data_expiracao: addDays(data, 7), entredatas: null }];
    } else if (tipo === 'recorrente') {
      const firstDate = dateForWeekday(Number(weekday));
      for (let index = 0; index < Number(semanas); index += 1) {
        const date = addDays(firstDate, index * 7);
        const [[existing]] = await pool.query('SELECT id FROM disponibilidade WHERE data = ? LIMIT 1', [date]);
        if (!existing) rows.push({ data: date, descricao: descricao.trim(), data_expiracao: addDays(date, 7), entredatas: null });
      }
    } else {
      const start = new Date(`${startDate}T00:00:00Z`);
      const end = new Date(`${endDate}T00:00:00Z`);
      const group = `${startDate.split('-').reverse().join('/')} até ${endDate.split('-').reverse().join('/')}`;
      for (let date = start; date <= end; date.setUTCDate(date.getUTCDate() + 1)) {
        if (date.getUTCDay() === 0 || date.getUTCDay() === 6) continue;
        const dateValue = date.toISOString().slice(0, 10);
        const [[existing]] = await pool.query('SELECT id FROM disponibilidade WHERE data = ? LIMIT 1', [dateValue]);
        if (!existing) rows.push({
          data: dateValue, descricao: descricao.trim(), data_expiracao: addDays(dateValue, 7), entredatas: group,
        });
      }
    }
    for (const row of rows) {
      await pool.query(
        'INSERT INTO disponibilidade (data, descricao, data_expiracao, entredatas) VALUES (?, ?, ?, ?)',
        [row.data, row.descricao, row.data_expiracao, row.entredatas],
      );
    }
    return response.status(201).json({ status: 'success', data: { created: rows.length } });
  } catch (error) {
    console.error(error);
    return respondError(response, 500, 'Erro ao criar horários de disponibilidade.');
  }
}

module.exports = {
  listarCategorias,
  obterCategoria,
  criarCategoria,
  atualizarCategoria,
  eliminarCategoria,
  listarCentrosCusto,
  listarUtilizadoresCentro,
  criarCentroCusto,
  atualizarCentroCusto,
  pagarCentroCusto,
  eliminarCentroCusto,
  reativarCentroCusto,
  obterReservasCentroCusto,
  obterResumoCentroCusto,
  listarUtilizadores,
  obterUtilizador,
  atualizarTipoUtilizador,
  listarDisponibilidadeAdmin,
  obterDisponibilidade,
  atualizarDisponibilidade,
  eliminarDisponibilidade,
  eliminarTodaDisponibilidade,
  criarDisponibilidade,
};
