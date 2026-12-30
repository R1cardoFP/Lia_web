@php
    $reserveTabs = [
        ['Todas', 'reserves.all'],
        ['Por decidir', 'reserves.pending'],
        ['Em atraso', 'reserves.delayed'],
        ['Em curso', 'reserves.ongoing'],
        ['Finalizadas', 'reserves.completed'],
        ['Recusadas e canceladas', 'reserves.unauthorized'],
    ];
@endphp

<nav class="lia-admin-reserve-tabs" aria-label="Listas de reservas">
    @foreach ($reserveTabs as $tab)
        <a href="{{ route($tab[1]) }}"
           class="{{ request()->routeIs($tab[1]) ? 'active' : '' }}"
           @if (request()->routeIs($tab[1])) aria-current="page" @endif>
            {{ $tab[0] }}
        </a>
    @endforeach
</nav>
