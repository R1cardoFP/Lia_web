@extends('index')

@section('content')
@php
    $cartKits = session()->get('reserve.kits', []);
    $cartItems = session()->get('reserve.items', []);
    $isEmptyCart = empty($cartKits) && empty($cartItems);

    $dailySubtotal = 0;
    foreach ($cartKits as $kitData) {
        $dailySubtotal += ((float) ($kitData['price_day'] ?? 0)) * ((int) ($kitData['quantity'] ?? 1));
    }
    foreach ($cartItems as $itemData) {
        $dailySubtotal += ((float) ($itemData['price_day'] ?? $itemData['price'] ?? 0)) * ((int) ($itemData['quantity'] ?? 1));
    }

    $selectedStart = old('start_date', session('reserve.start_date'));
    $selectedEnd = old('end_date', session('reserve.end_date'));
    $selectedCiclica = (int) old('ciclica_id', session('reserve.ciclica_id', 1));
    $selectedCostCenter = (int) old('cost_center_id', session('reserve.cost_center_id', 1));
    $selectedDescription = old('description', session('reserve.description'));
@endphp

<link href="{{ url('/css/custom.css') }}" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/shepherd.js/dist/css/shepherd.css">

<div class="page-title">
    <nav class="breadcrumbs">
        <div class="container d-flex justify-content-between align-items-center">
            <ol class="d-flex mb-0">
                <li><a href="{{ url('/') }}"><i class="bi bi-house"></i></a></li>
                <li><a class="current" href="#">Carrinho de Reserva</a></li>
            </ol>
            <div class="d-flex align-items-center" style="gap: 8px;">
                <a href="{{ route('download.pdf') }}" class="btn btn-sm btn-outline-secondary">
                    Manual PDF <i class="bi bi-download ml-1"></i>
                </a>
                <button id="start-reservation-tutorial" type="button" class="btn btn-sm btn-info">Ajuda</button>
            </div>
        </div>
    </nav>
</div>

<div class="py-4">
    <div class="row">
        {{-- COLUNA ESQUERDA: LISTA DE EQUIPAMENTOS NO CARRINHO --}}
        <div class="col-lg-7 mb-4">
            <div class="card card-dark card-outline h-100" id="reservation-cart">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 font-weight-bold">Equipamentos Selecionados</h5>
                    @if (!$isEmptyCart)
                        <form id="cancelForm" action="{{ route('reserve.cancel') }}" method="post" class="m-0">
                            @csrf
                            <button type="button" class="btn btn-outline-danger btn-sm" onclick="cancelReservation()">
                                <i class="bi bi-trash"></i> Esvaziar
                            </button>
                        </form>
                    @endif
                </div>

                <div class="card-body">
                    @if ($isEmptyCart)
                        <div class="text-center py-5">
                            <i class="bi bi-cart3 text-muted" style="font-size: 3rem;"></i>
                            <h5 class="mt-3 font-weight-bold text-dark">O seu carrinho está vazio</h5>
                            <p class="text-muted mb-4">
                                Adicione kits ou equipamentos pelo catálogo. Defina aqui as datas e os restantes dados da reserva; também pode guardar as datas para filtrar a disponibilidade.
                            </p>
                            <div class="d-flex justify-content-center flex-wrap" style="gap: 10px;">
                                <a href="{{ url('/kits') }}" class="btn btn-dark">Explorar Kits</a>
                                <a href="{{ route('catalogo') }}" class="btn btn-outline-dark">Ver Categorias de Itens</a>
                            </div>
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Equipamento</th>
                                        <th class="text-nowrap">Preço / dia</th>
                                        <th class="text-center" style="width: 140px;">Quantidade</th>
                                        <th class="text-right" style="width: 50px;"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($cartKits as $kitId => $kitData)
                                        <tr>
                                            <td class="align-middle">
                                                <span class="badge badge-dark mr-1">Kit</span>
                                                <a href="{{ url('/kit/' . $kitId) }}" class="text-dark font-weight-bold">
                                                    {{ $kitData['name'] }}
                                                </a>
                                            </td>
                                            <td class="align-middle text-nowrap">
                                                {{ number_format($kitData['price_day'], 2, ',', '.') }} €
                                            </td>
                                            <td class="align-middle text-center">
                                                <div class="d-inline-flex align-items-center">
                                                    <form action="{{ route('kit.update', ['id' => $kitId]) }}" method="post" class="m-0">
                                                        @csrf
                                                        <input type="hidden" name="quantity" value="{{ (int) $kitData['quantity'] - 1 }}">
                                                        <button type="submit" class="btn btn-outline-secondary btn-sm px-2 py-0" title="Diminuir">-</button>
                                                    </form>
                                                    <span class="mx-2 font-weight-bold">{{ $kitData['quantity'] }}</span>
                                                    <form action="{{ route('kit.update', ['id' => $kitId]) }}" method="post" class="m-0">
                                                        @csrf
                                                        <input type="hidden" name="quantity" value="{{ (int) $kitData['quantity'] + 1 }}">
                                                        <button type="submit" class="btn btn-outline-secondary btn-sm px-2 py-0" title="Aumentar">+</button>
                                                    </form>
                                                </div>
                                            </td>
                                            <td class="align-middle text-right">
                                                <form action="{{ route('kit.remove', ['id' => $kitId]) }}" method="post" class="m-0">
                                                    @csrf
                                                    <button type="submit" class="btn btn-link text-danger p-0" title="Remover">
                                                        <i class="bi bi-x-lg"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach

                                    @foreach ($cartItems as $itemId => $item)
                                        @php
                                            $itemPriceDay = (float) ($item['price_day'] ?? $item['price'] ?? 0);
                                        @endphp
                                        <tr>
                                            <td class="align-middle">
                                                <span class="badge badge-secondary mr-1">Item</span>
                                                <a href="{{ url('/item/' . $itemId) }}" class="text-dark font-weight-bold">
                                                    {{ $item['name'] }}
                                                </a>
                                            </td>
                                            <td class="align-middle text-nowrap">
                                                {{ number_format($itemPriceDay, 2, ',', '.') }} €
                                            </td>
                                            <td class="align-middle text-center">
                                                <div class="d-inline-flex align-items-center">
                                                    <form action="{{ route('item.update', ['id' => $itemId]) }}" method="post" class="m-0">
                                                        @csrf
                                                        <input type="hidden" name="quantity" value="{{ (int) $item['quantity'] - 1 }}">
                                                        <button type="submit" class="btn btn-outline-secondary btn-sm px-2 py-0" title="Diminuir">-</button>
                                                    </form>
                                                    <span class="mx-2 font-weight-bold">{{ $item['quantity'] }}</span>
                                                    <form action="{{ route('item.update', ['id' => $itemId]) }}" method="post" class="m-0">
                                                        @csrf
                                                        <input type="hidden" name="quantity" value="{{ (int) $item['quantity'] + 1 }}">
                                                        <button type="submit" class="btn btn-outline-secondary btn-sm px-2 py-0" title="Aumentar">+</button>
                                                    </form>
                                                </div>
                                            </td>
                                            <td class="align-middle text-right">
                                                <form action="{{ route('item.remove', ['id' => $itemId]) }}" method="post" class="m-0">
                                                    @csrf
                                                    <button type="submit" class="btn btn-link text-danger p-0" title="Remover">
                                                        <i class="bi bi-x-lg"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                @if (!$isEmptyCart)
                    <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
                        <a href="{{ route('catalogo') }}" class="btn btn-outline-secondary btn-sm">
                            <i class="bi bi-arrow-left mr-1"></i> Continuar a adicionar equipamentos
                        </a>
                        <span class="text-muted small">
                            Subtotal diário: <strong>{{ number_format($dailySubtotal, 2, ',', '.') }} € / dia</strong>
                        </span>
                    </div>
                @endif
            </div>
        </div>

        {{-- COLUNA DIREITA: DADOS E CONFIRMAÇÃO NUM ÚNICO PASSO --}}
        <div class="col-lg-5 mb-4">
            <div class="card card-dark card-outline">
                <div class="card-header">
                    <h5 class="mb-0 font-weight-bold">Dados da Reserva</h5>
                </div>

                <form id="confirmForm" action="{{ route('reserve.confirm') }}" method="post">
                    @csrf
                    <div class="card-body">
                        @unless ($hasCompleteProfile)
                            <div class="alert alert-warning" id="profile-completion-warning">
                                Para confirmar uma reserva, complete o seu perfil: indique o tipo de utilizador, curso, número de aluno/docente e um telemóvel válido com 9 dígitos.
                                <a href="{{ route('perfil.edit') }}">Atualize o seu perfil</a> e volte a esta página.
                            </div>
                        @endunless

                        <div class="form-row" id="reservation-period">
                            <div class="form-group col-sm-6">
                                <label for="start_date">Data de Início</label>
                                <input name="start_date" id="start_date" type="date" class="form-control" value="{{ $selectedStart }}" required>
                                @error('start_date')
                                    <small class="text-danger">{{ $message }}</small>
                                @enderror
                            </div>
                            <div class="form-group col-sm-6">
                                <label for="end_date">Data de Fim</label>
                                <input name="end_date" id="end_date" type="date" class="form-control" value="{{ $selectedEnd }}" required>
                                @error('end_date')
                                    <small class="text-danger">{{ $message }}</small>
                                @enderror
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="ciclica">Periodicidade</label>
                            <select class="form-control" name="ciclica_id" id="ciclica">
                                @foreach ($ciclicas as $c)
                                    <option value="{{ $c->id }}" {{ (int) $c->id === $selectedCiclica ? 'selected' : '' }}>
                                        {{ $c->dia_semana }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="cost_center">Centro de Custos</label>
                            <select class="form-control" name="cost_center_id" id="cost_center">
                                @foreach ($costCenters as $costCenter)
                                    <option value="{{ $costCenter->id }}" {{ (int) $costCenter->id === $selectedCostCenter ? 'selected' : '' }}>
                                        {{ $costCenter->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group mb-3">
                            <label for="reason">Motivo da Requisição</label>
                            <input name="description" type="text" class="form-control" id="reason"
                                   placeholder="Ex.: Projeto da UC de Produção Audiovisual"
                                   value="{{ $selectedDescription }}" required>
                            @error('description')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="p-3 rounded bg-light border" id="reservation-summary">
                            <div class="d-flex justify-content-between small text-muted mb-1">
                                <span>Subtotal por dia</span>
                                <span>{{ number_format($dailySubtotal, 2, ',', '.') }} €</span>
                            </div>
                            <div class="d-flex justify-content-between small text-muted mb-2">
                                <span>Dias contabilizados</span>
                                <span id="summary-days">—</span>
                            </div>
                            <div class="d-flex justify-content-between font-weight-bold text-dark border-top pt-2">
                                <span>Total estimado</span>
                                <span id="summary-total">{{ number_format($dailySubtotal, 2, ',', '.') }} €</span>
                            </div>
                        </div>
                    </div>

                    <div class="card-footer bg-white d-flex flex-column" id="reservation-actions" style="gap: 8px;">
                        <button id="confirm-reservation" type="submit" class="btn btn-dark btn-block font-weight-bold"
                                {{ $isEmptyCart || !$hasCompleteProfile ? 'disabled' : '' }}>
                            Confirmar Reserva
                        </button>

                        <button id="save-reservation-dates" type="submit"
                                formaction="{{ route('reserve.create') }}"
                                formnovalidate
                                class="btn btn-outline-secondary btn-sm btn-block">
                            Guardar datas para filtrar disponibilidade no catálogo
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        var today = new Date().toISOString().split('T')[0];
        var startEl = document.getElementById('start_date');
        var endEl = document.getElementById('end_date');
        var ciclicaEl = document.getElementById('ciclica');
        var daysEl = document.getElementById('summary-days');
        var totalEl = document.getElementById('summary-total');
        var dailySubtotal = {{ json_encode((float) $dailySubtotal) }};

        if (startEl) startEl.min = today;
        if (endEl) endEl.min = today;

        function formatEuro(val) {
            return val.toFixed(2).replace('.', ',') + ' €';
        }

        function updateEstimate() {
            if (!startEl || !endEl || !startEl.value || !endEl.value || startEl.value > endEl.value) {
                daysEl.textContent = 'Selecione as datas';
                totalEl.textContent = formatEuro(dailySubtotal);
                return;
            }
            if (endEl.min < startEl.value) {
                endEl.min = startEl.value;
            }
            var ciclicaId = parseInt(ciclicaEl.value || '1', 10);
            var count = 0;
            var cur = new Date(startEl.value + 'T00:00:00Z');
            var end = new Date(endEl.value + 'T00:00:00Z');

            while (cur <= end) {
                if (ciclicaId === 1 || cur.getUTCDay() === (ciclicaId - 2)) {
                    count++;
                }
                cur.setUTCDate(cur.getUTCDate() + 1);
            }

            daysEl.textContent = count + (count === 1 ? ' dia' : ' dias');
            totalEl.textContent = formatEuro(dailySubtotal * count);
        }

        if (startEl) {
            startEl.addEventListener('change', function () {
                if (endEl && (!endEl.value || endEl.value < startEl.value)) {
                    endEl.value = startEl.value;
                }
                updateEstimate();
            });
        }
        if (endEl) endEl.addEventListener('change', updateEstimate);
        if (ciclicaEl) ciclicaEl.addEventListener('change', updateEstimate);
        updateEstimate();
    })();

    function cancelReservation() {
        if (typeof Swal !== 'undefined' && Swal.fire) {
            Swal.fire({
                title: 'Esvaziar Carrinho',
                text: 'Tem a certeza que deseja remover todos os equipamentos do carrinho?',
                showCancelButton: true,
                confirmButtonColor: '#212529',
                cancelButtonColor: '#dc3545',
                confirmButtonText: 'Sim, esvaziar',
                cancelButtonText: 'Cancelar'
            }).then(function (result) {
                if (result.value) {
                    document.getElementById('cancelForm').submit();
                }
            });
        } else if (confirm('Tem a certeza que deseja esvaziar o carrinho?')) {
            document.getElementById('cancelForm').submit();
        }
    }
</script>
<script src="https://cdn.jsdelivr.net/npm/shepherd.js/dist/js/shepherd.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const hasItems = @json(!$isEmptyCart);
        const hasCompleteProfile = @json($hasCompleteProfile);
        const finalTarget = !hasItems
            ? '#save-reservation-dates'
            : (!hasCompleteProfile ? '#profile-completion-warning' : '#confirm-reservation');
        const finalText = !hasItems
            ? 'Se ainda não adicionou equipamentos, guarde as datas para filtrar a disponibilidade no catálogo. Depois adicione os itens e volte a este carrinho.'
            : (!hasCompleteProfile
                ? 'Antes de confirmar, complete o seu perfil através do aviso apresentado nesta página.'
                : 'Reveja os dados e o total estimado. Quando estiver tudo correto, confirme a reserva.');
        const tour = new Shepherd.Tour({
            defaultStepOptions: {
                scrollTo: true,
                cancelIcon: { enabled: true },
                classes: 'shepherd-theme-arrows',
                modalOverlayOpeningPadding: 5,
                modalOverlayOpeningRadius: 5
            }
        });

        tour.addStep({
            title: 'Carrinho - Etapa 1/7',
            text: hasItems
                ? 'Confira os itens e kits selecionados. Use os botões para ajustar quantidades ou remover equipamentos.'
                : 'O carrinho está vazio. Adicione itens ou kits através do catálogo; depois volte aqui para completar a reserva.',
            attachTo: { element: '#reservation-cart', on: 'right' },
            buttons: [{ text: 'Próximo', action: tour.next }]
        });
        tour.addStep({
            title: 'Datas - Etapa 2/7',
            text: 'Indique as datas de início e fim. Pode guardar este período para filtrar a disponibilidade no catálogo.',
            attachTo: { element: '#reservation-period', on: 'bottom' },
            buttons: [
                { text: 'Anterior', action: tour.back },
                { text: 'Próximo', action: tour.next }
            ]
        });
        tour.addStep({
            title: 'Periodicidade - Etapa 3/7',
            text: 'Escolha se a reserva é diária ou se se repete num dia específico da semana.',
            attachTo: { element: '#ciclica', on: 'bottom' },
            buttons: [
                { text: 'Anterior', action: tour.back },
                { text: 'Próximo', action: tour.next }
            ]
        });
        tour.addStep({
            title: 'Centro de custos - Etapa 4/7',
            text: 'Selecione o centro de custos adequado, se aplicável.',
            attachTo: { element: '#cost_center', on: 'bottom' },
            buttons: [
                { text: 'Anterior', action: tour.back },
                { text: 'Próximo', action: tour.next }
            ]
        });
        tour.addStep({
            title: 'Motivo - Etapa 5/7',
            text: 'Indique o motivo da requisição para completar os dados da reserva.',
            attachTo: { element: '#reason', on: 'bottom' },
            buttons: [
                { text: 'Anterior', action: tour.back },
                { text: 'Próximo', action: tour.next }
            ]
        });
        tour.addStep({
            title: 'Resumo - Etapa 6/7',
            text: 'Consulte o subtotal diário, os dias contabilizados e o total estimado.',
            attachTo: { element: '#reservation-summary', on: 'top' },
            buttons: [
                { text: 'Anterior', action: tour.back },
                { text: 'Próximo', action: tour.next }
            ]
        });
        tour.addStep({
            title: 'Continuar - Etapa 7/7',
            text: finalText,
            attachTo: { element: finalTarget, on: 'top' },
            buttons: [
                { text: 'Anterior', action: tour.back },
                { text: 'Terminar', action: tour.complete }
            ]
        });

        document.getElementById('start-reservation-tutorial').addEventListener('click', function () {
            tour.start();
        });
    });
</script>
@endsection
