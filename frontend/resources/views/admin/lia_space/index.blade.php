@extends('adminlte::page')

@section('title', 'Espaço LIA')

@section('content')
<main class="lia-admin-space"
      data-posts-url="{{ url('/lia-space/postos') }}"
      data-details-url="{{ url('/admin/lia-space') }}"
      data-bolseiro-url-template="{{ url('/admin/lia-space/bolseiro/__POST_ID__') }}"
      data-create-url-template="{{ url('/admin/lia-space/create/__POST_ID__') }}"
      data-edit-url-template="{{ url('/admin/lia-space/__POST_ID__/edit') }}"
      data-assign-url-template="{{ url('/admin/lia-space/__POST_ID__/reserve') }}"
      data-assignment-edit-url-template="{{ url('/admin/lia-space/__POST_ID__/editbolseiro') }}"
      data-delete-url-template="{{ url('/admin/lia-space/__POST_ID__') }}">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li aria-current="page">Espaço LIA</li>
    </ol>
    <header class="lia-admin-equipment-heading lia-admin-space-heading">
        <h1>Espaço LIA</h1>
        <a href="{{ route('space.reservas') }}" class="btn lia-btn-neutro">Reservas de postos</a>
    </header>

    <div class="lia-admin-space-layout">
        <section class="lia-admin-space-map" aria-label="Mapa dos postos">
            <div class="lia-sala-caixa lia-admin-space-canvas">
                <canvas role="img" aria-label="Modelo 3D do Espaço LIA com os oito postos de trabalho"></canvas>
                <p class="lia-sala-aviso lia-admin-space-map-alert" role="status" hidden></p>
                <div class="lia-sala-zoom" aria-label="Controlos de zoom">
                    <button type="button" aria-label="Aproximar">+</button>
                    <button type="button" aria-label="Afastar">−</button>
                </div>
            </div>

            <div class="lia-admin-space-map-controls">
                <div class="lia-sala-postos lia-admin-space-post-buttons" role="group" aria-label="Escolher posto">
                    @for ($number = 1; $number <= 8; $number++)
                        <button type="button" data-posto="{{ $number }}" aria-label="Posto {{ $number }}" aria-pressed="false" disabled>{{ $number }}</button>
                    @endfor
                </div>
                <div class="lia-admin-space-legend" aria-label="Legenda">
                    <span><i class="is-livre"></i>Livre</span>
                    <span><i class="is-ocupado"></i>Ocupado</span>
                    <span><i class="is-inativo"></i>Inativo</span>
                    <span><i class="is-escolhido"></i>Escolhido</span>
                </div>
            </div>
            <p class="lia-admin-space-help">Arrasta para rodar a sala. Clica num posto ou no respetivo número para ver os detalhes.</p>
            <p id="lia-space-map-error" class="lia-admin-space-error" role="status" hidden></p>
            <button type="button" id="lia-space-retry" class="btn lia-btn-neutro" hidden>Tentar novamente</button>
        </section>

        <aside class="lia-admin-space-panel" aria-live="polite" aria-label="Detalhes do posto">
            <div id="lia-space-empty" class="lia-admin-space-empty">
                <p>Escolhe um posto para ver os detalhes.</p>
            </div>
            <section id="lia-space-active" class="lia-admin-space-card" hidden>
                <header class="lia-admin-space-card-heading">
                    <h2 id="lia-space-title"></h2>
                    <span id="lia-space-status" class="lia-admin-space-status"></span>
                </header>

                <dl class="lia-admin-space-data">
                    <div><dt>Bolseiro</dt><dd id="lia-space-bolseiro"></dd></div>
                    <div><dt>Período</dt><dd id="lia-space-period"></dd></div>
                    <div><dt>Custo</dt><dd id="lia-space-cost"></dd></div>
                    <div><dt>Código LIA</dt><dd id="lia-space-code"></dd></div>
                    <div><dt>Descrição</dt><dd id="lia-space-description"></dd></div>
                </dl>

                <section class="lia-admin-space-equipment">
                    <h3>Equipamento</h3>
                    <ul id="lia-space-equipment-list"></ul>
                    <button type="button" class="btn btn-link p-0" data-toggle="modal" data-target="#modalEquipamentos">Ver equipamento numa janela</button>
                </section>

                <details class="lia-admin-space-computer-details">
                    <summary>Detalhes do computador</summary>
                    <dl class="lia-admin-space-data">
                        <div><dt>Computador</dt><dd id="lia-space-pc"></dd></div>
                        <div><dt>Teclado</dt><dd id="lia-space-keyboard"></dd></div>
                        <div><dt>Rato</dt><dd id="lia-space-mouse"></dd></div>
                    </dl>
                    <button type="button" class="btn btn-link p-0" data-toggle="modal" data-target="#modalSpecs">Abrir detalhes numa janela</button>
                </details>

                <div class="lia-admin-space-actions">
                    <a id="lia-space-assignment" class="btn lia-btn-principal lia-admin-space-assignment" href="#"></a>
                    <div>
                        <a id="lia-space-edit" class="btn lia-btn-editar" href="#">Editar posto</a>
                        <button type="button" id="lia-space-delete" class="btn lia-btn-perigo">Apagar</button>
                    </div>
                </div>
            </section>

            <section id="lia-space-inactive" class="lia-admin-space-card" hidden>
                <header class="lia-admin-space-card-heading">
                    <h2 id="lia-space-inactive-title"></h2>
                    <span class="lia-admin-space-status is-inactive">Inativo</span>
                </header>
                <p>Este posto não está em utilização.</p>
                <a id="lia-space-create" class="btn lia-btn-principal" href="#">Criar posto</a>
            </section>

            <p id="lia-space-details-error" class="lia-admin-space-error" role="alert" hidden></p>
        </aside>
    </div>

    <div class="modal fade lia-admin-space-modal" id="modalSpecs" tabindex="-1" role="dialog" aria-labelledby="lia-space-modal-specs-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title" id="lia-space-modal-specs-title">Detalhes do computador do posto</h2>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Fechar">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <dl class="lia-admin-space-data">
                        <div><dt>Computador</dt><dd id="pc"></dd></div>
                        <div><dt>Teclado</dt><dd id="teclado"></dd></div>
                        <div><dt>Rato</dt><dd id="rato"></dd></div>
                    </dl>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade lia-admin-space-modal" id="modalEquipamentos" tabindex="-1" role="dialog" aria-labelledby="lia-space-modal-equipment-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title" id="lia-space-modal-equipment-title">Equipamento do posto</h2>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Fechar">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <ul id="itens" class="lia-admin-space-equipment-list"></ul>
                </div>
            </div>
        </div>
    </div>
</main>

<script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/three@0.128/examples/js/controls/OrbitControls.js"></script>
<script src="{{ url('/js/lia-sala.js') }}"></script>
<script>
    (function () {
        var zone = document.querySelector('.lia-admin-space');
        var canvasBox = zone.querySelector('.lia-sala-caixa');
        var canvas = canvasBox.querySelector('canvas');
        var mapAlert = zone.querySelector('.lia-sala-aviso');
        var mapError = document.getElementById('lia-space-map-error');
        var retryButton = document.getElementById('lia-space-retry');
        var postButtons = Array.prototype.slice.call(zone.querySelectorAll('[data-posto]'));
        var csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        var selectedPost = null;
        var postsByCode = {};
        var sala = null;
        var requestNumber = 0;
        var statusUrl = zone.dataset.postsUrl;
        var detailsUrl = zone.dataset.detailsUrl;

        function endpoint(template, postCode) {
            return template.replace('__POST_ID__', encodeURIComponent(String(postCode)));
        }

        function jsonRequest(url, options) {
            return fetch(url, options).then(function (response) {
                return response.json().catch(function () {
                    throw new Error('O servidor devolveu uma resposta inválida.');
                }).then(function (data) {
                    if (!response.ok) {
                        throw new Error(data.message || 'Não foi possível concluir o pedido.');
                    }
                    return data;
                });
            });
        }

        function showMapError(message) {
            mapError.textContent = message;
            mapError.hidden = false;
        }

        function clearDetails() {
            document.getElementById('lia-space-active').hidden = true;
            document.getElementById('lia-space-inactive').hidden = true;
            document.getElementById('lia-space-empty').hidden = true;
            document.getElementById('lia-space-details-error').hidden = true;
        }

        function appendEquipment(item, list) {
            var row = document.createElement('li');
            var name = document.createElement('span');
            var code = document.createElement('strong');
            name.textContent = item.description || 'Equipamento';
            code.textContent = item.lia_code || 'Sem código';
            row.appendChild(name);
            row.appendChild(code);
            list.appendChild(row);
        }

        function formatDate(value) {
            var match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
            return match ? match[3] + '/' + match[2] + '/' + match[1] : (value || '—');
        }

        function showInactive(postCode) {
            clearDetails();
            var inactive = document.getElementById('lia-space-inactive');
            document.getElementById('lia-space-inactive-title').textContent = 'Posto ' + postCode;
            document.getElementById('lia-space-create').href = endpoint(zone.dataset.createUrlTemplate, postCode);
            inactive.hidden = false;
        }

        function showActive(postCode, detail, reservation) {
            clearDetails();
            var space = detail.space;
            var active = document.getElementById('lia-space-active');
            var occupied = Boolean(postsByCode[postCode] && postsByCode[postCode].ocupado);
            document.getElementById('lia-space-title').textContent = 'Posto ' + postCode;

            var status = document.getElementById('lia-space-status');
            status.textContent = occupied ? 'Ocupado' : 'Livre';
            status.className = 'lia-admin-space-status ' + (occupied ? 'is-occupied' : 'is-free');

            var currentReservation = reservation && Array.isArray(reservation.bolseiro) ? reservation.bolseiro[0] : null;
            document.getElementById('lia-space-bolseiro').textContent = currentReservation
                ? (currentReservation.bolseiro || 'Sem bolseiro atribuído.')
                : 'Sem bolseiro atribuído.';
            document.getElementById('lia-space-period').textContent = currentReservation
                ? formatDate(currentReservation.data_inicio) + ' a ' + formatDate(currentReservation.data_fim)
                : '—';
            document.getElementById('lia-space-cost').textContent = new Intl.NumberFormat('pt-PT', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            }).format(Number(space.cost) || 0) + ' € / dia';
            document.getElementById('lia-space-code').textContent = space.lia_code || '—';
            document.getElementById('lia-space-description').textContent = space.description || 'Sem descrição';
            document.getElementById('lia-space-pc').textContent = space.pc || 'Não indicado';
            document.getElementById('lia-space-keyboard').textContent = space.teclado || 'Não indicado';
            document.getElementById('lia-space-mouse').textContent = space.rato || 'Não indicado';
            document.getElementById('pc').textContent = space.pc || 'Não indicado';
            document.getElementById('teclado').textContent = space.teclado || 'Não indicado';
            document.getElementById('rato').textContent = space.rato || 'Não indicado';

            var equipmentList = document.getElementById('lia-space-equipment-list');
            var modalEquipmentList = document.getElementById('itens');
            [equipmentList, modalEquipmentList].forEach(function (list) {
                while (list.firstChild) {
                    list.removeChild(list.firstChild);
                }
            });
            if (Array.isArray(detail.itens) && detail.itens.length) {
                detail.itens.forEach(function (item) {
                    appendEquipment(item, equipmentList);
                    appendEquipment(item, modalEquipmentList);
                });
            } else {
                appendEquipment({ description: 'Sem equipamentos associados.', lia_code: '' }, equipmentList);
                appendEquipment({ description: 'Sem equipamentos associados.', lia_code: '' }, modalEquipmentList);
            }

            var assignment = document.getElementById('lia-space-assignment');
            assignment.href = currentReservation
                ? endpoint(zone.dataset.assignmentEditUrlTemplate, postCode)
                : endpoint(zone.dataset.assignUrlTemplate, postCode);
            assignment.textContent = currentReservation ? 'Editar atribuição' : 'Atribuir posto';
            assignment.classList.toggle('lia-btn-editar', Boolean(currentReservation));
            assignment.classList.toggle('lia-btn-principal', !currentReservation);
            document.getElementById('lia-space-edit').href = endpoint(zone.dataset.editUrlTemplate, postCode);
            active.hidden = false;
        }

        function selectPost(postCode) {
            selectedPost = Number(postCode);
            if (sala) {
                sala.escolher(selectedPost);
            }
            postButtons.forEach(function (button) {
                var selected = Number(button.dataset.posto) === selectedPost;
                button.setAttribute('aria-pressed', selected ? 'true' : 'false');
                button.classList.toggle('is-selected', selected);
            });

            var post = postsByCode[selectedPost];
            if (!post) {
                showInactive(selectedPost);
                return;
            }

            var thisRequest = ++requestNumber;
            clearDetails();
            var detailsError = document.getElementById('lia-space-details-error');
            detailsError.textContent = 'A carregar os detalhes do posto…';
            detailsError.hidden = false;
            Promise.all([
                jsonRequest(endpoint(zone.dataset.bolseiroUrlTemplate, selectedPost)),
                jsonRequest(detailsUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ spaceID: selectedPost })
                })
            ]).then(function (results) {
                if (thisRequest !== requestNumber || selectedPost !== Number(postCode)) {
                    return;
                }
                if (!results[1].space) {
                    showInactive(selectedPost);
                    return;
                }
                showActive(selectedPost, results[1], results[0]);
            }).catch(function (error) {
                if (thisRequest !== requestNumber) {
                    return;
                }
                detailsError.textContent = 'Não foi possível carregar os detalhes do posto. ' + error.message;
                detailsError.hidden = false;
            });
        }

        function loadPosts() {
            mapError.hidden = true;
            retryButton.hidden = true;
            postButtons.forEach(function (button) {
                button.disabled = true;
            });

            jsonRequest(statusUrl, { headers: { 'Accept': 'application/json' } }).then(function (posts) {
                if (!Array.isArray(posts)) {
                    throw new Error('A lista de postos devolvida pelo servidor não é válida.');
                }

                postsByCode = {};
                var states = {};
                var validPosts = [];
                posts.forEach(function (post) {
                    var code = Number(post.space_code);
                    if (!Number.isInteger(code) || code < 1 || code > 8) {
                        return;
                    }
                    postsByCode[code] = post;
                    states[code] = post.ocupado ? 'ocupado' : 'livre';
                    validPosts.push(post);
                });

                postButtons.forEach(function (button) {
                    var post = postsByCode[Number(button.dataset.posto)];
                    button.classList.toggle('is-inactive', !post);
                    button.classList.toggle('is-occupied', Boolean(post && post.ocupado));
                    button.classList.toggle('is-free', Boolean(post && !post.ocupado));
                    button.disabled = false;
                });

                if (window.LiaSala) {
                    sala = new window.LiaSala(canvasBox, {
                        estados: states,
                        aoEscolher: selectPost,
                        aoFalhar: function () {
                            sala = null;
                            canvasBox.classList.add('is-sem3d');
                            mapAlert.textContent = 'O modelo 3D não abriu neste browser. Escolhe o posto nos botões.';
                            mapAlert.hidden = false;
                        }
                    });
                    if (canvasBox.classList.contains('is-sem3d')) {
                        sala = null;
                    }
                } else {
                    canvasBox.classList.add('is-sem3d');
                    mapAlert.textContent = 'O modelo 3D não está disponível. Escolhe o posto nos botões.';
                    mapAlert.hidden = false;
                }

                var firstPost = validPosts.find(function (post) { return Boolean(post.ocupado); }) || validPosts[0];
                selectPost(firstPost ? Number(firstPost.space_code) : 1);
            }).catch(function (error) {
                showMapError('Não foi possível carregar os postos. ' + error.message);
                retryButton.hidden = false;
            });
        }

        zone.querySelectorAll('.lia-sala-zoom button')[0].addEventListener('click', function () {
            if (sala) {
                sala.aproximar();
            }
        });
        zone.querySelectorAll('.lia-sala-zoom button')[1].addEventListener('click', function () {
            if (sala) {
                sala.afastar();
            }
        });
        postButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                selectPost(button.dataset.posto);
            });
        });
        document.getElementById('lia-space-delete').addEventListener('click', function () {
            var postCode = selectedPost;
            Swal.fire({
                title: 'Apagar posto ' + postCode + '?',
                text: 'Esta ação não pode ser anulada.',
                showCancelButton: true,
                confirmButtonText: 'Apagar posto',
                cancelButtonText: 'Cancelar',
                customClass: { confirmButton: 'lia-btn-perigo' }
            }).then(function (result) {
                if (!result.value) {
                    return;
                }
                fetch(endpoint(zone.dataset.deleteUrlTemplate, postCode), {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    }
                }).then(function (response) {
                    if (!response.ok) {
                        throw new Error('Não foi possível apagar o posto.');
                    }
                    window.location.reload();
                }).catch(function (error) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Não foi possível apagar o posto',
                        text: error.message
                    });
                });
            });
        });
        retryButton.addEventListener('click', loadPosts);
        loadPosts();
    }());
</script>
@endsection
