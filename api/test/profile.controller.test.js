const assert = require('node:assert/strict');
const express = require('express');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');
const { test } = require('node:test');
const pool = require('../src/config/database.config');
const { updateProfile, estatisticas } = require('../src/controllers/profile.controller');
const {
  PROFILE_DIRECTORY,
  uploadProfileImage,
} = require('../src/middleware/profile-image.middleware');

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

function installQuery(t, query) {
  const originalQuery = pool.query;
  pool.query = query;
  t.after(() => {
    pool.query = originalQuery;
  });
}

test('itens_usados só conta reservas em que o material foi entregue', async (t) => {
  // Uma reserva em cada estado (1 a 10); as quantidades são diferentes para se notar qualquer estado a mais ou a menos.
  const reservas = Array.from({ length: 10 }, (_, index) => ({
    estado: index + 1,
    itens: 2 ** index,
    kits: 1000 * 2 ** index,
  }));
  const somar = (sql, campo) => {
    const filtro = sql.match(/reserve_state_id IN \(([\d, ]+)\)/);
    const estados = filtro ? filtro[1].split(',').map(Number) : null;
    return reservas
      .filter((reserva) => !estados || estados.includes(reserva.estado))
      .reduce((total, reserva) => total + reserva[campo], 0);
  };
  installQuery(t, async (sql, params) => {
    assert.deepEqual(params, [7]);
    if (sql.includes('FROM item_reserve')) return [[{ total: somar(sql, 'itens') }]];
    if (sql.includes('FROM kit_reserve')) return [[{ total: somar(sql, 'kits') }]];
    assert.match(sql, /reserve_state_id IN \(1, 2, 4, 7\)/);
    return [[{ reservas: 10, ativas: '4' }]];
  });
  const response = createResponse();

  await estatisticas({ user: { id: 7 } }, response);

  // Estados 4, 5, 6, 7, 8 e 9: 8 + 16 + 32 + 64 + 128 + 256 = 504
  assert.equal(response.statusCode, 200);
  assert.deepEqual(response.body, {
    status: 'success',
    data: { reservas: 10, ativas: 4, itens_usados: 504 + 504000 },
  });
});

test('updates profile fields and omits the password from the response', async (t) => {
  const calls = [];
  installQuery(t, async (sql, params) => {
    calls.push({ sql, params });
    if (sql.startsWith('SELECT * FROM users')) {
      return [[{
        id: 7,
        name: 'Novo nome',
        email: 'user@example.test',
        password: 'stored-hash',
        remember_token: 'internal-token',
        phone: 912345678,
        curso: 'Informática',
        n_aluno: '12345',
        image: 'images/empty.png',
      }]];
    }
    return [{ affectedRows: 1 }];
  });
  const response = createResponse();

  await updateProfile({
    body: { name: 'Novo nome', phone: '912345678' },
    user: {
      id: 7,
      name: 'Nome antigo',
      phone: 912345679,
      curso: 'Informática',
      n_aluno: '12345',
      image: 'images/empty.png',
    },
  }, response);

  assert.equal(response.statusCode, 200);
  assert.equal(response.body.user.name, 'Novo nome');
  assert.equal(response.body.user.phone, 912345678);
  assert.equal('password' in response.body.user, false);
  assert.equal('remember_token' in response.body.user, false);
  assert.deepEqual(calls[0].params, [
    'Novo nome', '912345678', 'Informática', '12345', 'images/empty.png', 7,
  ]);
});

test('guarda no perfil o caminho relativo da imagem carregada', async (t) => {
  const calls = [];
  const filename = `lia-profile-${Date.now()}.png`;
  const imagePath = path.join(PROFILE_DIRECTORY, filename);
  await fs.mkdir(PROFILE_DIRECTORY, { recursive: true });
  await fs.writeFile(imagePath, 'profile image');
  t.after(() => fs.rm(imagePath, { force: true }));
  installQuery(t, async (sql, params) => {
    calls.push({ sql, params });
    if (sql.startsWith('SELECT * FROM users')) {
      return [[{
        id: 7,
        name: 'Utilizador',
        email: 'user@example.test',
        phone: '912345678',
        image: `profiles/${filename}`,
      }]];
    }
    return [{ affectedRows: 1 }];
  });

  const response = createResponse();
  await updateProfile({
    body: { phone: '912345678' },
    file: { path: imagePath, filename },
    user: {
      id: 7,
      name: 'Utilizador',
      phone: '912345678',
      image: 'images/empty.png',
    },
  }, response);

  assert.equal(response.statusCode, 200);
  assert.equal(calls[0].params[4], `profiles/${filename}`);
  assert.equal(response.body.user.image, `profiles/${filename}`);
});

test('rejects invalid phone numbers without updating the database', async (t) => {
  let queryCount = 0;
  installQuery(t, async () => {
    queryCount += 1;
    return [[]];
  });
  const imagePath = path.join(os.tmpdir(), `lia-profile-${Date.now()}.png`);
  await fs.writeFile(imagePath, 'temporary upload');
  t.after(async () => {
    await fs.rm(imagePath, { force: true });
  });
  const response = createResponse();

  await updateProfile({
    body: { phone: '123' },
    file: { path: imagePath },
    user: { id: 7, phone: 912345678 },
  }, response);

  assert.equal(response.statusCode, 422);
  assert.equal(queryCount, 0);
  await assert.rejects(fs.access(imagePath));
});

test('accepts supported image uploads into the public profiles directory', async (t) => {
  assert.equal(PROFILE_DIRECTORY, path.resolve(__dirname, '../../frontend/public/profiles'));

  const app = express();
  app.post('/upload', uploadProfileImage, (request, response) => {
    response.json({ path: request.file.path });
  });
  const server = await new Promise((resolve) => {
    const listeningServer = app.listen(0, '127.0.0.1', () => resolve(listeningServer));
  });
  t.after(() => new Promise((resolve, reject) => {
    server.close((error) => error ? reject(error) : resolve());
  }));
  for (const [mime, extension] of [
    ['image/jpeg', 'jpg'],
    ['image/png', 'png'],
    ['image/webp', 'webp'],
  ]) {
    const form = new FormData();
    form.append('image', new Blob(['test image'], { type: mime }), `avatar.${extension}`);
    const response = await fetch(`http://127.0.0.1:${server.address().port}/upload`, {
      method: 'POST',
      body: form,
    });
    const result = await response.json();
    t.after(() => fs.rm(result.path, { force: true }));

    assert.equal(response.status, 200);
    assert.equal(path.dirname(result.path), PROFILE_DIRECTORY);
    assert.ok(result.path.endsWith(`.${extension}`));
    assert.deepEqual(await fs.readFile(result.path), Buffer.from('test image'));
  }
});

test('rejects GIF uploads for profile images', async (t) => {
  const app = express();
  app.post('/upload', uploadProfileImage, (_request, response) => {
    response.status(200).json({ status: 'success' });
  });
  const server = await new Promise((resolve) => {
    const listeningServer = app.listen(0, '127.0.0.1', () => resolve(listeningServer));
  });
  t.after(() => new Promise((resolve, reject) => {
    server.close((error) => error ? reject(error) : resolve());
  }));
  const form = new FormData();
  form.append('image', new Blob(['test image'], { type: 'image/gif' }), 'avatar.gif');
  const response = await fetch(`http://127.0.0.1:${server.address().port}/upload`, {
    method: 'POST',
    body: form,
  });
  const result = await response.json();

  assert.equal(response.status, 422);
  assert.match(result.message, /JPEG, PNG ou WebP/);
  assert.deepEqual(result.errors.image, [result.message]);
});
