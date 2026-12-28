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

test('catálogo, detalhe e datas esgotadas excluem unidades de item presas em kits', async (t) => {
  const originalQuery = pool.query;
  const itemQueries = [];
  pool.query = async (sql) => {
    if (sql.includes('item_unity iu')) itemQueries.push(sql);
    if (sql.includes('SELECT k.*, COUNT(ku.id) AS kit_unities_count')) return [[]];
    if (sql.includes('SELECT i.*, COUNT(iu.id) AS item_unities_count')) {
      return [[{ id: 7, nome: 'Microfone', item_unities_count: 1 }]];
    }
    if (sql.includes('SELECT i.*, c.description AS categoria_descricao')) {
      return [[{ id: 7, categoria_id: 2, nome: 'Microfone', item_unities_count: 1 }]];
    }
    if (sql.includes('SELECT i.id, COUNT(iu.id) AS item_unities_count')) {
      return [[{ id: 7, item_unities_count: 1 }]];
    }
    if (sql.includes('FROM item_reserve pivot')) return [[]];
    if (sql.includes('FROM item_categories')) return [[]];
    throw new Error(`Unexpected query: ${sql}`);
  };
  t.after(() => {
    pool.query = originalQuery;
  });

  await catalogo({ query: { categoria_id: 'Todos' } }, createResponse());
  await detalheItem({ params: { id: '7' }, query: { tipo: 'item' } }, createResponse());
  await datasEsgotadas({ params: { id: '7' }, query: { tipo: 'item' } }, createResponse());

  assert.equal(itemQueries.length, 3);
  assert.ok(itemQueries.every((sql) => sql.includes('iu.kit_unity_id IS NULL')));
});
