@php
    $listingUrl = $stateId === 2
        ? route('itens.ocultos')
        : ($stateId === 4 ? route('itens.manutencao') : route('itens.index'));
    $stateLabel = $stateId === 2 ? 'Oculto' : ($stateId === 4 ? 'Em manutenção' : 'Ativo');
    $unitLinkText = $stateId === 4 ? 'Ver e reativar' : 'Ver unidade';
    $stateBadgeClass = $stateId === 2 ? 'badge-secondary' : ($stateId === 4 ? 'badge-warning' : 'badge-success');
    $groups = $unidades->filter(function ($unidade) {
        return $unidade->item;
    })->groupBy(function ($unidade) {
        return $unidade->item->id;
    });
@endphp

<div class="lia-admin-equipment">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li aria-current="page">Equipamentos</li>
    </ol>

    <header class="lia-admin-equipment-heading">
        <h1>Equipamentos</h1>
        <a class="btn lia-btn-principal" href="{{ route('itens.create') }}">Criar equipamento</a>
    </header>

    <nav class="lia-admin-equipment-tabs" aria-label="Estado dos equipamentos">
        <a href="{{ route('itens.index') }}" class="{{ $stateId === 1 ? 'active' : '' }}" @if($stateId === 1) aria-current="page" @endif>Ativos</a>
        <a href="{{ route('itens.ocultos') }}" class="{{ $stateId === 2 ? 'active' : '' }}" @if($stateId === 2) aria-current="page" @endif>Ocultos</a>
        <a href="{{ route('itens.manutencao') }}" class="{{ $stateId === 4 ? 'active' : '' }}" @if($stateId === 4) aria-current="page" @endif>Em manutenção</a>
    </nav>

    <div class="lia-admin-equipment-filters">
        <label class="sr-only" for="lia-equipment-search">Pesquisar equipamentos</label>
        <input id="lia-equipment-search"
               class="form-control"
               name="search"
               type="search"
               placeholder="Nome, modelo ou código LIA"
               autocomplete="off">
        <label class="sr-only" for="lia-equipment-sort">Ordenar equipamentos</label>
        <select id="lia-equipment-sort" class="form-control" name="sort">
            <option value="nome">Ordenar por: Nome (A-Z)</option>
            <option value="lia">Ordenar por: Código LIA</option>
        </select>
    </div>

    <div id="lia-equipment-list"
         class="lia-admin-equipment-list"
         data-search-url="{{ $listingUrl }}"
         data-unit-url-template="{{ route('itens.show', ['id' => '__UNIT_ID__']) }}"
         data-state-id="{{ $stateId }}"
         data-state-label="{{ $stateLabel }}"
         data-unit-link-text="{{ $unitLinkText }}"
         data-empty-message="{{ $emptyMessage }}">
        @forelse ($groups as $group)
            @php
                $firstUnit = $group->first();
                $equipment = $firstUnit->item;
                $imagePath = ltrim((string) ($equipment->image ?? ''), '/');
                $imageExists = $imagePath !== '' && is_file(public_path($imagePath));
                $unitListId = 'lia-equipment-units-' . $stateId . '-' . $equipment->id;
            @endphp
            <article class="lia-admin-equipment-card">
                <button type="button"
                        class="lia-admin-equipment-toggle"
                        aria-expanded="false"
                        aria-controls="{{ $unitListId }}">
                    <span class="lia-admin-equipment-photo">
                        @if ($imageExists)
                            <img src="{{ url('/' . $imagePath) }}" alt="{{ $equipment->nome }}" loading="lazy">
                        @else
                            <span>Sem fotografia</span>
                        @endif
                    </span>
                    <span class="lia-admin-equipment-summary">
                        <strong>{{ $equipment->nome }}</strong>
                        @if (optional($equipment->itemCategorie)->description)
                            <small>{{ $equipment->itemCategorie->description }}</small>
                        @endif
                    </span>
                    <span class="lia-admin-equipment-price">{{ number_format((float) $equipment->price_day, 2, ',', '.') }} € / dia</span>
                    <span class="lia-admin-equipment-count">
                        {{ $group->count() }} {{ $group->count() === 1 ? 'unidade' : 'unidades' }}
                    </span>
                    <span class="lia-admin-equipment-chevron" aria-hidden="true"></span>
                </button>
                <div id="{{ $unitListId }}" class="lia-admin-equipment-units" hidden>
                    @foreach ($group as $unit)
                        <div class="lia-admin-equipment-unit">
                            <strong>{{ $unit->lia_code }}</strong>
                            <span>{{ $unit->ipvc_ref }}</span>
                            <span class="badge {{ $stateBadgeClass }}">{{ $stateId === 4 ? $stateLabel : (optional($unit->itemUnityState)->description ?: $stateLabel) }}</span>
                            <a href="{{ route('itens.show', ['id' => $unit->id]) }}" class="btn lia-btn-neutro lia-btn-lista">{{ $unitLinkText }}</a>
                        </div>
                    @endforeach
                </div>
            </article>
        @empty
            <p class="lia-admin-equipment-empty">{{ $emptyMessage }}</p>
        @endforelse
    </div>
</div>
