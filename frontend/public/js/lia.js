// LIA Reservas: fotografias a passar e menus do topo
(function () {
    var parado = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    document.querySelectorAll('[data-lia-slides]').forEach(function (zona) {
        var fotos = zona.querySelectorAll('.lia-slides img');
        var botoes = zona.querySelectorAll('.lia-slides-ir');
        var pausa = zona.querySelector('.lia-slides-pausa');
        var atual = 0, relogio = null, emPausa = parado;

        function mostra(n) {
            atual = n;
            fotos.forEach(function (f, i) { f.classList.toggle('is-on', i === n); });
            botoes.forEach(function (b, i) { b.setAttribute('aria-pressed', i === n ? 'true' : 'false'); });
        }
        function arranca() {
            clearInterval(relogio);
            if (!emPausa && fotos.length > 1) {
                relogio = setInterval(function () { mostra((atual + 1) % fotos.length); }, 4000);
            }
        }
        function pinta() {
            if (!pausa) return;
            pausa.classList.toggle('is-parado', emPausa);
            pausa.setAttribute('aria-label', emPausa ? 'Continuar as fotografias' : 'Parar as fotografias');
        }
        botoes.forEach(function (b, i) { b.addEventListener('click', function () { mostra(i); arranca(); }); });
        if (pausa) pausa.addEventListener('click', function () { emPausa = !emPausa; pinta(); arranca(); });
        pinta();
        arranca();
    });

    // Fecha os menus ao carregar fora deles ou na tecla Esc
    var menus = document.querySelectorAll('.lia-topo details');
    document.addEventListener('click', function (e) {
        menus.forEach(function (m) { if (!m.contains(e.target)) m.removeAttribute('open'); });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        menus.forEach(function (m) {
            if (m.open) { m.removeAttribute('open'); m.querySelector('summary').focus(); }
        });
    });
})();
