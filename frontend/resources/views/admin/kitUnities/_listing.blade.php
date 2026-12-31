@php
    $listingUrl = $stateId === 2
        ? route('kits.indexocultos')
        : ($stateId === 4 ? route('kits.manutencao') : route('kits.index'));
    $stateLabel = $stateId === 2 ? 'Oculto' : ($stateId === 4 ? 'Em manutenção' : 'Ativo');
    $stateBadgeClass = $stateId === 2 ? 'badge-secondary' : ($stateId === 4 ? 'badge-warning' : 'badge-success');
    $unitLinkText = $stateId === 4 ? 'Ver e reativar' : 'Ver unidade';
    $groups = $unidades->groupBy(function ($unidade) {
        return $unidade->kit->id;
    });
@endphp

<div class="lia-admin-kit lia-admin-equipment">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li aria-current="page">Kits</li>
    </ol>

    <header class="lia-admin-kit-heading lia-admin-equipment-heading">
        <h1>Kits</h1>
        <a class="btn lia-btn-principal" href="{{ route('kits.create') }}">Criar kit</a>
    </header>

    <nav class="lia-admin-kit-tabs lia-admin-equipment-tabs" aria-label="Estado dos kits">
        <a href="{{ route('kits.index') }}" class="{{ $stateId === 1 ? 'active' : '' }}" @if($stateId === 1) aria-current="page" @endif>Ativos</a>
        <a href="{{ route('kits.indexocultos') }}" class="{{ $stateId === 2 ? 'active' : '' }}" @if($stateId === 2) aria-current="page" @endif>Ocultos</a>
        <a href="{{ route('kits.manutencao') }}" class="{{ $stateId === 4 ? 'active' : '' }}" @if($stateId === 4) aria-current="page" @endif>Em manutenção</a>
    </nav>

    <div class="lia-admin-kit-filters lia-admin-equipment-filters">
        <label class="sr-only" for="lia-kit-search">Pesquisar kits</label>
        <input id="lia-kit-search"
               class="form-control"
               name="search"
               type="search"
               placeholder="Nome ou código LIA"
               autocomplete="off">
        <label class="sr-only" for="lia-kit-sort">Ordenar kits</label>
        <select id="lia-kit-sort" class="form-control" name="sort">
            <option value="nome">Ordenar por: Nome (A-Z)</option>
            <option value="lia">Ordenar por: Código LIA</option>
        </select>
    </div>

    <div id="lia-kit-list"
         class="lia-admin-kit-list lia-admin-equipment-list"
         data-search-url="{{ $listingUrl }}"
         data-unit-url-template="{{ route('kits.show', ['id' => '__UNIT_ID__']) }}"
         data-state-id="{{ $stateId }}"
         data-state-label="{{ $stateLabel }}"
         data-unit-link-text="{{ $unitLinkText }}"
         data-state-badge="{{ $stateBadgeClass }}"
         data-empty-message="{{ $emptyMessage }}"
         data-error-message="Não foi possível carregar os kits. Tente novamente.">
        @forelse ($groups as $group)
            @php
                $firstUnit = $group->first();
                $kit = $firstUnit->kit;
                $imagePath = ltrim((string) ($kit->image ?? ''), '/');
                $imageUrl = $imagePath !== ''
                    ? (is_file(public_path($imagePath)) ? asset($imagePath) : asset('storage/' . $imagePath))
                    : null;
                $unitListId = 'lia-kit-units-' . $stateId . '-' . $kit->id;
            @endphp
            <article class="lia-admin-kit-card lia-admin-equipment-card">
                <button type="button"
                        class="lia-admin-kit-toggle lia-admin-equipment-toggle"
                        aria-expanded="false"
                        aria-controls="{{ $unitListId }}">
                    <span class="lia-admin-equipment-photo">
                        @if ($imageUrl)
                            <img src="{{ $imageUrl }}" alt="{{ $kit->name }}" loading="lazy">
                        @else
                            <span>Sem fotografia</span>
                        @endif
                    </span>
                    <span class="lia-admin-kit-summary lia-admin-equipment-summary">
                        <strong>{{ $kit->name }}</strong>
                        @if ($kit->description)
                            <small>{{ $kit->description }}</small>
                        @endif
                    </span>
                    <span class="lia-admin-kit-price lia-admin-equipment-price">{{ number_format((float) $kit->price_day, 2, ',', '.') }} € / dia</span>
                    <span class="lia-admin-kit-count lia-admin-equipment-count">{{ $group->count() }} {{ $group->count() === 1 ? 'unidade' : 'unidades' }}</span>
                    <span class="lia-admin-equipment-chevron" aria-hidden="true"></span>
                </button>
                <div id="{{ $unitListId }}" class="lia-admin-kit-units lia-admin-equipment-units" hidden>
                    @foreach ($group as $unit)
                        <div class="lia-admin-kit-unit lia-admin-equipment-unit">
                            <strong>{{ $unit->lia_code }}</strong>
                            <span>{{ $unit->ipvc_ref }}</span>
                            <span class="badge {{ $stateBadgeClass }}">{{ $stateLabel }}</span>
                            <a href="{{ route('kits.show', ['id' => $unit->id]) }}" class="btn lia-btn-neutro lia-btn-lista">{{ $unitLinkText }}</a>
                        </div>
                    @endforeach
                </div>
            </article>
        @empty
            <p class="lia-admin-kit-empty lia-admin-equipment-empty">{{ $emptyMessage }}</p>
        @endforelse
    </div>
</div>
