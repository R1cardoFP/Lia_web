// LIA Reservas: fotografias a passar e menus do topo
(function () {
    var parado = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var meses = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    function euros(valor) {
        return valor.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+,)/g, '.') + ' €';
    }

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
        // Com data-lia-a-enviar, o botão fica bloqueado e muda de texto enquanto o pedido segue
        var botao = form.querySelector('[data-lia-a-enviar]');
        var texto = botao && botao.textContent;

        function segue() {
            form.submit();
            if (!botao) return;
            botao.disabled = true;
            botao.textContent = botao.dataset.liaAEnviar;
        }
        window.addEventListener('pageshow', function () {
            if (!botao) return;
            botao.disabled = false;
            botao.textContent = texto;
        });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (botao && botao.disabled) return;
            if (typeof Swal === 'undefined' || !Swal.fire) {
                if (window.confirm(form.dataset.liaConfirma)) segue();
                return;
            }
            Swal.fire({
                title: form.dataset.titulo,
                text: form.dataset.liaConfirma,
                showCancelButton: true,
                confirmButtonColor: form.dataset.cor || '#a3231a',
                cancelButtonColor: '#555555',
                confirmButtonText: form.dataset.sim,
                cancelButtonText: 'Voltar'
            }).then(function (resposta) {
                if (resposta.value) segue();
            });
        });
    });

    // Espaço LIA: ajudas da sala, da reserva do posto e do calendário.
    // Os dados entram sempre com textContent
    function cria(nome, classe, texto) {
        var elemento = document.createElement(nome);
        if (classe) elemento.className = classe;
        if (texto !== undefined) elemento.textContent = texto;
        return elemento;
    }
    function listaDados(pares, classe) {
        var lista = cria('dl', classe || 'lia-dados');
        pares.forEach(function (par) {
            var linha = cria('div');
            linha.appendChild(cria('dt', '', par[0]));
            linha.appendChild(cria('dd', '', par[1]));
            lista.appendChild(linha);
        });
        return lista;
    }
    function troca(zona, elementos) {
        zona.textContent = '';
        elementos.forEach(function (elemento) { zona.appendChild(elemento); });
    }
    function tentarOutraVez(acao) {
        var botao = cria('button', 'lia-botao lia-botao-branco lia-tentar', 'Tentar outra vez');
        botao.type = 'button';
        botao.addEventListener('click', acao);
        return botao;
    }
    function dataPt(iso) { return iso.slice(0, 10).split('-').reverse().join('/'); }
    function problemaNasDatas(inicio, fim) {
        if (!inicio.value || !fim.value) return 'Escolhe a data de início e a data de fim.';
        if (inicio.value < inicio.dataset.hoje) return 'A data de início não pode ser anterior a hoje.';
        if (fim.value < inicio.value) return 'A data de fim não pode ser anterior à data de início.';
        return '';
    }
    // O "min" que vem na página é o dia de hoje em Lisboa. A data de fim acompanha a de início
    function ligaDatas(inicio, fim, muda) {
        var ultimas = '';
        inicio.dataset.hoje = inicio.min;
        function acerta() {
            fim.min = inicio.value > inicio.min ? inicio.value : inicio.min;
            ultimas = inicio.value + fim.value;
            muda();
        }
        inicio.addEventListener('change', function () {
            if (inicio.value >= inicio.min && fim.value < inicio.value) fim.value = inicio.value;
            acerta();
        });
        fim.addEventListener('change', acerta);
        // Ao voltar atrás, o browser pode repor os campos sem avisar, e entretanto pode haver reservas novas
        window.addEventListener('pageshow', function (e) {
            if (e.persisted || inicio.value + fim.value !== ultimas) acerta();
        });
        acerta();
    }

    // Sala do Espaço LIA: os postos e as datas mandam na sala 3D, nos botões e na ficha
    document.querySelectorAll('[data-lia-sala]').forEach(function (zona) {
        var base = zona.dataset.liaSala;
        var inicio = document.getElementById('sala-inicio');
        var fim = document.getElementById('sala-fim');
        var caixa = zona.querySelector('.lia-sala-caixa');
        var aviso = zona.querySelector('.lia-sala-aviso');
        var ficha = zona.querySelector('.lia-sala-ficha');
        var botoes = zona.querySelectorAll('[data-posto]');
        var zoom = zona.querySelectorAll('.lia-sala-zoom button');
        var nomes = { livre: 'Livre', ocupado: 'Ocupado', inativo: 'Inativo' };
        var cores = { livre: ' is-concluida', ocupado: ' is-recusada', inativo: '' };
        var postos = null; // número do posto: dados. null enquanto não se sabe
        var escolhido = null, sala = null, sem3d = false;
        var pedido = 0, pedidoFicha = 0, detalhes = {};

        function estado(n) {
            var posto = postos[n];
            return !posto ? 'inativo' : posto.ocupado ? 'ocupado' : 'livre';
        }
        function pinta() {
            var estados = {};
            botoes.forEach(function (b) {
                var n = Number(b.dataset.posto);
                if (postos) estados[n] = estado(n);
                b.classList.toggle('is-inativo', estados[n] === 'inativo');
                b.setAttribute('aria-pressed', n === escolhido ? 'true' : 'false');
                b.setAttribute('aria-label', 'Posto ' + n + (postos ? ', ' + nomes[estados[n]].toLowerCase() : ''));
            });
            if (postos && !sem3d) {
                if (sala) {
                    sala.mudarEstados(estados);
                    sala.escolher(escolhido);
                } else if (window.LiaSala) {
                    sala = new window.LiaSala(caixa, { estados: estados, escolhido: escolhido, aoEscolher: escolhe, aoFalhar: falha3d });
                } else {
                    falha3d();
                }
            }
            // Sem saber os estados, a sala apareceria toda como inativa
            caixa.classList.toggle('is-vazia', !postos);
        }
        function falha3d() {
            sem3d = true;
            caixa.classList.add('is-sem3d');
            zona.querySelector('.lia-sala-ajuda').hidden = true;
            aviso.textContent = 'O modelo 3D não abriu neste browser. Escolhe o posto nos botões abaixo.';
            aviso.hidden = false;
        }
        function escolhe(n) {
            escolhido = n;
            pinta();
            if (postos) abreFicha();
        }
        function ouNada(resposta) {
            return resposta.then(function (dados) { return dados; }, function () { return $.Deferred().resolve(null); });
        }
        function pedeDetalhe(n) {
            if (!detalhes[n]) {
                detalhes[n] = $.ajax({ type: 'post', url: base, dataType: 'json', data: { spaceID: n, _token: $('meta[name="csrf-token"]').attr('content') } });
                detalhes[n].fail(function () { delete detalhes[n]; });
            }
            return ouNada(detalhes[n]);
        }
        function equipamento(detalhe) {
            var titulo = cria('h2', 'lia-h2', 'Equipamento');
            if (!detalhe || !detalhe.space) return [titulo, cria('p', '', 'Não foi possível carregar o equipamento deste posto.')];
            var posto = detalhe.space, pares = [];
            if (posto.pc || posto.teclado || posto.rato) {
                pares = [['Computador', posto.pc], ['Teclado', posto.teclado], ['Rato', posto.rato]].map(function (par) {
                    return [par[0], par[1] || 'Não indicado'];
                });
            }
            (detalhe.itens || []).forEach(function (item) { pares.push([item.description || 'Equipamento', item.lia_code || 'Sem código']); });
            return [titulo, pares.length ? listaDados(pares) : cria('p', '', 'Este posto ainda não tem equipamento registado.')];
        }
        function abreFicha() {
            var n = escolhido, este = ++pedidoFicha;
            var de = inicio.value, ate = fim.value;
            if (!n) {
                ficha.removeAttribute('aria-busy');
                troca(ficha, [cria('p', '', 'Ainda não há postos em utilização.')]);
                return;
            }
            var qual = estado(n), posto = postos[n];
            var topo = cria('div', 'lia-sala-titulo');
            topo.appendChild(cria('h2', 'lia-h2', 'Posto ' + n));
            topo.appendChild(cria('span', 'lia-estado' + cores[qual], nomes[qual]));
            if (qual === 'inativo') {
                ficha.removeAttribute('aria-busy');
                troca(ficha, [topo, cria('p', '', 'Este posto não está em utilização.')]);
                return;
            }
            ficha.setAttribute('aria-busy', 'true');
            var reservas = qual === 'ocupado' ? ouNada($.ajax({ url: base + '/reservas', dataType: 'json', data: { id: n } })) : null;
            $.when(pedeDetalhe(n), reservas).done(function (detalhe, lista) {
                if (este !== pedidoFicha) return; // já se escolheu outro posto ou outras datas
                var partes = [topo];
                var dados = [['Custo', euros(Number(posto.cost) || 0) + ' por dia']];
                if (posto.description) dados.push(['Descrição', posto.description]);
                if (qual === 'livre') {
                    dados.unshift(['Período', de === ate ? dataPt(de) : (de.slice(0, 4) === ate.slice(0, 4) ? dataPt(de).slice(0, 5) : dataPt(de)) + ' a ' + dataPt(ate)]);
                } else {
                    var nestas = (lista || []).filter(function (r) { return r.start.slice(0, 10) <= ate && r.end.slice(0, 10) >= de; });
                    nestas.sort(function (a, b) { return a.start < b.start ? -1 : 1; });
                    nestas.forEach(function (r) {
                        partes.push(listaDados([['Bolseiro', r.bolseiro], ['Período', dataPt(r.start) + ' a ' + dataPt(r.end)]]));
                    });
                    if (!nestas.length) partes.push(cria('p', '', 'Não foi possível ver quem usa o posto nestas datas.'));
                }
                partes.push(listaDados(dados));
                partes = partes.concat(equipamento(detalhe));
                if (qual === 'livre') {
                    var ligacao = cria('a', 'lia-botao lia-botao-cheio', 'Reservar posto');
                    ligacao.href = base + '/reserve?' + $.param({ spaceID: n, start_date: de, end_date: ate });
                    partes.push(ligacao);
                } else {
                    partes.push(cria('p', '', 'Este posto está ocupado nestas datas. Escolhe outro posto ou muda as datas.'));
                }
                ficha.removeAttribute('aria-busy');
                troca(ficha, partes);
            });
        }
        function semPostos(partes) {
            postos = null;
            pedidoFicha++;
            ficha.removeAttribute('aria-busy');
            pinta();
            troca(ficha, partes);
        }
        function atualiza() {
            var este = ++pedido;
            var problema = problemaNasDatas(inicio, fim);
            if (problema) { semPostos([cria('p', '', problema)]); return; }
            ficha.setAttribute('aria-busy', 'true');
            $.ajax({ url: base + '/postos', dataType: 'json', data: { start_date: inicio.value, end_date: fim.value } }).done(function (lista) {
                if (este !== pedido) return;
                postos = {};
                lista.forEach(function (posto) { postos[posto.space_code] = posto; });
                if (!escolhido) {
                    var primeiro = lista.filter(function (posto) { return !posto.ocupado; })[0] || lista[0];
                    escolhido = primeiro ? Number(primeiro.space_code) : null;
                }
                pinta();
                abreFicha();
            }).fail(function () {
                if (este !== pedido) return;
                semPostos([cria('p', '', 'Não foi possível ver os postos nestas datas.'), tentarOutraVez(atualiza)]);
            });
        }
        botoes.forEach(function (b) { b.addEventListener('click', function () { escolhe(Number(b.dataset.posto)); }); });
        zoom[0].addEventListener('click', function () { if (sala) sala.aproximar(); });
        zoom[1].addEventListener('click', function () { if (sala) sala.afastar(); });
        ligaDatas(inicio, fim, atualiza);
    });

    // Reservar posto: conta os dias, avisa se está ocupado e pede um utilizador ou um email
    document.querySelectorAll('[data-lia-posto]').forEach(function (form) {
        var inicio = form.elements.start_date, fim = form.elements.end_date;
        var pessoa = form.elements.occupant_id, email = form.elements.occupant_email;
        var aviso = document.getElementById('lia-posto-aviso');
        var estado = document.getElementById('lia-posto-estado');
        var dias = document.getElementById('lia-posto-dias');
        var pedido = 0;

        function mostra(texto, cor, problema) {
            estado.textContent = texto;
            estado.className = 'lia-estado' + cor;
            aviso.textContent = problema;
            aviso.hidden = !problema;
        }
        function verifica() {
            var este = ++pedido;
            var problema = problemaNasDatas(inicio, fim);
            fim.setCustomValidity('');
            dias.textContent = problema ? '—' : Math.round((Date.parse(fim.value) - Date.parse(inicio.value)) / 86400000) + 1;
            if (problema) { mostra('Escolhe as datas', '', problema); return; }
            mostra('A verificar…', '', '');
            $.ajax({
                type: 'post',
                url: form.dataset.disponibilidade,
                dataType: 'json',
                data: { spaceID: form.dataset.liaPosto, start_date: inicio.value, end_date: fim.value, _token: form.elements._token.value }
            }).done(function (resposta) {
                if (este !== pedido) return;
                if (resposta.available) { mostra('Livre', ' is-concluida', ''); return; }
                var texto = 'Este posto está ocupado nestas datas. Escolhe outras datas ou outro posto.';
                fim.setCustomValidity(texto);
                mostra('Ocupado', ' is-recusada', texto);
            }).fail(function () {
                // Não bloqueia: ao enviar, a API volta a confirmar
                if (este === pedido) mostra('Por confirmar', ' is-pendente', 'Não foi possível confirmar se o posto está livre nestas datas.');
            });
        }
        function quem() {
            var falta = !(pessoa && pessoa.value) && !email.value.trim();
            (pessoa || email).setCustomValidity(falta ? (pessoa ? 'Escolhe um utilizador da lista ou escreve um email.' : 'Escreve um email.') : '');
        }
        form.addEventListener('input', quem);
        form.addEventListener('change', quem);
        window.addEventListener('pageshow', quem);
        quem();
        ligaDatas(inicio, fim, verifica);
    });

    // Calendário dos postos: uma linha por posto e uma coluna por dia
    document.querySelectorAll('[data-lia-agenda]').forEach(function (zona) {
        var base = zona.dataset.liaAgenda, hoje = zona.dataset.hoje;
        var ano = Number(hoje.slice(0, 4)), mes = Number(hoje.slice(5, 7)) - 1;
        var dia = document.getElementById('data-disponibilidade');
        var noDia = document.getElementById('postos-disponibilidade');
        var titulo = document.getElementById('agenda-mes');
        var caixa = zona.querySelector('.lia-agenda-caixa');
        var ficha = zona.querySelector('.lia-agenda-ficha');
        var ativos = [], reservas = null, escolhida = null, pedido = 0;

        function pedePostos() {
            var este = ++pedido;
            if (!dia.value) { troca(noDia, [cria('p', '', 'Escolhe um dia.')]); }
            return $.ajax({ url: base + '/postos', dataType: 'json', data: { date: dia.value || hoje } }).done(function (lista) {
                ativos = lista.map(function (posto) { return Number(posto.space_code); });
                if (este !== pedido || !dia.value) return;
                troca(noDia, lista.length ? lista.map(function (posto) {
                    var etiqueta = cria('span', posto.ocupado ? 'is-ocupado' : '');
                    etiqueta.appendChild(cria('b', '', 'Posto ' + posto.space_code));
                    etiqueta.appendChild(document.createTextNode(' ' + (posto.ocupado ? 'Ocupado' : 'Livre')));
                    return etiqueta;
                }) : [cria('p', '', 'Ainda não há postos em utilização.')]);
            }).fail(function () {
                if (este === pedido) troca(noDia, [cria('p', '', 'Não foi possível ver os postos neste dia.'), tentarOutraVez(pedePostos)]);
            });
        }
        function mostraFicha() {
            ficha.hidden = false;
            if (!escolhida) { troca(ficha, [cria('p', '', 'Não há reservas neste mês.')]); return; }
            var topo = cria('div', 'lia-ficha-titulo');
            topo.appendChild(cria('h2', 'lia-h2', 'Posto ' + escolhida.posto));
            topo.appendChild(cria('span', 'lia-estado is-recusada', 'Ocupado'));
            troca(ficha, [topo, listaDados([
                ['Motivo', escolhida.title], ['Início', dataPt(escolhida.start)], ['Fim', dataPt(escolhida.end)],
                ['Bolseiro', escolhida.bolseiro], ['Email', escolhida.email || '—']
            ], 'lia-pares')]);
        }
        function linha(nome, classe) {
            var l = cria('div', 'lia-agenda-linha ' + classe);
            l.appendChild(cria('span', 'lia-agenda-nome', nome));
            l.trilho = l.appendChild(cria('div', 'lia-agenda-trilho'));
            return l;
        }
        function barra(r, a, z) {
            // O último dia também conta. O que passa do mês é cortado na ponta
            var b = cria('button', 'lia-agenda-barra', r.title);
            b.type = 'button';
            b.classList.toggle('is-antes', r.start < a);
            b.classList.toggle('is-depois', r.end > z);
            b.style.gridColumn = (r.start < a ? 1 : Number(r.start.slice(8))) + ' / ' + ((r.end > z ? Number(z.slice(8)) : Number(r.end.slice(8))) + 1);
            b.title = r.title;
            b.setAttribute('aria-label', 'Posto ' + r.posto + ', ocupado de ' + dataPt(r.start) + ' a ' + dataPt(r.end) + ': ' + r.title);
            b.setAttribute('aria-pressed', r === escolhida ? 'true' : 'false');
            b.addEventListener('click', function () {
                escolhida = r;
                caixa.querySelectorAll('.lia-agenda-barra').forEach(function (outra) { outra.setAttribute('aria-pressed', outra === b ? 'true' : 'false'); });
                mostraFicha();
            });
            return b;
        }
        function desenha() {
            titulo.textContent = meses[mes] + ' ' + ano;
            if (!reservas) return;
            var total = new Date(Date.UTC(ano, mes + 1, 0)).getUTCDate();
            var prefixo = ano + '-' + String(mes + 1).padStart(2, '0') + '-';
            var a = prefixo + '01', z = prefixo + total;
            var doMes = reservas.filter(function (r) { return r.start <= z && r.end >= a; });
            if (doMes.indexOf(escolhida) === -1) escolhida = doMes[0] || null;

            var grelha = cria('div', 'lia-agenda-grelha');
            grelha.style.setProperty('--dias', total);
            var cabeca = linha('Posto', 'lia-agenda-cabeca');
            cabeca.setAttribute('aria-hidden', 'true'); // cada reserva já diz as datas
            for (var d = 1; d <= total; d++) {
                var semana = new Date(Date.UTC(ano, mes, d)).getUTCDay();
                var coluna = cria('span', semana % 6 === 0 ? 'is-fim-semana' : '', 'DSTQQSS'[semana]);
                coluna.appendChild(cria('b', prefixo + String(d).padStart(2, '0') === hoje ? 'is-hoje' : '', d));
                cabeca.trilho.appendChild(coluna);
            }
            grelha.appendChild(cabeca);

            // Um posto inativo só tem linha própria se tiver reservas neste mês
            var numeros = [1, 2, 3, 4, 5, 6, 7, 8].concat(ativos, doMes.map(function (r) { return r.posto; }));
            numeros = numeros.filter(function (n, i) { return numeros.indexOf(n) === i; }).sort(function (x, y) { return x - y; });
            var outros = [];
            numeros.forEach(function (n) {
                var ativo = ativos.indexOf(n) !== -1;
                var destas = doMes.filter(function (r) { return r.posto === n; });
                if (!ativo && !destas.length) { outros.push(n); return; }
                var l = linha('Posto ' + n, ativo ? '' : 'is-inativo');
                if (!ativo) l.firstChild.appendChild(cria('small', '', 'Inativo'));
                if (!destas.length) l.trilho.appendChild(cria('span', 'lia-so-leitor', 'Livre todo o mês'));
                destas.forEach(function (r) { l.trilho.appendChild(barra(r, a, z)); });
                grelha.appendChild(l);
            });
            if (outros.length) {
                var resto = linha('Outros', 'is-inativo');
                resto.trilho.appendChild(cria('span', 'lia-agenda-texto', outros.length === 1
                    ? 'O posto ' + outros[0] + ' não está em utilização'
                    : 'Os postos ' + outros.slice(0, -1).join(', ') + ' e ' + outros[outros.length - 1] + ' não estão em utilização'));
                grelha.appendChild(resto);
            }
            troca(caixa, [grelha]);
            mostraFicha();
        }
        function carrega() {
            desenha();
            $.when(pedePostos(), $.ajax({ url: base + '/reservas', dataType: 'json' })).done(function (_, resposta) {
                reservas = resposta[0].filter(function (r) { return r.space_code && r.start && r.end; }).map(function (r) {
                    return { posto: Number(r.space_code), title: r.title, start: r.start.slice(0, 10), end: r.end.slice(0, 10), bolseiro: r.bolseiro, email: r.email };
                }).sort(function (x, y) { return x.start < y.start ? -1 : x.start > y.start ? 1 : 0; });
                desenha();
            }).fail(function () {
                troca(caixa, [cria('p', '', 'Não foi possível carregar as reservas.'), tentarOutraVez(carrega)]);
            });
        }
        dia.addEventListener('change', pedePostos);
        zona.querySelectorAll('[data-mes]').forEach(function (b) {
            b.addEventListener('click', function () {
                var t = ano * 12 + mes + Number(b.dataset.mes);
                ano = Math.floor(t / 12);
                mes = t % 12;
                desenha();
            });
        });
        carrega();
    });
})();
