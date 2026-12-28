const assert = require('node:assert/strict');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const { catalogo, detalheItem, datasEsgotadas } = require('../src/controllers/catalog.controller');

function createResponse() {
  return {
    statusCode: null,
    body: null,
    status(code) {
      this.statusCode = code;
      return this;
    },
    json(body) {
      this.body = body;
      return this;
    },
  };
}

const invalidPeriodResponse = {
  status: 'error',
  message: 'Período de datas inválido.',
};

test('catalogo devolve 422 quando recebe datas inválidas', async () => {
  const response = createResponse();
  await catalogo({
    query: { start_date: '2026-02-30', end_date: '2026-03-01' },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.deepEqual(response.body, invalidPeriodResponse);
});

test('catalogo devolve 422 quando start_date é posterior a end_date', async () => {
  const response = createResponse();
  await catalogo({
    query: { start_date: '2026-05-10', end_date: '2026-05-05' },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.deepEqual(response.body, invalidPeriodResponse);
});

test('catálogo preserva os preços diários de 4,99 € e 20,00 €', async (t) => {
  const originalQuery = pool.query;
  pool.query = async (sql) => {
    if (sql.includes('SELECT k.*, COUNT(ku.id) AS kit_unities_count')) {
      return [[{ id: 12, name: 'Kit vídeo', price_day: '20.00', kit_unities_count: 1 }]];
    }
    if (sql.includes('SELECT i.*, COUNT(iu.id) AS item_unities_count')) {
      return [[{ id: 8, nome: 'Câmara', price_day: '4.99', item_unities_count: 1 }]];
    }
    if (sql.includes('FROM item_categories')) return [[]];
    throw new Error(`Unexpected query: ${sql}`);
  };
  t.after(() => {
    pool.query = originalQuery;
  });
  const response = createResponse();

  await catalogo({ query: { categoria_id: 'Todos' } }, response);

  assert.equal(response.statusCode, 200);
  assert.equal(response.body.data.itens[0].price_day, '4.99');
  assert.equal(response.body.data.kits[0].price_day, '20.00');
});

test('detalheItem devolve 422 quando recebe datas inválidas', async () => {
  const response = createResponse();
  await detalheItem({
    params: { id: '1' },
    query: { start_date: 'invalida', end_date: '2026-05-05' },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.deepEqual(response.body, invalidPeriodResponse);
});

test('detalheItem devolve 422 quando start_date é posterior a end_date', async () => {
  const response = createResponse();
  await detalheItem({
    params: { id: '1' },
    query: { start_date: '2026-05-10', end_date: '2026-05-05' },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.deepEqual(response.body, invalidPeriodResponse);
});

test('catalogo calcula disponibilidade respeitando o ciclo semanal pedido', async (t) => {
  const originalQuery = pool.query;
  pool.query = async (sql) => {
    if (sql.includes('SELECT i.*, COUNT(iu.id) AS item_unities_count')) {
      return [[{
        id: 7,
        nome: 'Câmara',
        item_unities_count: 2,
      }]];
    }
    if (sql.includes('SELECT iu.id, iu.kit_unity_id, ku.kit_id')) return [[]];
    if (sql.includes('SELECT r.start_date, r.end_date, pivot.quantity')) {
      return [[{
        start_date: '2026-05-04',
        end_date: '2026-05-04',
        quantity: 2,
        ciclica_id: 3,
      }]];
    }
    if (sql.includes('FROM item_categories')) {
      return [[{ id: 1, description: 'Imagem' }]];
    }
    throw new Error(`Unexpected query: ${sql}`);
  };
  t.after(() => {
    pool.query = originalQuery;
  });

  async function getAvailability(ciclicaId) {
    const response = createResponse();
    await catalogo({
      query: {
        categoria_id: '1',
        start_date: '2026-05-04',
        end_date: '2026-05-05',
        ciclica_id: ciclicaId,
      },
    }, response);
    assert.equal(response.statusCode, 200);
    return response.body.data.itens[0].item_unities_count;
  }

  assert.equal(await getAvailability(3), 0);
  assert.equal(await getAvailability(4), 2);
});

test('detalheItem devolve a categoria e calcula disponibilidade no ciclo pedido', async (t) => {
  const originalQuery = pool.query;
  pool.query = async (sql) => {
    if (sql.includes('SELECT i.*, c.description AS categoria_descricao')) {
      return [[{
        id: 7,
        categoria_id: 4,
        nome: 'Câmara',
        item_unities_count: 2,
      }]];
    }
    if (sql.includes('SELECT iu.id, iu.kit_unity_id, ku.kit_id')) return [[]];
    if (sql.includes('SELECT r.start_date, r.end_date, pivot.quantity')) {
      return [[{
        start_date: '2026-05-04',
        end_date: '2026-05-04',
        quantity: 2,
        ciclica_id: 1,
      }]];
    }
    throw new Error(`Unexpected query: ${sql}`);
  };
  t.after(() => {
    pool.query = originalQuery;
  });

  async function getAvailability(ciclicaId) {
    const response = createResponse();
    await detalheItem({
      params: { id: '7' },
      query: {
        start_date: '2026-05-04',
        end_date: '2026-05-05',
        ciclica_id: ciclicaId,
      },
    }, response);
    assert.equal(response.statusCode, 200);
    assert.equal(response.body.data.categoria_id, 4);
    return response.body.data.quantidade;
  }

  assert.equal(await getAvailability(3), 0);
  assert.equal(await getAvailability(4), 2);
});

test('detalheItem inclui os componentes do kit', async (t) => {
  const originalQuery = pool.query;
  pool.query = async (sql) => {
    if (sql.includes('SELECT k.*, COUNT(ku.id) AS kit_unities_count')) {
      return [[{
        id: 9,
        name: 'Kit de teste',
        description: 'Descrição do kit',
        kit_unities_count: 1,
      }]];
    }
    if (sql.includes('SELECT i.nome, i.model')) {
      return [[{ nome: 'Câmara', model: 'Modelo A' }]];
    }
    throw new Error(`Unexpected query: ${sql}`);
  };
  t.after(() => {
    pool.query = originalQuery;
  });

  const response = createResponse();
  await detalheItem({
    params: { id: '9' },
    query: { tipo: 'kit' },
  }, response);

  assert.equal(response.statusCode, 200);
  assert.deepEqual(response.body.data.componentes, [{ nome: 'Câmara', model: 'Modelo A' }]);
});

test('detalheItem rejeita ciclos inválidos', async () => {
  const response = createResponse();
  await detalheItem({
    params: { id: '1' },
    query: { ciclica_id: '9' },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.deepEqual(response.body, {
    status: 'error',
    message: 'Ciclo de reserva inválido.',
  });
});

test('sincroniza disponibilidade bidirecional entre itens e kits com unidades partilhadas', async (t) => {
  const originalQuery = pool.query;
  let activeReservationsMode = 'kit-reserved';
  pool.query = async (sql) => {
    // 1 câmara solta (id 101) + 1 câmara dentro da mala 201 do kit 12 (id 102)
    if (sql.includes('SELECT i.*, c.description AS categoria_descricao')) {
      return [[{ id: 8, categoria_id: 1, nome: 'Câmara', item_unities_count: 2 }]];
    }
    if (sql.includes('SELECT k.*, COUNT(ku.id) AS kit_unities_count')) {
      return [[{ id: 12, name: 'Kit Vídeo', kit_unities_count: 1 }]];
    }
    if (sql.includes('SELECT i.nome, i.model')) {
      return [[{ nome: 'Câmara', model: 'Sony' }]];
    }
    if (sql.includes('SELECT iu.id, iu.kit_unity_id, ku.kit_id')) {
      return [[
        { id: 101, kit_unity_id: null, kit_id: null },
        { id: 102, kit_unity_id: 201, kit_id: 12 },
      ]];
    }
    if (sql.includes('SELECT ku.id')) return [[{ id: 201 }]];
    if (sql.includes('SELECT iu.id, iu.item_id, iu.kit_unity_id, iu.item_unity_state_id')) {
      return [[{ id: 102, item_id: 8, kit_unity_id: 201, item_unity_state_id: 1 }]];
    }
    if (sql.includes('SELECT iu.id, iu.item_id, iu.kit_unity_id, ku.kit_id')) {
      return [[
        { id: 101, item_id: 8, kit_unity_id: null, kit_id: null },
        { id: 102, item_id: 8, kit_unity_id: 201, kit_id: 12 },
      ]];
    }
    if (sql.includes('UNION ALL')) {
      if (activeReservationsMode === 'kit-reserved') {
        return [[{ start_date: '2026-05-10', end_date: '2026-05-10', quantity: 1, ciclica_id: 1 }]];
      }
      return [[]];
    }
    if (sql.includes('FROM item_reserve pivot')) {
      if (activeReservationsMode === 'two-items-reserved') {
        return [[{ item_id: 8, start_date: '2026-05-10', end_date: '2026-05-10', quantity: 2, ciclica_id: 1 }]];
      }
      if (activeReservationsMode === 'one-item-reserved') {
        return [[{ item_id: 8, start_date: '2026-05-10', end_date: '2026-05-10', quantity: 1, ciclica_id: 1 }]];
      }
      return [[]];
    }
    if (sql.includes('FROM kit_reserve pivot')) {
      if (activeReservationsMode === 'kit-reserved') {
        return [[{ kit_id: 12, start_date: '2026-05-10', end_date: '2026-05-10', quantity: 1, ciclica_id: 1 }]];
      }
      return [[]];
    }
    if (sql.includes('SELECT i.id, COUNT(iu.id) AS item_unities_count')) {
      return [[{ id: 8, item_unities_count: 2 }]];
    }
    throw new Error(`Unexpected query: ${sql}`);
  };
  t.after(() => {
    pool.query = originalQuery;
  });

  // Quando o kit está reservado, apenas 1 das 2 câmaras continua disponível individualmente
  const itemResp = createResponse();
  await detalheItem({
    params: { id: '8' },
    query: { tipo: 'item', start_date: '2026-05-10', end_date: '2026-05-10' },
  }, itemResp);
  assert.equal(itemResp.statusCode, 200);
  assert.equal(itemResp.body.data.quantidade, 1);

  const calendarResp = createResponse();
  await datasEsgotadas({ params: { id: '8' }, query: { tipo: 'item' } }, calendarResp);
  assert.deepEqual(calendarResp.body.data.dias['2026-05-10'], { ocupado: 1, esgotado: false });

  // Quando apenas 1 câmara é reservada individualmente, usa a solta e o kit continua disponível (1)
  activeReservationsMode = 'one-item-reserved';
  const kitAvailableResp = createResponse();
  await detalheItem({
    params: { id: '12' },
    query: { tipo: 'kit', start_date: '2026-05-10', end_date: '2026-05-10' },
  }, kitAvailableResp);
  assert.equal(kitAvailableResp.body.data.quantidade, 1);

  // Quando as 2 câmaras são reservadas individualmente, invade a peça da mala e o kit fica esgotado (0)
  activeReservationsMode = 'two-items-reserved';
  const kitBlockedResp = createResponse();
  await detalheItem({
    params: { id: '12' },
    query: { tipo: 'kit', start_date: '2026-05-10', end_date: '2026-05-10' },
  }, kitBlockedResp);
  assert.equal(kitBlockedResp.body.data.quantidade, 0);
});
