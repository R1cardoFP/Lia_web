@extends('adminlte::page')

@section('title', 'Criar posto')

@section('content')
<div class="lia-admin-space-form-page">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('space.index') }}">Espaço LIA</a></li>
        <li aria-current="page">Criar posto</li>
    </ol>
    <header class="lia-admin-equipment-heading lia-admin-space-form-heading">
        <h1>Criar posto {{ $id }}</h1>
    </header>

    <form action="{{ route('space.store', $id) }}" method="POST" class="lia-admin-space-form">
        @csrf
        @method('POST')

        <section class="card lia-admin-equipment-form-card">
            <div class="card-body">
                <h2>Dados do posto</h2>
                <div class="lia-admin-space-fields">
                    <div class="form-group">
                        <label for="description">Descrição</label>
                        <input class="form-control" type="text" name="description" id="description">
                        @if($errors->has('description'))
                            <span class="text-danger">{{ $errors->first('description') }}</span>
                        @endif
                    </div>
                    <div class="form-group">
                        <label for="pc">Computador</label>
                        <input class="form-control" type="text" name="pc" id="pc">
                        @if($errors->has('pc'))
                            <span class="text-danger">{{ $errors->first('pc') }}</span>
                        @endif
                    </div>
                    <div class="form-group">
                        <label for="teclado">Teclado</label>
                        <input class="form-control" type="text" name="teclado" id="teclado">
                        @if($errors->has('teclado'))
                            <span class="text-danger">{{ $errors->first('teclado') }}</span>
                        @endif
                    </div>
                    <div class="form-group">
                        <label for="rato">Rato</label>
                        <input class="form-control" type="text" name="rato" id="rato">
                        @if($errors->has('rato'))
                            <span class="text-danger">{{ $errors->first('rato') }}</span>
                        @endif
                    </div>
                    <div class="form-group">
                        <label for="lia_code">Código LIA</label>
                        <input class="form-control" type="text" name="lia_code" id="lia_code">
                        @if($errors->has('lia_code'))
                            <span class="text-danger">{{ $errors->first('lia_code') }}</span>
                        @endif
                    </div>
                    <div class="form-group">
                        <label for="price">Custo por dia (€)</label>
                        <input class="form-control" type="number" name="price" step="0.01" id="price">
                        @if($errors->has('price'))
                            <span class="text-danger">{{ $errors->first('price') }}</span>
                        @endif
                    </div>
                </div>
            </div>
        </section>

        <section class="card lia-admin-equipment-form-card lia-admin-space-items-card">
            <div class="card-body">
                <h2>Outro equipamento do posto</h2>
                <ul class="lia-admin-space-items" id="list-item" aria-live="polite"></ul>
                <p id="lia-admin-space-no-items" class="text-muted">Ainda não há equipamento adicionado.</p>
                <button type="button" class="btn lia-btn-editar" data-add-equipment>Adicionar equipamento</button>
                @if($errors->has('itens.*'))
                    <span class="text-danger d-block mt-2">{{ $errors->first('itens.*') }}</span>
                @endif
            </div>
        </section>

        <div class="lia-admin-space-form-actions">
            <button type="submit" class="btn lia-btn-principal">Criar posto</button>
        </div>
    </form>
</div>
@endsection

@section('js')
    @include('admin.lia_space._posto-script')
@endsection
