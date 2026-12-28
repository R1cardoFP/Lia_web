const pool = require('../config/database.config');
const {
  ESTADOS_RESERVA_BLOQUEANTES,
  construirDatasPeriodo,
  calcularDisponibilidadeItem,
  calcularDisponibilidadeKit,
} = require('../services/shared-stock.service');

function analisarData(valor) {
  if (!valor) return null;
  if (!/^\d{4}-\d{2}-\d{2}$/.test(valor)) throw new Error(`Invalid date: ${valor}`);
  const data = new Date(`${valor}T00:00:00Z`);
  if (Number.isNaN(data.getTime()) || data.toISOString().slice(0, 10) !== valor) {
    throw new Error(`Invalid date: ${valor}`);
  }
  return valor;
}

function validarPeriodo(consulta, exigirAmbasDatas = false) {
  let dataInicio;
  let dataFim;
  try {
    dataInicio = analisarData(consulta.start_date);
    dataFim = analisarData(consulta.end_date);
  } catch {
    return { valido: false };
  }

  if ((exigirAmbasDatas && (dataInicio === null) !== (dataFim === null)) ||
      (dataInicio && dataFim && dataInicio > dataFim)) {
    return { valido: false };
  }
  return { valido: true, dataInicio, dataFim };
}

function adicionarDia(valor) {
  const data = new Date(`${valor}T00:00:00Z`);
  data.setUTCDate(data.getUTCDate() + 1);
  return data.toISOString().slice(0, 10);
}

function reservaAtivaNaData(reserva, data) {
  const dataInicio = reserva.start_date.slice(0, 10);
  const dataFim = reserva.end_date.slice(0, 10);
  if (data < dataInicio || data > dataFim) return false;
  const diaSemana = new Date(`${data}T00:00:00Z`).getUTCDay();
  return reserva.ciclica_id === null || Number(reserva.ciclica_id) === 1 ||
    diaSemana === Number(reserva.ciclica_id) - 2;
}

async function calcularStockMinimo(
  tabela, _colunaFk, entidadeId, totalFisico, dataInicio, dataFim, cicloPedido = 1,
) {
  const datas = construirDatasPeriodo(dataInicio, dataFim, cicloPedido);
  if (datas.length === 0) return totalFisico;
  const resultado = tabela === 'kit_reserve'
    ? await calcularDisponibilidadeKit(pool, entidadeId, totalFisico, datas, dataInicio, dataFim)
    : await calcularDisponibilidadeItem(pool, entidadeId, totalFisico, datas, dataInicio, dataFim);
  return resultado.minimumAvailable;
}

async function obterKits(pesquisa) {
  const parametros = [1];
  const filtro = pesquisa ? ' AND k.name LIKE ?' : '';
  if (pesquisa) parametros.push(`%${pesquisa}%`);
  const [linhas] = await pool.query(
    `SELECT k.*, COUNT(ku.id) AS kit_unities_count FROM kits k
       LEFT JOIN kit_unity ku ON ku.kit_id = k.id AND ku.kit_unity_state_id = ?
      WHERE 1 = 1${filtro} GROUP BY k.id`, parametros);
  return linhas;
}

async function obterItens(pesquisa, categoriaId) {
  const parametros = [1];
  const filtros = [];
  if (pesquisa) {
    filtros.push('(i.nome LIKE ? OR i.model LIKE ?)');
    parametros.push(`%${pesquisa}%`, `%${pesquisa}%`);
  }
  if (categoriaId !== 'Todos') {
    filtros.push('i.categoria_id = ?');
    parametros.push(categoriaId);
  }
  const [linhas] = await pool.query(
    `SELECT i.*, COUNT(iu.id) AS item_unities_count FROM item i
       INNER JOIN item_unity iu ON iu.item_id = i.id AND iu.item_unity_state_id = ?
      ${filtros.length ? `WHERE ${filtros.join(' AND ')}` : ''} GROUP BY i.id`, parametros);
  return linhas;
}

async function aplicarStock(
  linhas, tabela, colunaFk, dataInicio, dataFim, campoContagem, cicloPedido = 1,
) {
  return Promise.all(linhas.map(async (linha) => {
    const totalFisico = Number(linha[campoContagem]);
    const disponivel = dataInicio && dataFim
      ? await calcularStockMinimo(
        tabela, colunaFk, linha.id, totalFisico, dataInicio, dataFim, cicloPedido,
      )
      : totalFisico;
    return { ...linha, item_unities_count: disponivel };
  }));
}

async function catalogo(request, response) {
  try {
    const consulta = request.query;
    const pesquisa = consulta.search ?? '';
    const categoriaId = consulta.categoria_id ?? 'Todos';
    const pagina = Math.max(1, Number(consulta.page ?? 1));
    const cicloPedido = consulta.ciclica_id == null ? 1 : Number(consulta.ciclica_id);
    if (!Number.isInteger(cicloPedido) || cicloPedido < 1 || cicloPedido > 8) {
      return response.status(422).json({
        status: 'error',
        message: 'Ciclo de reserva inválido.',
      });
    }
    const periodo = validarPeriodo(consulta, true);
    if (!periodo.valido) {
      return response.status(422).json({
        status: 'error',
        message: 'Período de datas inválido.',
      });
    }
    const { dataInicio, dataFim } = periodo;

    let kitsDestaque = [];
    let itensLista = [];
    let paginacao = [];
    if (categoriaId === 'Kits') {
      const todosKits = await obterKits(pesquisa);
      const kitsPagina = todosKits.slice((pagina - 1) * 10, pagina * 10).map((kit) => ({
        ...kit,
        nome: kit.name,
        model: kit.description,
      }));
      itensLista = await aplicarStock(kitsPagina, 'kit_reserve', 'kit_id',
        dataInicio, dataFim, 'kit_unities_count', cicloPedido);
      paginacao = {
        pagina_atual: pagina,
        ultima_pagina: Math.max(1, Math.ceil(todosKits.length / 10)),
        tem_mais: pagina * 10 < todosKits.length,
      };
    } else {
      if (pagina === 1 && categoriaId === 'Todos' && !pesquisa) {
        kitsDestaque = await aplicarStock(await obterKits(''), 'kit_reserve', 'kit_id',
          dataInicio, dataFim, 'kit_unities_count', cicloPedido);
      }
      const todosItens = await obterItens(pesquisa, categoriaId);
      itensLista = await aplicarStock(
        todosItens.slice((pagina - 1) * 10, pagina * 10),
        'item_reserve',
        'item_id',
        dataInicio,
        dataFim,
        'item_unities_count',
        cicloPedido,
      );
      paginacao = {
        pagina_atual: pagina,
        ultima_pagina: Math.max(1, Math.ceil(todosItens.length / 10)),
        tem_mais: pagina * 10 < todosItens.length,
      };
    }

    const categorias = pagina === 1
      ? (await pool.query('SELECT id, description, image FROM item_categories'))[0]
      : [];
    return response.status(200).json({
      status: 'success',
      data: { categorias, kits: kitsDestaque, itens: itensLista, paginacao },
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({
      status: 'error',
      message: `Erro ao carregar o catálogo: ${error.message}`,
    });
  }
}

async function detalheItem(request, response) {
  try {
    const id = request.params.id;
    const consulta = request.query;
    const cicloPedido = consulta.ciclica_id == null ? 1 : Number(consulta.ciclica_id);
    if (!Number.isInteger(cicloPedido) || cicloPedido < 1 || cicloPedido > 8) {
      return response.status(422).json({
        status: 'error',
        message: 'Ciclo de reserva inválido.',
      });
    }
    const periodo = validarPeriodo(consulta);
    if (!periodo.valido) {
      return response.status(422).json({
        status: 'error',
        message: 'Período de datas inválido.',
      });
    }
    const { dataInicio, dataFim } = periodo;
    const tipo = consulta.tipo;

    if (tipo !== 'kit') {
      const [itens] = await pool.query(
        `SELECT i.*, c.description AS categoria_descricao, COUNT(iu.id) AS item_unities_count
           FROM item i
           LEFT JOIN item_categories c ON c.id = i.categoria_id
           LEFT JOIN item_unity iu ON iu.item_id = i.id AND iu.item_unity_state_id = ?
          WHERE i.id = ?
          GROUP BY i.id, c.description`,
        [1, id],
      );
      const item = itens[0];

      if (item) {
        const totalFisico = dataInicio && dataFim
          ? await calcularStockMinimo(
            'item_reserve',
            'item_id',
            item.id,
            Number(item.item_unities_count),
            dataInicio,
            dataFim,
            cicloPedido,
          )
          : Number(item.item_unities_count);

        return response.status(200).json({
          status: 'success',
          data: {
            id: item.id,
            categoria_id: item.categoria_id,
            nome: item.nome,
            model: item.model,
            categoria: item.categoria_descricao ?? 'Geral',
            observacao: item.observation ?? 'Nenhuma observação',
            acessorios: item.acessorio ?? 'Nenhum acessório listado',
            quantidade: totalFisico,
            price_day: item.price_day ?? item.preco ?? 'Não definido',
            image: item.image,
            is_kit: false,
          },
        });
      }
    }

    if (tipo === 'kit' || tipo === undefined) {
      const [kits] = await pool.query(
        `SELECT k.*, COUNT(ku.id) AS kit_unities_count
           FROM kits k
           LEFT JOIN kit_unity ku ON ku.kit_id = k.id AND ku.kit_unity_state_id = ?
          WHERE k.id = ?
          GROUP BY k.id`,
        [1, id],
      );
      const kit = kits[0];

      if (kit) {
        const totalFisico = dataInicio && dataFim
          ? await calcularStockMinimo(
            'kit_reserve',
            'kit_id',
            kit.id,
            Number(kit.kit_unities_count),
            dataInicio,
            dataFim,
            cicloPedido,
          )
          : Number(kit.kit_unities_count);
        const [componentes] = await pool.query(
          `SELECT i.nome, i.model
             FROM kit_unity ku
             INNER JOIN item_unity iu ON iu.kit_unity_id = ku.id
             INNER JOIN item i ON i.id = iu.item_id
            WHERE ku.id = (
              SELECT id FROM kit_unity WHERE kit_id = ? ORDER BY id LIMIT 1
            )
            ORDER BY iu.id`,
          [kit.id],
        );

        return response.status(200).json({
          status: 'success',
          data: {
            id: kit.id,
            nome: kit.name,
            model: null,
            categoria: 'Kit Completo',
            observacao: 'Conjunto de Equipamentos',
            acessorios: kit.description ?? 'Sem descrição disponível',
            quantidade: totalFisico,
            price_day: kit.price_day ?? kit.price ?? 'Não definido',
            image: kit.image,
            is_kit: true,
            componentes,
          },
        });
      }
    }

    return response.status(404).json({
      status: 'error',
      message: 'Equipamento ou Kit não encontrado.',
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({
      status: 'error',
      message: `Erro ao carregar detalhes: ${error.message}`,
    });
  }
}

function dataComoTexto(valor) {
  return valor instanceof Date
    ? valor.toISOString().slice(0, 10)
    : String(valor).slice(0, 10);
}

function adicionarOcupacao(diasOcupacao, reserva) {
  const dataInicio = dataComoTexto(reserva.start_date);
  const dataFim = dataComoTexto(reserva.end_date);
  const continua = reserva.ciclica_id === null || Number(reserva.ciclica_id) === 1;

  for (let data = dataInicio; data <= dataFim; data = adicionarDia(data)) {
    const diaSemana = new Date(`${data}T00:00:00Z`).getUTCDay();
    if (!continua && diaSemana !== Number(reserva.ciclica_id) - 2) continue;
    diasOcupacao[data] = (diasOcupacao[data] || 0) + Number(reserva.quantity);
  }
}

async function datasEsgotadas(request, response) {
  try {
    const id = request.params.id;
    const tipo = request.query.tipo;
    let totalFisico = 0;
    let reservas = [];
    let encontrado = false;
    let modo = 'item';

    if (tipo !== 'kit') {
      const [itens] = await pool.query(
        `SELECT i.id, COUNT(iu.id) AS item_unities_count
           FROM item i
           LEFT JOIN item_unity iu ON iu.item_id = i.id AND iu.item_unity_state_id = ?
          WHERE i.id = ?
          GROUP BY i.id`,
        [1, id],
      );

      if (itens[0]) {
        encontrado = true;
        modo = 'item';
        totalFisico = Number(itens[0].item_unities_count);
        [reservas] = await pool.query(
          `SELECT r.start_date, r.end_date, pivot.quantity, r.ciclica_id
             FROM item_reserve pivot
             INNER JOIN reserves r ON pivot.reserve_id = r.id
            WHERE pivot.item_id = ?
              AND r.reserve_state_id IN (?, ?, ?, ?)
              AND r.end_date >= CURDATE()
           UNION ALL
           SELECT r.start_date, r.end_date, pivot.quantity, r.ciclica_id
             FROM kit_reserve pivot
             INNER JOIN reserves r ON pivot.reserve_id = r.id
            WHERE pivot.kit_id IN (
                    SELECT DISTINCT ku.kit_id
                      FROM item_unity iu
                      INNER JOIN kit_unity ku ON ku.id = iu.kit_unity_id
                     WHERE iu.item_id = ? AND iu.item_unity_state_id = 1 AND ku.kit_unity_state_id = 1
                  )
              AND r.reserve_state_id IN (?, ?, ?, ?)
              AND r.end_date >= CURDATE()`,
          [id, ...ESTADOS_RESERVA_BLOQUEANTES, id, ...ESTADOS_RESERVA_BLOQUEANTES],
        );
      }
    }

    if (!encontrado && (tipo === 'kit' || tipo === undefined)) {
      const [kits] = await pool.query(
        `SELECT k.id, COUNT(ku.id) AS kit_unities_count
           FROM kits k
           LEFT JOIN kit_unity ku
             ON ku.kit_id = k.id AND ku.kit_unity_state_id = ?
          WHERE k.id = ?
          GROUP BY k.id`,
        [1, id],
      );

      if (kits[0]) {
        encontrado = true;
        modo = 'kit';
        totalFisico = Number(kits[0].kit_unities_count);
        [reservas] = await pool.query(
          `SELECT r.start_date, r.end_date, pivot.quantity, r.ciclica_id
             FROM kit_reserve pivot
             INNER JOIN reserves r ON pivot.reserve_id = r.id
            WHERE pivot.kit_id = ?
              AND r.reserve_state_id IN (?, ?, ?, ?)
              AND r.end_date >= CURDATE()
           UNION ALL
           SELECT r.start_date, r.end_date, pivot.quantity, r.ciclica_id
             FROM item_reserve pivot
             INNER JOIN reserves r ON pivot.reserve_id = r.id
            WHERE pivot.item_id IN (
                    SELECT DISTINCT iu.item_id
                      FROM item_unity iu
                      INNER JOIN kit_unity ku ON ku.id = iu.kit_unity_id
                     WHERE ku.kit_id = ? AND iu.item_unity_state_id = 1 AND ku.kit_unity_state_id = 1
                  )
              AND r.reserve_state_id IN (?, ?, ?, ?)
              AND r.end_date >= CURDATE()`,
          [id, ...ESTADOS_RESERVA_BLOQUEANTES, id, ...ESTADOS_RESERVA_BLOQUEANTES],
        );
      }
    }

    if (!encontrado) {
      return response.status(404).json({
        status: 'error',
        message: 'Equipamento não encontrado.',
      });
    }

    const diasCandidatos = {};
    reservas.forEach((reserva) => adicionarOcupacao(diasCandidatos, reserva));
    const datasOrdenadas = Object.keys(diasCandidatos).sort();
    let dias = {};
    if (datasOrdenadas.length > 0) {
      const inicio = datasOrdenadas[0];
      const fim = datasOrdenadas[datasOrdenadas.length - 1];
      const datas = datasOrdenadas.map((date) => ({
        date,
        weekday: new Date(`${date}T00:00:00Z`).getUTCDay(),
      }));
      const disponibilidade = modo === 'kit'
        ? await calcularDisponibilidadeKit(pool, id, totalFisico, datas, inicio, fim)
        : await calcularDisponibilidadeItem(pool, id, totalFisico, datas, inicio, fim);
      totalFisico = disponibilidade.total;
      dias = Object.fromEntries(
        Object.entries(disponibilidade.byDate)
          .filter(([, info]) => info.ocupado > 0)
          .map(([data, info]) => [data, { ocupado: info.ocupado, esgotado: info.esgotado }]),
      );
    }

    return response.status(200).json({
      status: 'success',
      data: { total: totalFisico, dias },
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({
      status: 'error',
      message: `Erro ao calcular datas: ${error.message}`,
    });
  }
}

async function listarCategorias(_request, response) {
  try {
    const [categorias] = await pool.query('SELECT id, description, image FROM item_categories');
    return response.status(200).json({
      status: 'success',
      data: categorias,
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({
      status: 'error',
      message: `Erro ao carregar categorias: ${error.message}`,
    });
  }
}

module.exports = { catalogo, detalheItem, datasEsgotadas, listarCategorias };
