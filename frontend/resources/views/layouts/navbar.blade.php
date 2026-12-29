@php
    $cartCount = 0;
    foreach (session('reserve.items', []) as $cartItem) {
        $cartCount += (int) ($cartItem['quantity'] ?? 0);
    }
    foreach (session('reserve.kits', []) as $cartKit) {
        $cartCount += (int) ($cartKit['quantity'] ?? 0);
    }
@endphp
<link href="{{ url('/css/navbar.css') }}" rel="stylesheet">
<link href="{{ url('/vendor/bootstrap-icons/bootstrap-icons.css') }}" rel="stylesheet">

<header id="header" class="header d-flex align-items-center sticky-top">
    <div class="container-fluid position-relative d-flex align-items-center justify-content-between">

        <a href="{{ url('/') }}" class="logo d-flex align-items-center me-auto me-xl-0">
            <img src="{{ url('/images/logo_1.png') }}" alt="LIA">
        </a>

        <nav id="navmenu" class="navmenu">
            <ul>
                <li><a href="{{ url('/kits/') }}">Kits<br></a></li>
                <li class="dropdown"><a href="#"><span>ITENS</span> <i class="bi bi-chevron-down toggle-dropdown"></i></a>
                    <ul>
                        @foreach ($navbarCategories as $category)
                            <li><a href="{{ url('/categoria/' . $category->id) }}">{{ $category->description }}</a></li>
                        @endforeach
                    </ul>
                </li>
            </ul>
        </nav>

        <div class="header-user">
            @guest
            <a href="{{ route('login') }}">Entrar</a>
            @else
            <div class="user-info">
                <a href="{{ route('reserve.index') }}" class="nav-cart-link" title="Carrinho de Reserva">
                    <i class="bi bi-cart3" style="font-size: 1.05rem;"></i>
                    <span class="d-none d-md-inline ml-1">Carrinho</span>
                    <span id="navbar-cart-badge" class="cart-badge {{ $cartCount > 0 ? 'has-items' : '' }}">{{ $cartCount }}</span>
                </a>
                <li class="dropdown"><a href="{{ url('/perfil') }}"><span>{{ Auth::user()->name }}</span> <i class="bi bi-chevron-down toggle-dropdown"></i></a>
                    <ul>
                        <li><a href="{{ route('reserve.index') }}">Carrinho de Reserva</a></li>
                        <li><a href="{{ route('perfil.reserves') }}">Minhas Reservas</a></li>
                        @if (Auth::user()->user_type_id == 1)
                        <li><a href="{{ route('admin.home') }}">Admin</a></li>
                        @endif
                        @if (Auth::user()->user_type_id == 2)
                        <li><a href="{{ route('admin.home') }}">Técnico</a></li>
                        @endif
                        @if (Auth::user()->user_type_id == 3)
                        <li><a href="{{ url('/lia-space') }}">Espaço Lia</a></li>
                        <li><a href="{{ route('orientador.centro.create') }}">Criar Centro Custo</a></li>
                        @endif
                        @if (Auth::user()->user_type_id == 5)
                        <li><a href="{{ route('space.meu-posto') }}">Meu Posto LIA</a></li>
                        @endif
                        <li><a href="{{ route('disponibilidade.index') }}">Disp. Técnico</a></li>
                    </ul>
                </li>
                <a href="{{ route('logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">Sair</a>
                <form id="logout-form" action="{{ route('logout') }}" method="POST" style="display: none;">
                    @csrf
                </form>
            </div>
            @endguest
        </div>

    </div>
</header>
