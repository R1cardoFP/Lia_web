@extends('index')

@section('title', 'Carrinho de reserva · LIA Reservas')

@section('pagina')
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
    $selectedCostCenter = (int) old('cost_center_id', session('reserve.cost_center_id', 1));
    $selectedDescription = old('description', session('reserve.description'));

    // Passos do botão "Ajuda": [título, texto, alvo]
    if ($isEmptyCart) {
        $visita = [
            ['Carrinho', 'O carrinho está vazio. Adiciona equipamento ou kits a partir do catálogo e depois volta aqui para completares a reserva.', '#reservation-cart'],
            ['Datas', 'Indica as datas de início e fim.', '#reservation-period'],
            ['Repetição', 'Escolhe se a reserva é para todos os dias ou só para um dia da semana.', '#ciclica'],
            ['Guardar', 'Guarda as datas para o catálogo mostrar o que está disponível nesses dias.', '#save-reservation-dates'],
        ];
    } else {
        $visita = [
            ['Carrinho', 'Confere o equipamento e os kits. Usa os botões para mudares as quantidades ou remover.', '#reservation-cart'],
            ['Datas', 'Indica as datas de início e fim. Podes guardá-las para o catálogo mostrar o que está disponível nesses dias.', '#reservation-period'],
            ['Repetição', 'Escolhe se a reserva é para todos os dias ou só para um dia da semana.', '#ciclica'],
            ['Centro de custos', 'Escolhe o centro de custos adequado, se aplicável.', '#cost_center'],
            ['Motivo', 'Indica o motivo da requisição.', '#reason'],
            ['Resumo', 'Consulta o preço por dia, os dias contabilizados e o total estimado.', '#reservation-summary'],
            $hasCompleteProfile
                ? ['Continuar', 'Revê os dados e o total estimado. Quando estiver tudo certo, confirma a reserva.', '#confirm-reservation']
                : ['Continuar', 'Antes de confirmares, completa o teu perfil através do aviso apresentado nesta página.', '#profile-completion-warning'],
        ];
    }
    foreach ($visita as $i => $passo) {
        $visita[$i][0] .= ' - Etapa ' . ($i + 1) . '/' . count($visita);
    }
@endphp
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/shepherd.js/dist/css/shepherd.css">
<section class="lia-faixa">
    <div class="lia-faixa-lista">
        <div class="lia-faixa-titulo">
            <h1 class="lia-h1">Carrinho de reserva</h1>
        </div>
        <div class="lia-faixa-lado">
            <button type="button" id="start-reservation-tutorial" class="lia-faixa-ligacao" data-lia-visita="{{ json_encode($visita, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">Ajuda</button>
            <a href="{{ route('download.pdf') }}" class="lia-faixa-ligacao">Manual em PDF</a>
            @if (!$isEmptyCart)
                <form id="cancelForm" action="{{ route('reserve.cancel') }}" method="post"
                      data-lia-confirma="Queres remover todo o equipamento do carrinho?"
                      data-titulo="Esvaziar carrinho" data-sim="Sim, esvaziar">
                    @csrf
                    <button type="submit" class="lia-botao lia-botao-claro lia-botao-pequeno">Esvaziar</button>
                </form>
            @endif
        </div>
    </div>
</section>

@if ($isEmptyCart)
<main id="conteudo" class="lia-largura lia-carrinho-vazio">
    <section class="lia-nada" id="reservation-cart">
        <img src="{{ url('/images/lia/mala-video.jpg') }}" alt="">
        <div>
            <h2 class="lia-h2">O carrinho está vazio</h2>
            <p>Adiciona equipamento ou kits a partir do catálogo.</p>
            <div class="lia-botoes">
                <a href="{{ route('catalogo') }}" class="lia-botao">Ver catálogo</a>
                <a href="{{ url('/kits') }}" class="lia-botao lia-botao-branco">Ver kits</a>
            </div>
        </div>
    </section>
    <form action="{{ route('reserve.create') }}" method="post" class="lia-reserva-dados" data-lia-reserva>
        @csrf
        <h2 class="lia-h2">Datas da reserva</h2>
        <p>Se já sabes as datas, guarda-as aqui. O catálogo passa a mostrar o que está disponível nesses dias.</p>
        <div class="lia-campos">
            @include('user.partials.reserva-datas')
        </div>
        <button id="save-reservation-dates" type="submit" class="lia-botao lia-botao-branco">Guardar datas para filtrar disponibilidade no catálogo</button>
    </form>
</main>
@else
<main id="conteudo" class="lia-largura lia-reserva">
    <div class="lia-reserva-centro">
        <section id="reservation-cart">
            <h2 class="lia-h2">Equipamento</h2>
            <ul class="lia-linhas">
                @foreach (['kit' => $cartKits, 'item' => $cartItems] as $tipo => $linhas)
                    @foreach ($linhas as $id => $linha)
                        <li>
                            @include('user.partials.catalog-image', ['image' => $linha['image'] ?? null, 'alt' => '', 'classes' => 'lia-foto-mini'])
                            <span class="lia-linha-nome">
                                <a href="{{ url('/' . $tipo . '/' . $id) }}">{{ $linha['name'] }}</a>
                                <span>{{ $tipo === 'kit' ? 'Kit · ' : '' }}{{ number_format((float) ($linha['price_day'] ?? $linha['price'] ?? 0), 2, ',', '.') }} € por dia</span>
                            </span>
                            <span class="lia-linha-acoes">
                                <span class="lia-quantidade">
                                    <form action="{{ route($tipo . '.update', ['id' => $id]) }}" method="post">
                                        @csrf
                                        <input type="hidden" name="quantity" value="{{ (int) $linha['quantity'] - 1 }}">
                                        <button type="submit" aria-label="Diminuir {{ $linha['name'] }}">−</button>
                                    </form>
                                    <b>{{ $linha['quantity'] }}</b>
                                    <form action="{{ route($tipo . '.update', ['id' => $id]) }}" method="post">
                                        @csrf
                                        <input type="hidden" name="quantity" value="{{ (int) $linha['quantity'] + 1 }}">
                                        <button type="submit" aria-label="Aumentar {{ $linha['name'] }}">+</button>
                                    </form>
                                </span>
                                <form action="{{ route($tipo . '.remove', ['id' => $id]) }}" method="post">
                                    @csrf
                                    <button type="submit" class="lia-remover">Remover<span class="lia-so-leitor"> {{ $linha['name'] }}</span></button>
                                </form>
                            </span>
                        </li>
                    @endforeach
                @endforeach
            </ul>
            <a href="{{ route('catalogo') }}" class="lia-ligacao">Continuar a adicionar</a>
        </section>

        <form id="confirmForm" action="{{ route('reserve.confirm') }}" method="post" class="lia-reserva-dados" data-lia-reserva data-lia-uma-vez>
            @csrf
            <h2 class="lia-h2">Dados da reserva</h2>
            @unless ($hasCompleteProfile)
                <div class="lia-aviso lia-aviso-atencao" id="profile-completion-warning">
                    Para confirmares uma reserva, completa o teu perfil: indica o tipo de utilizador, curso, número de aluno/docente e um telemóvel válido com 9 dígitos.
                    <a href="{{ route('perfil.edit') }}">Atualiza o teu perfil</a> e volta a esta página.
                </div>
            @endunless
            <div class="lia-campos">
                @include('user.partials.reserva-datas')
                <div class="lia-campo">
                    <label for="cost_center">Centro de custos</label>
                    <select name="cost_center_id" id="cost_center">
                        @foreach ($costCenters as $costCenter)
                            <option value="{{ $costCenter->id }}" {{ (int) $costCenter->id === $selectedCostCenter ? 'selected' : '' }}>{{ $costCenter->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="lia-campo">
                <label for="reason">Motivo da requisição</label>
                <textarea name="description" id="reason" rows="3" maxlength="191"placeholder="Ex.: Projeto da UC de Produção Audiovisual" required
                    @error('description') aria-invalid="true" aria-describedby="reason-nota" @enderror>{{ $selectedDescription }}</textarea>
                @error('description')
                    <span class="lia-campo-erro" id="reason-nota" role="alert">{{ $message }}</span>
                @enderror
            </div>
            <button id="save-reservation-dates" type="submit" formaction="{{ route('reserve.create') }}" formnovalidate
                    class="lia-botao lia-botao-branco">Guardar datas para filtrar disponibilidade no catálogo</button>
        </form>
    </div>

    <aside class="lia-total" id="reservation-summary">
        <h2 class="lia-h2">Resumo</h2>
        <div><span>Por dia</span><span>{{ number_format($dailySubtotal, 2, ',', '.') }} €</span></div>
        <div><span>Dias</span><span id="summary-days">—</span></div>
        <div class="lia-total-fim" aria-live="polite">
            <span>Total estimado</span>
            <span class="lia-titulo" id="summary-total" data-dia="{{ (float) $dailySubtotal }}">{{ number_format($dailySubtotal, 2, ',', '.') }} €</span>
        </div>
        <button id="confirm-reservation" type="submit" form="confirmForm" class="lia-botao lia-botao-claro lia-botao-cheio" autocomplete="off" data-lia-a-enviar="A enviar…"
                {{ $hasCompleteProfile ? '' : 'disabled' }}>Confirmar reserva</button>
        {{-- O centro 1 é o "Sem Centro de Custo". O lia.js mostra ou esconde ao trocar a opção --}}
        <p id="summary-cost-center" {{ $selectedCostCenter === 1 ? 'hidden' : '' }}>O custo é imputado ao centro de custos, não a ti.</p>
    </aside>
</main>
@endif
<script src="https://cdn.jsdelivr.net/npm/shepherd.js/dist/js/shepherd.min.js"></script>
@endsection
