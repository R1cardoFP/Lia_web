<aside class="main-sidebar {{ config('adminlte.classes_sidebar', 'sidebar-dark-primary elevation-4') }}">
    @if (config('adminlte.logo_img_xl'))
        @include('adminlte::partials.common.brand-logo-xl')
    @else
        @include('adminlte::partials.common.brand-logo-xs')
    @endif

    <div class="sidebar lia-admin-sidebar">
        @if ((int) Auth::user()->user_type_id === 1)
            <nav class="pt-2">
                <ul class="nav nav-pills nav-sidebar flex-column {{ config('adminlte.classes_sidebar_nav', '') }}"
                    data-widget="treeview" role="menu"
                    @if (config('adminlte.sidebar_nav_animation_speed') != 300) data-animation-speed="{{ config('adminlte.sidebar_nav_animation_speed') }}" @endif
                    @if (!config('adminlte.sidebar_nav_accordion')) data-accordion="false" @endif>
                    @each('adminlte::partials.sidebar.menu-item', $adminlte->menu('sidebar'), 'item')
                </ul>
            </nav>
        @elseif ((int) Auth::user()->user_type_id === 2)
            @php
                $tecnicoMenu = [
                    ['Kits', 'fas fa-fw fa-box', [
                        ['Todos os kits', 'kits.index'],
                        ['Kits ocultos', 'kits.indexocultos'],
                        ['Criar kit', 'kits.create'],
                    ]],
                    ['Equipamentos', 'fas fa-fw fa-camera', [
                        ['Todos os equipamentos', 'itens.index'],
                        ['Equipamentos ocultos', 'itens.ocultos'],
                        ['Em manutenção', 'itens.manutencao'],
                        ['Criar equipamento', 'itens.create'],
                    ]],
                    ['Reservas', 'fas fa-fw fa-calendar-check', [
                        ['Todas as reservas', 'reserves.all'],
                        ['Reservas pendentes', 'reserves.pending'],
                        ['Reservas em atraso', 'reserves.delayed'],
                        ['Reservas em curso', 'reserves.ongoing'],
                        ['Reservas não autorizadas', 'reserves.unauthorized'],
                        ['Reservas finalizadas', 'reserves.completed'],
                    ]],
                    ['Espaço LIA', 'fas fa-fw fa-desktop', [
                        ['Sala', 'space.index'],
                        ['Reservas da sala', 'space.reservas'],
                    ]],
                    ['Utilizadores', 'fas fa-fw fa-users', [
                        ['Utilizadores', 'user.index'],
                    ]],
                ];
            @endphp
            <nav class="pt-2">
                <ul class="nav nav-pills nav-sidebar flex-column {{ config('adminlte.classes_sidebar_nav', '') }}"
                    data-widget="treeview" role="menu"
                    @if (config('adminlte.sidebar_nav_animation_speed') != 300) data-animation-speed="{{ config('adminlte.sidebar_nav_animation_speed') }}" @endif
                    @if (!config('adminlte.sidebar_nav_accordion')) data-accordion="false" @endif>
                    <li class="nav-item">
                        <a href="{{ route('admin.home') }}" class="nav-link{{ request()->routeIs('admin.home') ? ' active' : '' }}">
                            <i class="nav-icon fas fa-fw fa-chart-pie"></i><p>Painel</p>
                        </a>
                    </li>
                    @foreach ($tecnicoMenu as $section)
                        <li class="nav-item has-treeview">
                            <a href="#" class="nav-link">
                                <i class="nav-icon {{ $section[1] }}"></i>
                                <p>{{ $section[0] }}<i class="right fas fa-angle-left"></i></p>
                            </a>
                            <ul class="nav nav-treeview">
                                @foreach ($section[2] as $link)
                                    <li class="nav-item">
                                        <a href="{{ route($link[1]) }}" class="nav-link{{ request()->routeIs($link[1]) ? ' active' : '' }}">
                                            <i class="far fa-circle nav-icon"></i><p>{{ $link[0] }}</p>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif
    </div>

    <div class="lia-admin-sidebar-bottom">
        <div class="lia-admin-sidebar-account">
            <span class="lia-admin-sidebar-avatar">{{ strtoupper(\Illuminate\Support\Str::substr(Auth::user()->name, 0, 2)) }}</span>
            <span>
                <div class="lia-admin-sidebar-account">
                    <span class="lia-admin-sidebar-avatar">{{ strtoupper(\Illuminate\Support\Str::substr(Auth::user()->name, 0, 2)) }}</span>
                    <span>
                        <span class="lia-admin-sidebar-name">{{ Auth::user()->name }}</span>
                        <small>{{ (int) Auth::user()->user_type_id === 1 ? 'Gestor' : 'Técnico' }}</small>
                    </span>
                </div>
                <small>{{ (int) Auth::user()->user_type_id === 1 ? 'Gestor' : 'Técnico' }}</small>
            </span>
        </div>
        <a href="{{ url('/') }}">Voltar ao site</a>
        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button type="submit">Sair</button>
        </form>
    </div>
</aside>
