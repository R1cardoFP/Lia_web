{{-- Preço, calendário e quantidade do detalhe.
     Usa: nome, preco, addUrl, disponivel (unidades livres), emCarrinho, total (unidades que existem), reservas (dias esgotados) --}}
@php
    $periodo = App\Services\PeriodoReserva::atual();
    $restante = max(0, (int) $disponivel - (int) $emCarrinho);
    $temPreco = is_numeric($preco);
    $podeAdicionar = $restante > 0 && $temPreco; // sem preço não se pode reservar, como na lista
    if ($restante > 0) {
        $unidades = $restante . ($restante === 1 ? ' unidade' : ' unidades');
        // Sem datas não se fala em disponibilidade, porque ainda não há um período
        if ($periodo) {
            $stock = $unidades . ($restante === 1 ? ' disponível' : ' disponíveis');
        } else {
            $stock = Auth::check() && $temPreco ? 'Podes adicionar ' . $unidades : $unidades . ' no LIA';
        }
    } elseif ($emCarrinho > 0 && $disponivel > 0) {
        $stock = 'Já tens todas no carrinho';
    } else {
        $stock = $periodo ? 'Esgotado nestas datas' : 'Sem unidades';
    }
    if (!$temPreco) {
        $ajuda = 'Ainda não tem preço definido, por isso não se pode reservar. Fala com o LIA.';
    } elseif (!Auth::check()) {
        $ajuda = 'Entra na tua conta para reservar. Depois escolhe a quantidade e adiciona ao carrinho.';
    } elseif ($restante > 0) {
        $ajuda = 'Vê no calendário os dias livres, escolhe a quantidade e carrega em "Adicionar ao carrinho". As datas da reserva escolhem-se no carrinho.';
    } else {
        $ajuda = 'Neste momento não há mais unidades para adicionar. Muda as datas no carrinho e volta a ver a disponibilidade.';
    }
@endphp
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/shepherd.js/dist/css/shepherd.css">
<div class="lia-detalhe-lado">
    <h1 class="lia-h1">{{ $nome }}</h1>
    <div class="lia-detalhe-preco">
        <span>
            @if ($temPreco)
                <b>{{ number_format($preco, 2, ',', '.') }} €</b> por dia
            @else
                <b>Preço sob consulta</b>
            @endif
        </span>
        <span id="contador-disponivel" class="lia-stock {{ $restante <= 0 ? 'is-esgotado' : ($periodo ? '' : 'is-neutro') }}" aria-live="polite">{{ $stock }}</span>
    </div>

    <section class="lia-calendario" aria-label="Disponibilidade">
        <div id="datepicker" data-lia-calendario
             data-esgotados="{{ json_encode(array_column($reservas, 'start_date')) }}"
             data-escolhidos="{{ json_encode($periodo ? $periodo->dias : []) }}"
             data-sem-stock="{{ (int) $total <= 0 ? '1' : '' }}"></div>
        <div class="lia-legenda">
            <span><i class="is-livre"></i>Disponível</span>
            <span><i class="is-esgotado"></i>Esgotado</span>
            @if ($periodo)
                <span><i class="is-escolhido"></i>Escolhido</span>
            @endif
        </div>
        <div class="lia-resumo">
            @if ($periodo)
                <span>
                    <b>{{ $periodo->inicio->format('d/m/Y') }} a {{ $periodo->fim->format('d/m/Y') }}</b>
                    <span>{{ $periodo->texto }}@if ($temPreco && $restante > 0) × <span id="lia-resumo-quantidade">1 unidade</span>@endif</span>
                    <a href="{{ route('reserve.index') }}" class="lia-ligacao">Alterar datas</a>
                </span>
                @if ($temPreco && $restante > 0)
                    <span class="lia-resumo-total" id="lia-resumo-total" data-preco="{{ $preco * count($periodo->dias) }}" aria-live="polite">{{ number_format($preco * count($periodo->dias), 2, ',', '.') }} €</span>
                @endif
            @else
                <span>
                    <span>Ainda não escolheste as datas da reserva.</span>
                    <a href="{{ route('reserve.index') }}" class="lia-ligacao">Escolher datas</a>
                </span>
            @endif
        </div>
    </section>

    <div id="lia-adicionar">
        @auth
            <form id="form-reservar" class="js-cart-form lia-adicionar"
                  data-counter="#contador-disponivel"
                  data-qty-input="#quantity"
                  data-has-dates="{{ $periodo ? '1' : '' }}"
                  action="{{ $addUrl }}" method="post">
                @csrf
                <div class="lia-campo">
                    <label for="quantity">Quantidade</label>
                    <div class="lia-quantidade" data-lia-quantidade>
                        <button type="button" data-passo="-1" aria-label="Diminuir">−</button>
                        <input type="number" name="quantity" id="quantity" min="1" max="{{ $restante }}" step="1" required
                               value="{{ $podeAdicionar ? 1 : 0 }}" {{ $podeAdicionar ? '' : 'disabled' }}>
                        <button type="button" data-passo="1" aria-label="Aumentar">+</button>
                    </div>
                </div>
                <button type="submit" class="lia-botao" {{ $podeAdicionar ? '' : 'disabled' }}>Adicionar ao carrinho</button>
            </form>
        @elseif (!$podeAdicionar)
            <button type="button" class="lia-botao lia-botao-cheio" disabled>Indisponível</button>
        @else
            <a href="{{ route('login') }}" class="lia-botao lia-botao-cheio">Entrar para reservar</a>
        @endauth
    </div>
    <button type="button" id="start-tutorial" class="lia-ajuda" data-lia-ajuda
            data-alvo="#lia-adicionar"
            data-titulo="Adicionar ao carrinho"
            data-texto="{{ $ajuda }}">Ajuda</button>
</div>
<script src="https://cdn.jsdelivr.net/npm/pikaday/pikaday.js"></script>
<script src="https://cdn.jsdelivr.net/npm/shepherd.js/dist/js/shepherd.min.js"></script>
