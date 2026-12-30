{{-- Parte de baixo das listas de equipamentos e de kits.
     Usa: itens, kit, modo (all, disponivel ou indisponivel), category e categories (só equipamentos) --}}
@php
    $periodo = App\Services\PeriodoReserva::atual();
    $modos = ['all' => 'Todos', 'disponivel' => 'Disponíveis', 'indisponivel' => 'Indisponíveis'];
    $rota = function ($modo) use ($kit, $category) {
        if ($kit) {
            return route('user.kits.' . $modo);
        }
        return $category->id === null ? route('user.equipamentos.' . $modo) : route('user.categoria.' . $modo, $category->id);
    };
    $coisa = $kit ? 'kit' : 'equipamento';
    if ($modo === 'indisponivel') {
        $ajuda = 'Abre um ' . $coisa . ' para veres no calendário os dias em que está livre.';
    } elseif (Auth::check()) {
        $ajuda = 'Usa "Adicionar" para pôr uma unidade no carrinho. Carrega na fotografia ou no nome para veres o calendário e escolheres a quantidade.';
    } else {
        $ajuda = 'Entra na tua conta para reservar. Carrega na fotografia ou no nome para veres o calendário.';
    }
@endphp
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/shepherd.js/dist/css/shepherd.css">
<main id="conteudo" class="lia-largura lia-lista">
    <aside class="lia-lado">
        @unless ($kit)
            <nav class="lia-filtro" aria-label="Categorias">
                <b>Categorias</b>
                <a href="{{ route('user.equipamentos.' . $modo) }}" @if ($category->id === null) aria-current="true" @endif>Todas</a>
                @foreach ($categories as $c)
                    <a href="{{ route('user.categoria.' . $modo, $c['id']) }}" @if ((int) $c['id'] === (int) $category->id) aria-current="true" @endif>{{ $c['description'] }}</a>
                @endforeach
            </nav>
        @endunless
        <nav class="lia-filtro lia-filtro-modo" aria-label="Mostrar">
            <b>Mostrar</b>
            @foreach ($modos as $m => $texto)
                <a href="{{ $rota($m) }}" @if ($m === $modo) aria-current="true" @endif><span aria-hidden="true"></span>{{ $texto }}</a>
            @endforeach
        </nav>
        <button type="button" id="start-tutorial" class="lia-ajuda" data-lia-ajuda
                data-alvo="#lia-cartoes .lia-cartao-fim, #lia-cartoes .lia-vazio"
                data-titulo="{{ $modo === 'indisponivel' ? 'Consultar' : 'Escolher' }} um {{ $coisa }}"
                data-texto="{{ $ajuda }}"
                data-texto-vazio="Esta lista está vazia. Muda a pesquisa, o que está em &quot;Mostrar&quot; ou as datas.">Ajuda</button>
    </aside>
    <div class="lia-lista-centro">
        <div class="lia-datas">
            @if ($periodo)
                <span>Disponibilidade de <b>{{ $periodo->inicio->format('d/m/Y') }}</b> a <b>{{ $periodo->fim->format('d/m/Y') }}</b> ({{ $periodo->texto }})</span>
                <a href="{{ route('reserve.index') }}" class="lia-ligacao">Alterar datas</a>
            @else
                <span>Ainda não escolheste as datas da reserva.</span>
                <a href="{{ route('reserve.index') }}" class="lia-ligacao">Escolher datas</a>
            @endif
        </div>
        <p class="lia-so-leitor" id="lia-resultados" role="status"></p>
        <div class="lia-cartoes" id="lia-cartoes">
            @include('user.partials.catalog-cartoes')
        </div>
    </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/shepherd.js/dist/js/shepherd.min.js"></script>
