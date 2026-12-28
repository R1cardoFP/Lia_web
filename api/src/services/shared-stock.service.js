const ESTADOS_RESERVA_BLOQUEANTES = [1, 2, 4, 7];

function dataTexto(valor) {
  return valor instanceof Date ? valor.toISOString().slice(0, 10) : String(valor).slice(0, 10);
}

function adicionarDia(valor) {
  const data = new Date(`${valor}T00:00:00Z`);
  data.setUTCDate(data.getUTCDate() + 1);
  return data.toISOString().slice(0, 10);
}

function reservaAtivaNaData(reserva, data, diaSemana) {
  const inicio = dataTexto(reserva.start_date);
  const fim = dataTexto(reserva.end_date);
  if (data < inicio || data > fim) return false;
  return reserva.ciclica_id == null || Number(reserva.ciclica_id) === 1 ||
    diaSemana === Number(reserva.ciclica_id) - 2;
}

function construirDatasPeriodo(dataInicio, dataFim, cicloPedido = 1) {
  const datas = [];
  for (let data = dataInicio; data <= dataFim; data = adicionarDia(data)) {
    const diaSemana = new Date(`${data}T00:00:00Z`).getUTCDay();
    if (Number(cicloPedido) === 1 || diaSemana === Number(cicloPedido) - 2) {
      datas.push({ date: data, weekday: diaSemana });
    }
  }
  return datas;
}

function somarReservasNaData(reservas, data, diaSemana) {
  return reservas.reduce((total, reserva) =>
    total + (reservaAtivaNaData(reserva, data, diaSemana) ? Number(reserva.quantity) : 0), 0);
}

function consumirPecasDeKits(contagensPorMala, malasReservadas) {
  if (!contagensPorMala || malasReservadas <= 0) return 0;
  return contagensPorMala
    .slice(0, malasReservadas)
    .reduce((soma, qtd) => soma + qtd, 0);
}

async function calcularDisponibilidadeItem(db, itemId, totalFallback, datas, dataInicio, dataFim, opcoes = {}) {
  const lock = opcoes.forUpdate ? ' FOR UPDATE' : '';
  const extraKits = opcoes.extraKitsByKitId ?? new Map();

  const [unidades] = await db.query(
    `SELECT iu.id, iu.kit_unity_id, ku.kit_id
       FROM item_unity iu
       LEFT JOIN kit_unity ku ON ku.id = iu.kit_unity_id AND ku.kit_unity_state_id = 1
      WHERE iu.item_id = ? AND iu.item_unity_state_id = 1
      ORDER BY iu.id${lock}`,
    [itemId],
  );
  const totalUnidades = unidades.length > 0 || opcoes.strictUnits ? unidades.length : Number(totalFallback ?? 0);

  // Agrupa quantas unidades deste item existem em cada mala ativa por kit_id
  const porMala = new Map();
  for (const u of unidades) {
    if (u.kit_id != null && u.kit_unity_id != null) {
      const chave = `${u.kit_id}:${u.kit_unity_id}`;
      porMala.set(chave, { kitId: Number(u.kit_id), count: (porMala.get(chave)?.count ?? 0) + 1 });
    }
  }
  const contagensPorKit = new Map();
  for (const { kitId, count } of porMala.values()) {
    const lista = contagensPorKit.get(kitId) ?? [];
    lista.push(count);
    contagensPorKit.set(kitId, lista);
  }
  for (const lista of contagensPorKit.values()) lista.sort((a, b) => b - a);

  const [reservasDiretas] = await db.query(
    `SELECT r.start_date, r.end_date, pivot.quantity, r.ciclica_id
       FROM item_reserve pivot
       INNER JOIN reserves r ON pivot.reserve_id = r.id
      WHERE pivot.item_id = ?
        AND r.reserve_state_id IN (?, ?, ?, ?)
        AND r.start_date <= ? AND r.end_date >= ?`,
    [itemId, ...ESTADOS_RESERVA_BLOQUEANTES, dataFim, dataInicio],
  );

  const kitIds = [...contagensPorKit.keys()];
  const [reservasKits] = kitIds.length > 0
    ? await db.query(
      `SELECT pivot.kit_id, r.start_date, r.end_date, pivot.quantity, r.ciclica_id
         FROM kit_reserve pivot
         INNER JOIN reserves r ON pivot.reserve_id = r.id
        WHERE pivot.kit_id IN (${kitIds.map(() => '?').join(', ')})
          AND r.reserve_state_id IN (?, ?, ?, ?)
          AND r.start_date <= ? AND r.end_date >= ?`,
      [...kitIds, ...ESTADOS_RESERVA_BLOQUEANTES, dataFim, dataInicio],
    )
    : [[]];

  let minimoDisponivel = totalUnidades;
  const porData = {};
  for (const { date, weekday } of datas) {
    const ocupadasDiretas = somarReservasNaData(reservasDiretas, date, weekday);
    let ocupadasEmKits = 0;
    for (const [kitId, contagens] of contagensPorKit.entries()) {
      const reservasDesseKit = reservasKits.filter((r) => Number(r.kit_id) === kitId);
      const malasOcupadas = somarReservasNaData(reservasDesseKit, date, weekday) + Number(extraKits.get(kitId) ?? 0);
      ocupadasEmKits += consumirPecasDeKits(contagens, malasOcupadas);
    }
    const ocupado = ocupadasDiretas + ocupadasEmKits;
    const disponivel = Math.max(0, totalUnidades - ocupado);
    porData[date] = { ocupado, disponivel, esgotado: disponivel <= 0 };
    minimoDisponivel = Math.min(minimoDisponivel, disponivel);
  }

  return { total: totalUnidades, minimumAvailable: Math.max(0, minimoDisponivel), byDate: porData };
}

async function calcularDisponibilidadeKit(db, kitId, totalFallback, datas, dataInicio, dataFim, opcoes = {}) {
  const lock = opcoes.forUpdate ? ' FOR UPDATE' : '';
  const extraItems = opcoes.extraItemsByItemId ?? new Map();
  const extraKits = opcoes.extraKitsByKitId ?? new Map();

  const [malas] = await db.query(
    `SELECT ku.id
       FROM kit_unity ku
      WHERE ku.kit_id = ? AND ku.kit_unity_state_id = 1
      ORDER BY ku.id${lock}`,
    [kitId],
  );
  const [pecasMalas] = malas.length > 0
    ? await db.query(
      `SELECT iu.id, iu.item_id, iu.kit_unity_id, iu.item_unity_state_id
         FROM item_unity iu
        WHERE iu.kit_unity_id IN (${malas.map(() => '?').join(', ')})
        ORDER BY iu.id${lock}`,
      malas.map((m) => m.id),
    )
    : [[]];

  const malasIncompletas = new Set(
    pecasMalas.filter((p) => Number(p.item_unity_state_id) !== 1).map((p) => Number(p.kit_unity_id)),
  );
  const malasOperacionais = malas.filter((m) => !malasIncompletas.has(Number(m.id)));
  const usarFallback = malas.length === 0 && !opcoes.strictUnits;
  const totalMalas = usarFallback ? Number(totalFallback ?? 0) : malasOperacionais.length;

  const [reservasDiretas] = await db.query(
    `SELECT r.start_date, r.end_date, pivot.quantity, r.ciclica_id
       FROM kit_reserve pivot
       INNER JOIN reserves r ON pivot.reserve_id = r.id
      WHERE pivot.kit_id = ?
        AND r.reserve_state_id IN (?, ?, ?, ?)
        AND r.start_date <= ? AND r.end_date >= ?`,
    [kitId, ...ESTADOS_RESERVA_BLOQUEANTES, dataFim, dataInicio],
  );

  const pecasValidas = pecasMalas.filter(
    (p) => !malasIncompletas.has(Number(p.kit_unity_id)) && Number(p.item_unity_state_id) === 1,
  );
  const itemIdsComponentes = [...new Set(pecasValidas.map((p) => Number(p.item_id)))];

  // Carrega todas as unidades disponíveis dos itens que compõem este kit e respetivas reservas
  const [todasUnidadesItens] = itemIdsComponentes.length > 0
    ? await db.query(
      `SELECT iu.id, iu.item_id, iu.kit_unity_id, ku.kit_id
         FROM item_unity iu
         LEFT JOIN kit_unity ku ON ku.id = iu.kit_unity_id AND ku.kit_unity_state_id = 1
        WHERE iu.item_id IN (${itemIdsComponentes.map(() => '?').join(', ')})
          AND iu.item_unity_state_id = 1
        ORDER BY iu.id${lock}`,
      itemIdsComponentes,
    )
    : [[]];

  const [reservasItens] = itemIdsComponentes.length > 0
    ? await db.query(
      `SELECT pivot.item_id, r.start_date, r.end_date, pivot.quantity, r.ciclica_id
         FROM item_reserve pivot
         INNER JOIN reserves r ON pivot.reserve_id = r.id
        WHERE pivot.item_id IN (${itemIdsComponentes.map(() => '?').join(', ')})
          AND r.reserve_state_id IN (?, ?, ?, ?)
          AND r.start_date <= ? AND r.end_date >= ?`,
      [...itemIdsComponentes, ...ESTADOS_RESERVA_BLOQUEANTES, dataFim, dataInicio],
    )
    : [[]];

  const outrosKitIds = [...new Set(
    todasUnidadesItens
      .map((u) => (u.kit_id != null ? Number(u.kit_id) : null))
      .filter((id) => id != null && id !== Number(kitId)),
  )];
  const [reservasOutrosKits] = outrosKitIds.length > 0
    ? await db.query(
      `SELECT pivot.kit_id, r.start_date, r.end_date, pivot.quantity, r.ciclica_id
         FROM kit_reserve pivot
         INNER JOIN reserves r ON pivot.reserve_id = r.id
        WHERE pivot.kit_id IN (${outrosKitIds.map(() => '?').join(', ')})
          AND r.reserve_state_id IN (?, ?, ?, ?)
          AND r.start_date <= ? AND r.end_date >= ?`,
      [...outrosKitIds, ...ESTADOS_RESERVA_BLOQUEANTES, dataFim, dataInicio],
    )
    : [[]];

  // Mapa de contagens de peças por mala para este kit e outros kits
  const contagensNesteKitPorItem = new Map();
  for (const itemId of itemIdsComponentes) {
    const porMala = malasOperacionais.map(
      (m) => pecasValidas.filter((p) => Number(p.kit_unity_id) === Number(m.id) && Number(p.item_id) === itemId).length,
    ).sort((a, b) => a - b);
    contagensNesteKitPorItem.set(itemId, porMala);
  }

  const contagensOutrosKits = new Map();
  for (const u of todasUnidadesItens) {
    if (u.kit_id != null && Number(u.kit_id) !== Number(kitId) && u.kit_unity_id != null) {
      const chave = `${u.item_id}:${u.kit_id}:${u.kit_unity_id}`;
      contagensOutrosKits.set(chave, {
        itemId: Number(u.item_id),
        kitId: Number(u.kit_id),
        count: (contagensOutrosKits.get(chave)?.count ?? 0) + 1,
      });
    }
  }

  let minimoDisponivel = totalMalas;
  const porData = {};
  for (const { date, weekday } of datas) {
    const ocupadasDiretas = somarReservasNaData(reservasDiretas, date, weekday);
    let malasViaveisPelasPecas = totalMalas;

    for (const itemId of itemIdsComponentes) {
      const totalItem = todasUnidadesItens.filter((u) => Number(u.item_id) === itemId).length;
      const ocupadasIndividuais = somarReservasNaData(
        reservasItens.filter((r) => Number(r.item_id) === itemId),
        date,
        weekday,
      ) + Number(extraItems.get(itemId) ?? 0);

      let ocupadasNoutrosKits = 0;
      for (const outroKitId of outrosKitIds) {
        const contagens = [...contagensOutrosKits.values()]
          .filter((entry) => entry.itemId === itemId && entry.kitId === outroKitId)
          .map((entry) => entry.count)
          .sort((a, b) => b - a);
        const qtdOutroKit = somarReservasNaData(
          reservasOutrosKits.filter((r) => Number(r.kit_id) === outroKitId),
          date,
          weekday,
        ) + Number(extraKits.get(outroKitId) ?? 0);
        ocupadasNoutrosKits += consumirPecasDeKits(contagens, qtdOutroKit);
      }

      let restantesParaEsteKit = Math.max(0, totalItem - ocupadasNoutrosKits - ocupadasIndividuais);
      let malasSuportadas = 0;
      for (const necessarioNaMala of contagensNesteKitPorItem.get(itemId) ?? []) {
        if (necessarioNaMala === 0) {
          malasSuportadas += 1;
        } else if (restantesParaEsteKit >= necessarioNaMala) {
          restantesParaEsteKit -= necessarioNaMala;
          malasSuportadas += 1;
        }
      }
      malasViaveisPelasPecas = Math.min(malasViaveisPelasPecas, malasSuportadas);
    }

    const disponivel = Math.max(0, malasViaveisPelasPecas - ocupadasDiretas);
    const ocupado = Math.max(0, totalMalas - disponivel);
    porData[date] = { ocupado, disponivel, esgotado: disponivel <= 0 };
    minimoDisponivel = Math.min(minimoDisponivel, disponivel);
  }

  return { total: totalMalas, minimumAvailable: Math.max(0, minimoDisponivel), byDate: porData };
}

module.exports = {
  ESTADOS_RESERVA_BLOQUEANTES,
  construirDatasPeriodo,
  calcularDisponibilidadeItem,
  calcularDisponibilidadeKit,
};
