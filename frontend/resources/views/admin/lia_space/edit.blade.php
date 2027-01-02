@extends('adminlte::page')

@section('title', 'Editar posto')

@section('content')
<div class="lia-admin-space-form-page">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('space.index') }}">Espaço LIA</a></li>
        <li aria-current="page">Editar posto</li>
    </ol>
    <header class="lia-admin-equipment-heading lia-admin-space-form-heading">
        <h1>Editar posto {{ $space->space_code }}</h1>
    </header>

    <form action="{{ route('lia_space.update', $space->space_code) }}" method="POST" class="lia-admin-space-form">
        @csrf
        @method('PUT')

        <section class="card lia-admin-equipment-form-card">
            <div class="card-body">
                <h2>Dados do posto</h2>
                <div class="lia-admin-space-fields">
                    <div class="form-group">
                        <label for="description">Descrição</label>
                        <input type="text" name="description" id="description" class="form-control" value="{{ old('description', $space->description) }}">
                        @if($errors->has('description'))
                            <span class="text-danger">{{ $errors->first('description') }}</span>
                        @endif
                    </div>
                    <div class="form-group">
                        <label for="pc">Computador</label>
                        <input class="form-control" type="text" name="pc" id="pc" value="{{ old('pc', $space->pc) }}">
                        @if($errors->has('pc'))
                            <span class="text-danger">{{ $errors->first('pc') }}</span>
                        @endif
                    </div>
                    <div class="form-group">
                        <label for="teclado">Teclado</label>
                        <input class="form-control" type="text" name="teclado" id="teclado" value="{{ old('teclado', $space->teclado) }}">
                        @if($errors->has('teclado'))
                            <span class="text-danger">{{ $errors->first('teclado') }}</span>
                        @endif
                    </div>
                    <div class="form-group">
                        <label for="rato">Rato</label>
                        <input class="form-control" type="text" name="rato" id="rato" value="{{ old('rato', $space->rato) }}">
                        @if($errors->has('rato'))
                            <span class="text-danger">{{ $errors->first('rato') }}</span>
                        @endif
                    </div>
                    <div class="form-group">
                        <label for="lia_code">Código LIA</label>
                        <input type="text" name="lia_code" id="lia_code" class="form-control" value="{{ old('lia_code', $space->lia_code) }}">
                        @if($errors->has('lia_code'))
                            <span class="text-danger">{{ $errors->first('lia_code') }}</span>
                        @endif
                    </div>
                    <div class="form-group">
                        <label for="cost">Custo por dia (€)</label>
                        <input type="text" name="cost" id="cost" class="form-control" value="{{ old('cost', $space->cost) }}">
                        @if($errors->has('cost'))
                            <span class="text-danger">{{ $errors->first('cost') }}</span>
                        @endif
                    </div>
                </div>
            </div>
        </section>

        <section class="card lia-admin-equipment-form-card lia-admin-space-items-card">
            <div class="card-body">
                <h2>Outro equipamento do posto</h2>
                <ul class="lia-admin-space-items" id="list-item" aria-live="polite">
                    @foreach ($itens as $item)
                        @php
                            $displayDescription = preg_replace('/^Item:\s*/', 'Equipamento: ', (string) $item->description);
                        @endphp
                        <li class="lia-admin-space-item-row">
                            <div class="lia-admin-space-item-search">
                                <label class="sr-only" for="space-equipment-search-{{ $loop->index }}">Equipamento</label>
                                <input type="text"
                                       id="space-equipment-search-{{ $loop->index }}"
                                       class="form-control lia-admin-space-search"
                                       value="{{ $displayDescription }}"
                                       placeholder="Pesquisar equipamento..."
                                       autocomplete="off">
                                <input type="hidden" name="itens[]" value="{{ $item->description }}">
                                <div class="dropdown-menu lia-admin-space-search-results" role="listbox" hidden></div>
                            </div>
                            <div class="lia-admin-space-item-code">
                                <label class="sr-only" for="space-equipment-code-{{ $loop->index }}">Código LIA</label>
                                <input type="text" id="space-equipment-code-{{ $loop->index }}" class="form-control" name="lia_codes[]" placeholder="Código LIA" value="{{ $item->lia_code }}" readonly>
                            </div>
                            <button type="button" class="btn lia-btn-perigo" data-remove-equipment>Remover</button>
                        </li>
                    @endforeach
                </ul>
                <p id="lia-admin-space-no-items" class="text-muted" @if($itens->count() > 0) hidden @endif>Ainda não há equipamento adicionado.</p>
                <button type="button" class="btn lia-btn-editar" data-add-equipment>Adicionar equipamento</button>
                @if($errors->has('itens.*'))
                    <span class="text-danger d-block mt-2">{{ $errors->first('itens.*') }}</span>
                @endif
            </div>
        </section>

        <div class="lia-admin-space-form-actions">
            <button type="submit" class="btn lia-btn-principal">Guardar</button>
        </div>
    </form>
</div>
@endsection

@section('js')
    @include('admin.lia_space._posto-script')
@endsection
