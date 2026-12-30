@php
    $cartCount = 0;
    foreach (session('reserve.items', []) as $cartItem) {
        $cartCount += (int) ($cartItem['quantity'] ?? 0);
    }
    foreach (session('reserve.kits', []) as $cartKit) {
        $cartCount += (int) ($cartKit['quantity'] ?? 0);
    }

    $tipo = Auth::check() ? (int) Auth::user()->user_type_id : 0;

    // [texto, endereço, está nesta página]
    $ligacoes = [
        ['Início', url('/'), request()->is('/')],
        ['Catálogo', route('catalogo'), request()->is('catalogo') || request()->is('categoria/*') || request()->is('item/*') || request()->routeIs('user.equipamentos.*')],
        ['Kits', url('/kits'), request()->is('kits') || request()->is('kits/*') || request()->is('kit/*')],
    ];
    if (in_array($tipo, [1, 3], true)) {
        $ligacoes[] = ['Espaço LIA', url('/lia-space'), request()->is('lia-space*')];
    }
    if ($tipo === 5) {
        $ligacoes[] = ['O meu posto', route('space.meu-posto'), request()->is('lia-space/meu-posto')];
    }
    if ($tipo) {
        $ligacoes[] = ['Horários', route('disponibilidade.index'), request()->is('disponibilidade*')];
        $ligacoes[] = ['As minhas reservas', route('perfil.reserves'), request()->is('perfil/reserves*')];
    }

    $conta = [];
    if ($tipo) {
        $conta[] = ['O meu perfil', url('/perfil')];
        if (in_array($tipo, [1, 2], true)) {
            $conta[] = ['Administração', route('admin.home')];
        }
        if ($tipo === 3) {
            $conta[] = ['Criar centro de custos', route('orientador.centro.create')];
        }
    }
@endphp
@if (! View::hasSection('pagina'))
    {{-- Páginas que ainda têm o aspeto antigo --}}
    <link href="{{ url('/css/navbar.css') }}" rel="stylesheet">
@endif
<link href="{{ url('/vendor/bootstrap-icons/bootstrap-icons.css') }}" rel="stylesheet">
<link href="{{ url('/css/lia.css') }}" rel="stylesheet">

<a class="lia-salta" href="#conteudo">Saltar para o conteúdo</a>
<header class="lia-topo">
    <div class="lia-topo-dentro">
        <a href="{{ url('/') }}" class="lia-logo">
            <img src="{{ url('/images/lia/logo.png') }}" alt="LIA Reservas">
        </a>

        <nav class="lia-nav" aria-label="Principal">
            @foreach ($ligacoes as [$texto, $endereco, $ativa])
                <a href="{{ $endereco }}" @if ($ativa) aria-current="page" @endif>{{ $texto }}</a>
            @endforeach
        </nav>

        <div class="lia-topo-lado">
            @auth
                <a href="{{ route('reserve.index') }}" class="lia-carrinho">
                    <span class="lia-carrinho-nome">Carrinho</span> (<span id="navbar-cart-badge">{{ $cartCount }}</span>)
                </a>
                <details class="lia-conta">
                    <summary class="lia-topo-botao">
                        A minha conta
                        <svg width="12" height="12" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 4l4 4 4-4"/></svg>
                    </summary>
                    <div class="lia-conta-menu">
                        <span class="lia-conta-nome">{{ Auth::user()->name }}</span>
                        @foreach ($conta as [$texto, $endereco])
                            <a href="{{ $endereco }}">{{ $texto }}</a>
                        @endforeach
                        <button type="submit" form="logout-form">Sair</button>
                    </div>
                </details>
            @else
                <a href="{{ route('login') }}" class="lia-topo-botao">Entrar</a>
            @endauth

            <details class="lia-menu">
                <summary class="lia-topo-botao">Menu</summary>
                <nav class="lia-menu-lista" aria-label="Menu">
                    @foreach ($ligacoes as [$texto, $endereco, $ativa])
                        <a href="{{ $endereco }}" @if ($ativa) aria-current="page" @endif>{{ $texto }}</a>
                    @endforeach
                    @foreach ($conta as [$texto, $endereco])
                        <a href="{{ $endereco }}">{{ $texto }}</a>
                    @endforeach
                    @auth
                        <button type="submit" form="logout-form">Sair</button>
                    @endauth
                </nav>
            </details>
        </div>
    </div>
    @auth
        <form id="logout-form" action="{{ route('logout') }}" method="POST" hidden>
            @csrf
        </form>
    @endauth
</header>
