/*
 * Sala do Espaço LIA em 3D, a partir do modelo feito no Blender (public/models/espaco-lia.glb).
 * Precisa de three.js r128 e do OrbitControls r128 carregados antes deste ficheiro. O GLTFLoader é carregado aqui.
 *
 *   const sala = new LiaSala(caixa, {
 *     estados: { 1: 'inativo', 3: 'ocupado', 4: 'livre' },   // número do posto: estado. O que faltar fica 'inativo'
 *     escolhido: 4,
 *     aoEscolher: (n) => { ... },                            // só quando se carrega num posto da sala
 *     aoFalhar: () => { ... },                               // browser sem WebGL ou modelo por carregar
 *   });
 *   sala.escolher(5);  sala.mudarEstados({ ... });  sala.aproximar();  sala.afastar();  sala.destruir();
 *
 * "caixa" é um elemento com posição relativa e altura definida, com um <canvas> lá dentro a ocupar tudo.
 *
 * Do Blender vêm a sala, a mesa e os postos. Daqui vêm a luz, as sombras no chão, as cores do estado e os números.
 * Para mudar a sala: altera-se o espaco-lia.blend, corre-se o exportar-para-o-site.py e troca-se o .glb.
 * Cada posto é um grupo "Posto_N" com "Posto_N_tampo" (muda de cor), "Posto_N_estrutura"
 * e "Posto_N_equipamento" (computador e cadeira, escondidos quando o posto está inativo).
 */
(function () {
const MODELO = new URL('../models/espaco-lia.glb', document.currentScript.src).href;
const LEITOR = 'https://cdn.jsdelivr.net/npm/three@0.128/examples/js/loaders/GLTFLoader.js';

function carregaLeitor() {
  if (window.THREE.GLTFLoader) return Promise.resolve();
  return new Promise((bem, mal) => {
    const s = document.createElement('script');
    s.src = LEITOR; s.onload = bem; s.onerror = () => mal(new Error('GLTFLoader não carregou'));
    document.head.appendChild(s);
  });
}
function carregaModelo() {
  return carregaLeitor().then(() => new Promise((bem, mal) => new window.THREE.GLTFLoader().load(MODELO, (g) => bem(g.scene), undefined, mal)));
}

class LiaSala {
  constructor(caixa, opcoes) {
    const o = opcoes || {};
    this.caixa = caixa;
    this.canvas = caixa.querySelector('canvas');
    this.estados = o.estados || {};
    this.escolhido = o.escolhido || null;
    this.aoEscolher = o.aoEscolher || function () {};
    const falhar = (erro) => { console.warn('Sala 3D:', erro); this.destruir(); if (o.aoFalhar) o.aoFalhar(); };
    if (!window.THREE || !window.THREE.OrbitControls) { falhar('three.js não carregou'); return; }
    // O nome na parede e os números usam a letra do site, por isso espera-se por ela
    const letra = document.fonts && document.fonts.load ? document.fonts.load('700 60px Archivo').catch(() => {}) : Promise.resolve();
    Promise.all([carregaModelo(), letra]).then((r) => { if (!this.fim) this.montar(r[0]); }).catch((erro) => { if (!this.fim) falhar(erro); });
  }
  estado(n) { return this.estados[n] || 'inativo'; }
  escolher(n) {
    if (n === this.escolhido) return;
    this.escolhido = n; this.pintar();
  }
  mudarEstados(estados) {
    this.estados = estados || {};
    this.pintar();
  }
  aproximar() { this.zoom(0.85); }
  afastar() { this.zoom(1.18); }
  limpar() {
    if (this.obs) this.obs.disconnect();
    if (this.controls) this.controls.dispose();
    if (this.ouvintes) this.ouvintes.forEach((q) => this.canvas.removeEventListener(q[0], q[1]));
    if (this.scene) this.scene.traverse((q) => { if (q.geometry) q.geometry.dispose(); if (q.material) { if (q.material.map) q.material.map.dispose(); q.material.dispose(); } });
    this.obs = this.controls = this.scene = this.postos = this.ouvintes = null;
  }
  destruir() { this.fim = true; this.limpar(); if (this.renderer) this.renderer.dispose(); this.renderer = null; }
  montar(modelo) {
    const T = window.THREE, canvas = this.canvas;
    const r = this.renderer = new T.WebGLRenderer({ canvas, antialias: true });
    this.ouvintes = [];
    const ouve = (nome, f) => { canvas.addEventListener(nome, f); this.ouvintes.push([nome, f]); };
    r.outputEncoding = T.sRGBEncoding;
    r.shadowMap.enabled = true;
    r.shadowMap.type = T.PCFSoftShadowMap;
    r.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    const s = this.scene = new T.Scene();
    s.background = new T.Color(0xf1efeb);
    const cam = this.camera = new T.PerspectiveCamera(27, 1.5, 0.1, 120);
    cam.position.set(12.6, 15.8, 18.6);
    const lin = (c) => new T.Color(c).convertSRGBToLinear();
    /* luz de estúdio: reflexos suaves em todos os materiais */
    const est = new T.Scene(); est.background = lin(0x85868a);
    const foco = (w, h, x, y, z, c, f) => { const m = new T.Mesh(new T.PlaneGeometry(w, h), new T.MeshBasicMaterial({ color: lin(c).multiplyScalar(f), side: T.DoubleSide })); m.position.set(x, y, z); m.lookAt(0, 0, 0); est.add(m); };
    foco(14, 14, 0, 12, 0, 0xffffff, 1.25); foco(8, 8, 12, 6, 6, 0xfff4e6, 1.9); foco(9, 7, -12, 5, -4, 0xe2ecf8, 1.5); foco(16, 16, 0, -10, 0, 0xb5a795, 0.4);
    const pm = new T.PMREMGenerator(r); s.environment = pm.fromScene(est, 0.04).texture; pm.dispose();
    const sol = new T.DirectionalLight(0xfff5ea, 0.8);
    sol.position.set(7, 12, 5);
    sol.castShadow = true;
    sol.shadow.mapSize.set(2048, 2048);
    Object.assign(sol.shadow.camera, { left: -8, right: 8, top: 8, bottom: -8, far: 32 });
    sol.shadow.radius = 9; sol.shadow.bias = -0.0005; sol.shadow.normalBias = 0.02;
    s.add(sol);
    const textura = (w, h, f) => { const c = document.createElement('canvas'); c.width = w; c.height = h; f(c.getContext('2d')); const t = new T.CanvasTexture(c); t.encoding = T.sRGBEncoding; t.anisotropy = r.capabilities.getMaxAnisotropy(); t.wrapS = t.wrapT = T.RepeatWrapping; return t; };
    /* sombra de contacto, para nada parecer a flutuar */
    const tSombra = textura(128, 128, (x) => { const g = x.createRadialGradient(64, 64, 8, 64, 64, 64); g.addColorStop(0, 'rgba(45,30,18,0.62)'); g.addColorStop(0.55, 'rgba(45,30,18,0.28)'); g.addColorStop(1, 'rgba(45,30,18,0)'); x.fillStyle = g; x.fillRect(0, 0, 128, 128); });
    let cota = 0.004;
    const sombra = (w, d, x, z, f, pai, y) => { const p = new T.Mesh(new T.PlaneGeometry(w, d), new T.MeshBasicMaterial({ map: tSombra, transparent: true, opacity: f, depthWrite: false })); p.rotation.x = -Math.PI / 2; cota += 0.0004; p.position.set(x, y === undefined ? cota : y, z); (pai || s).add(p); return p; };
    const tCanto = textura(8, 128, (x) => { const g = x.createLinearGradient(0, 0, 0, 128); g.addColorStop(0, 'rgba(45,30,18,0.42)'); g.addColorStop(1, 'rgba(45,30,18,0)'); x.fillStyle = g; x.fillRect(0, 0, 8, 128); });
    const canto = (l, x, z, rz) => { const p = new T.Mesh(new T.PlaneGeometry(l, 1), new T.MeshBasicMaterial({ map: tCanto, transparent: true, depthWrite: false })); p.rotation.set(-Math.PI / 2, 0, rz); cota += 0.0004; p.position.set(x, cota, z); s.add(p); };
    canto(10, 0, -4.5, 0); canto(10, -4.5, 0, Math.PI / 2);
    sombra(17, 17, 0.5, 0.4, 0.55, s, -0.36);
    sombra(5, 6.5, 0, 0, 0.8);
    /* o modelo do Blender */
    modelo.traverse((q) => {
      if (!q.isMesh) return;
      q.castShadow = q.receiveShadow = true;
      q.material.envMapIntensity = q.material.map ? 0.7 : 0.62;
    });
    s.add(modelo);
    this.postos = [];
    const tLuz = textura(128, 128, (x) => { const q = x.createRadialGradient(64, 64, 20, 64, 64, 64); q.addColorStop(0, 'rgba(255,255,255,0.95)'); q.addColorStop(1, 'rgba(255,255,255,0)'); x.fillStyle = q; x.fillRect(0, 0, 128, 128); });
    for (let n = 1; n <= 8; n++) {
      const g = modelo.getObjectByName('Posto_' + n), peca = (nome) => modelo.getObjectByName('Posto_' + n + '_' + nome);
      if (!g || !peca('tampo')) throw new Error('Falta o Posto ' + n + ' no modelo');
      const tampo = peca('tampo').material = peca('tampo').material.clone(); // cada posto tem a sua cor
      const equipamento = peca('equipamento');
      sombra(2.5, 1.7, 0, 0.05, 0.8, g);
      const sCadeira = sombra(0.95, 0.95, 0.05, 0.92, 0.75, g);
      const luz = new T.Mesh(new T.PlaneGeometry(3.1, 2.7), new T.MeshBasicMaterial({ map: tLuz, transparent: true, depthWrite: false, opacity: 0 }));
      luz.rotation.x = -Math.PI / 2; luz.position.set(0, 0.03, 0.5); g.add(luz);
      const cv = document.createElement('canvas'); cv.width = cv.height = 128;
      const tx = new T.CanvasTexture(cv); tx.encoding = T.sRGBEncoding;
      const sp = new T.Sprite(new T.SpriteMaterial({ map: tx, depthTest: false }));
      sp.scale.set(0.85, 0.85, 1);
      g.add(sp);
      g.userData = { n, tampo, equipamento, sCadeira, cv, tx, sp, luz };
      this.postos.push(g);
    }
    const c = this.controls = new T.OrbitControls(cam, canvas);
    c.target.set(0.2, -0.1, 0.1);
    c.enableZoom = false; c.enablePan = false;
    c.minPolarAngle = 0.15; c.maxPolarAngle = 1.1;
    c.minAzimuthAngle = 0; c.maxAzimuthAngle = 1.5;
    c.addEventListener('change', () => this.desenhar());
    canvas.style.touchAction = 'pan-y';
    let ini = null;
    ouve('pointerdown', (e) => { ini = [e.clientX, e.clientY]; });
    ouve('click', (e) => {
      if (ini && Math.hypot(e.clientX - ini[0], e.clientY - ini[1]) > 6) return;
      const q = canvas.getBoundingClientRect(), v = new T.Vector2(((e.clientX - q.left) / q.width) * 2 - 1, -((e.clientY - q.top) / q.height) * 2 + 1);
      const ray = new T.Raycaster(); ray.setFromCamera(v, cam);
      const hit = ray.intersectObjects(this.postos, true)[0];
      if (hit) {
        let alvo = hit.object;
        while (!alvo.userData.n) alvo = alvo.parent;
        this.escolher(alvo.userData.n);
        this.aoEscolher(alvo.userData.n);
      }
    });
    this.obs = new ResizeObserver(() => this.medir());
    this.obs.observe(this.caixa);
    c.update(); this.medir(); this.pintar();
  }
  medir() {
    const w = this.caixa.clientWidth, h = this.caixa.clientHeight;
    if (!w || !h) return;
    this.renderer.setSize(w, h, false);
    this.camera.aspect = w / h;
    this.camera.fov = w / h < 1.2 ? 41 : 28;
    this.camera.updateProjectionMatrix();
    this.desenhar();
  }
  zoom(f) {
    if (!this.camera) return;
    const d = this.camera.position.clone().sub(this.controls.target), l = Math.min(38, Math.max(13, d.length() * f));
    this.camera.position.copy(this.controls.target).add(d.setLength(l));
    this.controls.update(); this.desenhar();
  }
  pintar() {
    if (!this.postos) return;
    const cor = { ocupado: '#C0362C', livre: '#2E8B50', inativo: '#b4b4b0' };
    this.postos.forEach((g) => {
      const u = g.userData, sel = u.n === this.escolhido, e = this.estado(u.n);
      if (u.equipamento) u.equipamento.visible = e !== 'inativo';
      u.sCadeira.visible = e !== 'inativo';
      u.sp.position.set(0, e !== 'inativo' ? 2.2 : 1.3, 0);
      u.tampo.color.set(cor[e]);
      u.tampo.color.convertSRGBToLinear();
      u.luz.material.color.set(cor[e]).convertSRGBToLinear(); u.luz.material.opacity = sel && e !== 'inativo' ? 0.55 : 0;
      const x = u.cv.getContext('2d');
      x.clearRect(0, 0, 128, 128);
      x.beginPath(); x.arc(64, 64, 52, 0, 7);
      x.fillStyle = sel ? '#111111' : cor[e]; x.fill();
      u.sp.scale.setScalar(sel ? 1.15 : 0.85);
      x.fillStyle = e !== 'inativo' || sel ? '#ffffff' : '#111111';
      x.font = '700 60px Archivo, Arial'; x.textAlign = 'center'; x.textBaseline = 'middle';
      x.fillText(String(u.n), 64, 68);
      u.tx.needsUpdate = true;
    });
    this.desenhar();
  }
  desenhar() { if (this.renderer && this.scene) this.renderer.render(this.scene, this.camera); }
}
window.LiaSala = LiaSala;
})();
