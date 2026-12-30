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

    // Pesquisa: troca os cartões da lista enquanto se escreve
    document.querySelectorAll('[data-lia-pesquisa]').forEach(function (form) {
        var campo = form.querySelector('input[type="search"]');
        var lista = document.querySelector(form.dataset.liaPesquisa);
        var estado = document.getElementById('lia-resultados');
        var espera = null, pedido = 0, ultima = campo.value.trim();

        function procura() {
            clearTimeout(espera);
            var texto = campo.value.trim();
            if (texto === ultima) return;
            ultima = texto;
            var este = ++pedido;
            $.ajax({
                type: 'get',
                url: window.location.pathname,
                data: { search: texto },
                success: function (html) {
                    if (este !== pedido) return; // já há uma pesquisa mais recente
                    lista.innerHTML = html;
                    var total = lista.querySelectorAll('.lia-cartao').length;
                    if (estado) estado.textContent = total === 1 ? '1 resultado' : total + ' resultados';
                },
                error: function () {
                    if (este !== pedido) return;
                    ultima = null;
                    window.liaShowToast('Não foi possível pesquisar. Tenta outra vez.', 'error', false);
                }
            });
        }
        campo.addEventListener('input', function () { clearTimeout(espera); espera = setTimeout(procura, 250); });
        form.addEventListener('submit', function (e) { e.preventDefault(); procura(); });
    });

    // Quantidade no detalhe: nunca sai do que está disponível
    document.querySelectorAll('[data-lia-quantidade]').forEach(function (zona) {
        var campo = zona.querySelector('input');
        var botoes = zona.querySelectorAll('button');
        var resumo = document.getElementById('lia-resumo-quantidade');
        var total = document.getElementById('lia-resumo-total');

        function acerta(valor) {
            var max = parseInt(campo.max, 10) || 0;
            if (!campo.disabled) campo.value = Math.min(max, Math.max(1, Math.floor(valor) || 1));
            var n = parseInt(campo.value, 10) || 0;
            botoes[0].disabled = campo.disabled || n <= 1;
            botoes[1].disabled = campo.disabled || n >= max;
            var mostra = Math.max(1, n);
            if (resumo) resumo.textContent = mostra + (mostra === 1 ? ' unidade' : ' unidades');
            if (total) total.textContent = (total.dataset.preco * mostra).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+,)/g, '.') + ' €';
        }
        botoes.forEach(function (b) {
            b.addEventListener('click', function () { acerta(Number(campo.value) + Number(b.dataset.passo)); });
        });
        campo.addEventListener('input', function () { if (campo.value !== '') acerta(Number(campo.value)); });
        campo.addEventListener('change', function () { acerta(Number(campo.value)); });
        $(campo).on('lia:quantidade', function () { acerta(Number(campo.value)); });
        acerta(Number(campo.value));
    });

    // Calendário do detalhe: só mostra, as datas escolhem-se no carrinho
    document.querySelectorAll('[data-lia-calendario]').forEach(function (zona) {
        if (typeof Pikaday === 'undefined') return;
        var esgotados = JSON.parse(zona.dataset.esgotados); // dd/mm/aaaa
        var escolhidos = JSON.parse(zona.dataset.escolhidos); // aaaa-mm-dd
        var semStock = zona.dataset.semStock === '1';
        var meses = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
        var hoje = new Date();
        var inicio = escolhidos.length ? new Date(escolhidos[0] + 'T00:00:00') : hoje;

        function dois(n) { return String(n).padStart(2, '0'); }

        var calendario = new Pikaday({
            field: zona,
            container: zona,
            bound: false,
            keyboardInput: false,
            firstDay: 1,
            minDate: hoje,
            defaultDate: inicio > hoje ? inicio : hoje,
            i18n: {
                previousMonth: 'Mês anterior',
                nextMonth: 'Mês seguinte',
                months: meses,
                weekdays: ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado'],
                weekdaysShort: ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb']
            },
            onDraw: function () {
                zona.querySelectorAll('.pika-day').forEach(function (dia) {
                    var a = dia.dataset.pikaYear, m = Number(dia.dataset.pikaMonth) + 1, d = dia.dataset.pikaDay;
                    var estado = 'disponível';
                    dia.disabled = true;
                    if (dia.parentNode.classList.contains('is-disabled')) {
                        estado = 'já passou';
                    } else if (semStock || esgotados.indexOf(dois(d) + '/' + dois(m) + '/' + a) !== -1) {
                        dia.classList.add('is-esgotado');
                        estado = 'esgotado';
                    } else if (escolhidos.indexOf(a + '-' + dois(m) + '-' + dois(d)) !== -1) {
                        dia.classList.add('is-escolhido');
                        estado = 'escolhido';
                    }
                    dia.title = d + ' de ' + meses[m - 1].toLowerCase() + ': ' + estado;
                    dia.setAttribute('aria-label', dia.title);
                });
            }
        });
        // O Pikaday só ouve o rato: com o teclado (detail 0) muda-se o mês aqui
        zona.addEventListener('click', function (e) {
            var seta = e.target.closest('.pika-prev, .pika-next');
            if (!seta || e.detail !== 0) return;
            var classe = seta.classList.contains('pika-next') ? '.pika-next' : '.pika-prev';
            if (seta.classList.contains('is-disabled')) return;
            if (classe === '.pika-next') calendario.nextMonth(); else calendario.prevMonth();
            zona.querySelector(classe).focus();
        });
    });

    // Tutorial do botão "Ajuda". O alvo é procurado ao carregar, por isso vale também depois de pesquisar
    document.querySelectorAll('[data-lia-ajuda]').forEach(function (botao) {
        var visita = null;
        botao.addEventListener('click', function () {
            if (typeof Shepherd === 'undefined') return;
            if (visita) visita.cancel();
            var alvo = document.querySelector(botao.dataset.alvo);
            var vazio = alvo && alvo.classList.contains('lia-vazio');
            visita = new Shepherd.Tour({
                defaultStepOptions: { scrollTo: { behavior: 'smooth', block: 'center' }, cancelIcon: { enabled: true }, classes: 'shepherd-theme-arrows' }
            });
            visita.addStep({
                title: botao.dataset.titulo,
                text: vazio ? botao.dataset.textoVazio : botao.dataset.texto,
                attachTo: { element: alvo, on: 'top' },
                buttons: [{ text: 'Terminar', action: visita.complete }]
            });
            visita.start();
        });
    });

    // Tutorial com vários passos: data-lia-visita tem uma lista de [título, texto, alvo]
    document.querySelectorAll('[data-lia-visita]').forEach(function (botao) {
        var visita = null;
        botao.addEventListener('click', function () {
            if (typeof Shepherd === 'undefined') return;
            if (visita) visita.cancel();
            var passos = JSON.parse(botao.dataset.liaVisita);
            visita = new Shepherd.Tour({
                defaultStepOptions: { scrollTo: { behavior: 'smooth', block: 'center' }, cancelIcon: { enabled: true }, classes: 'shepherd-theme-arrows' }
            });
            passos.forEach(function (passo, i) {
                var botoes = [];
                if (i > 0) botoes.push({ text: 'Anterior', action: visita.back });
                botoes.push(i < passos.length - 1 ? { text: 'Próximo', action: visita.next } : { text: 'Terminar', action: visita.complete });
                visita.addStep({ title: passo[0], text: passo[1], attachTo: { element: passo[2], on: 'top' }, buttons: botoes });
            });
            visita.start();
        });
    });

    // Datas do carrinho e total estimado. Numa reserva cíclica só contam os dias da semana escolhidos
    document.querySelectorAll('[data-lia-reserva]').forEach(function (form) {
        var inicio = form.querySelector('#start_date');
        var fim = form.querySelector('#end_date');
        var ciclica = form.querySelector('#ciclica');
        var dias = document.getElementById('summary-days');
        var total = document.getElementById('summary-total');
        var hoje = new Date().toISOString().split('T')[0];
        inicio.min = hoje;
        fim.min = hoje;

        function euros(valor) {
            return valor.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+,)/g, '.') + ' €';
        }
        function conta() {
            var valido = inicio.value && fim.value && inicio.value <= fim.value;
            if (valido && fim.min < inicio.value) fim.min = inicio.value;
            if (!total) return; // carrinho vazio: não há total
            var porDia = Number(total.dataset.dia);
            if (!valido) {
                dias.textContent = 'Escolhe as datas';
                total.textContent = euros(porDia);
                return;
            }
            var id = parseInt(ciclica.value || '1', 10);
            var n = 0;
            var ultimo = new Date(fim.value + 'T00:00:00Z');
            for (var dia = new Date(inicio.value + 'T00:00:00Z'); dia <= ultimo; dia.setUTCDate(dia.getUTCDate() + 1)) {
                if (id === 1 || dia.getUTCDay() === id - 2) n++;
            }
            dias.textContent = n;
            total.textContent = euros(porDia * n);
        }
        inicio.addEventListener('change', function () {
            if (!fim.value || fim.value < inicio.value) fim.value = inicio.value;
            conta();
        });
        fim.addEventListener('change', conta);
        ciclica.addEventListener('change', conta);
        // A frase do centro de custos não faz sentido no centro 1, que é o "Sem Centro de Custo"
        var centro = form.querySelector('#cost_center');
        var frase = document.getElementById('summary-cost-center');
        function mostraFrase() {
            if (centro && frase) frase.hidden = !centro.value || centro.value === '1';
        }
        if (centro) centro.addEventListener('change', mostraFrase);
        // Ao voltar atrás, o browser pode repor os campos sem avisar
        window.addEventListener('pageshow', function () { conta(); mostraFrase(); });
        conta();
        mostraFrase();
    });

    // Formulários que só podem seguir uma vez: um duplo clique não cria duas reservas
    document.querySelectorAll('[data-lia-uma-vez]').forEach(function (form) {
        var enviado = false;
        var bloqueados = [];
        var usado = null, texto = '';
        form.addEventListener('submit', function (e) {
            if (enviado) { e.preventDefault(); return; }
            enviado = true;
            var botaoUsado = e.submitter || document.activeElement;
            // Só depois de o pedido seguir, para o browser não ignorar o botão usado
            setTimeout(function () {
                bloqueados = Array.prototype.filter.call(form.elements, function (campo) { return campo.type === 'submit' && !campo.disabled; });
                bloqueados.forEach(function (botao) { botao.disabled = true; });
                // data-lia-a-enviar: o que o botão diz enquanto o pedido segue
                if (botaoUsado && botaoUsado.dataset.liaAEnviar) {
                    usado = botaoUsado;
                    texto = usado.textContent;
                    usado.textContent = usado.dataset.liaAEnviar;
                }
            }, 0);
        });
        // Ao voltar atrás no browser, os botões ficam outra vez ativos e com o texto normal
        window.addEventListener('pageshow', function () {
            enviado = false;
            bloqueados.forEach(function (botao) { botao.disabled = false; });
            bloqueados = [];
            if (usado) usado.textContent = texto;
            usado = null;
        });
    });

    // Editar perfil: a lista "Para poderes reservar" muda enquanto se escreve.
    // As regras vêm da classe PerfilReserva, a mesma que o carrinho usa
    document.querySelectorAll('[data-lia-perfil]').forEach(function (form) {
        var regras = JSON.parse(form.dataset.liaPerfil);
        var telemovel = new RegExp(regras.telemovel);

        function valor(nome) { return form.elements[nome].value.trim(); }
        function marca(id, feito, texto) {
            var passo = document.querySelector('#lia-perfil-passos [data-passo="' + id + '"]');
            passo.classList.toggle('is-feito', feito);
            passo.querySelector('.lia-perfil-estado').textContent = texto;
        }
        function acerta() {
            var temTipo = regras.tipos.indexOf(valor('tipo_user')) !== -1;
            var aluno = valor('tipo_user') === regras.aluno;
            var curso = !aluno || (valor('curso') !== '' && valor('n_aluno') !== '');
            var numero = telemovel.test(valor('phone'));
            marca('tipo', temTipo, temTipo ? 'Feito' : 'Falta');
            marca('curso', temTipo && curso, !temTipo ? 'Depende do tipo' : !aluno ? 'Opcional' : curso ? 'Feito' : 'Falta');
            marca('telemovel', numero, numero ? 'Feito' : 'Falta');
            form.querySelector('[data-lia-nota="aluno"]').hidden = !aluno;
            form.querySelector('[data-lia-nota="outro"]').hidden = !temTipo || aluno;
        }
        form.addEventListener('input', acerta);
        form.addEventListener('change', acerta);
        // Ao voltar atrás, o browser pode repor os campos sem avisar
        window.addEventListener('pageshow', acerta);
    });

    // Fotografia de perfil: mostra a imagem escolhida e avisa logo se a API não a vai aceitar
    document.querySelectorAll('[data-lia-fotografia]').forEach(function (zona) {
        var campo = zona.querySelector('input');
        var imagem = zona.querySelector('img');
        var icone = zona.querySelector('svg');
        var titulo = zona.querySelector('b');
        var ajuda = document.getElementById('image-ajuda');
        var erro = document.getElementById('image-nota');
        var textos = [titulo.textContent, ajuda.textContent];
        var endereco = null;

        function mostra() {
            var ficheiro = campo.files[0];
            var problema = '';
            if (ficheiro && campo.accept.split(',').indexOf(ficheiro.type) === -1) problema = 'A imagem deve ser JPEG, PNG ou WebP.';
            else if (ficheiro && ficheiro.size > Number(zona.dataset.max)) problema = 'A fotografia não pode ter mais de 5 MB.';
            if (problema) { campo.value = ''; ficheiro = null; }

            erro.textContent = problema;
            if (problema) campo.setAttribute('aria-invalid', 'true'); else campo.removeAttribute('aria-invalid');
            if (endereco) URL.revokeObjectURL(endereco);
            endereco = ficheiro ? URL.createObjectURL(ficheiro) : null;
            if (endereco) imagem.src = endereco; else imagem.removeAttribute('src');
            imagem.hidden = !ficheiro;
            icone.style.display = ficheiro ? 'none' : '';
            titulo.textContent = ficheiro ? 'Escolher outra imagem' : textos[0];
            ajuda.textContent = ficheiro ? ficheiro.name : textos[1];
        }
        campo.addEventListener('change', mostra);
        window.addEventListener('pageshow', function () { if (campo.files.length) mostra(); });
    });

    // Horários do técnico: os textos já estão na página, aqui só se escolhe o dia a mostrar
    document.querySelectorAll('[data-lia-horarios]').forEach(function (zona) {
        var botoes = zona.querySelectorAll('button[data-dia]:not(:disabled)');
        var paineis = zona.querySelectorAll('[data-painel]');

        function escolhe(botao) {
            var painel = zona.querySelector('[data-painel="' + botao.dataset.dia + '"]');
            if (!painel) {
                painel = zona.querySelector('[data-painel="sem"]');
                painel.querySelector('[data-titulo]').textContent = botao.dataset.nome;
            }
            paineis.forEach(function (p) { p.hidden = p !== painel; });
            botoes.forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.dia === botao.dataset.dia ? 'true' : 'false'); });
        }
        botoes.forEach(function (b) { b.addEventListener('click', function () { escolhe(b); }); });
    });

    // Formulários que pedem confirmação antes de seguir
    document.querySelectorAll('[data-lia-confirma]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (typeof Swal === 'undefined' || !Swal.fire) {
                if (window.confirm(form.dataset.liaConfirma)) form.submit();
                return;
            }
            Swal.fire({
                title: form.dataset.titulo,
                text: form.dataset.liaConfirma,
                showCancelButton: true,
                confirmButtonColor: '#a3231a',
                cancelButtonColor: '#555555',
                confirmButtonText: form.dataset.sim,
                cancelButtonText: 'Voltar'
            }).then(function (resposta) {
                if (resposta.value) form.submit();
            });
        });
    });
})();
