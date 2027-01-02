@extends('adminlte::page')

@section('title', 'Novo Kit')

@section('content')
    <div class="lia-admin-kit-form-page">
        <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
            <li><a href="{{ route('admin.home') }}">Painel</a></li>
            <li><a href="{{ route('kits.index') }}">Kits</a></li>
            <li aria-current="page">Criar kit</li>
        </ol>
        <header class="lia-admin-equipment-heading lia-admin-kit-form-heading">
            <div>
                <h1>Criar kit</h1>
                <p>Preencha os dados do kit antes de configurar as unidades.</p>
            </div>
        </header>

        <form action="{{ route('kits.store') }}" enctype="multipart/form-data" method="POST" class="lia-admin-kit-form">
            @csrf
            @method('POST')
            <section class="card lia-admin-equipment-form-card">
                <div class="card-body">
                    <div class="lia-admin-kit-fields">
                        <div class="form-group">
                            <label for="name">Nome</label>
                            <input type="text" name="name" id="name" class="form-control" value="{{ old('name') }}">
                            @if($errors->has('name'))
                                <span class="text-danger">{{ $errors->first('name') }}</span>
                            @endif
                        </div>
                        <div class="form-group">
                            <label for="description">Descrição</label>
                            <input type="text" name="description" id="description" class="form-control" value="{{ old('description') }}">
                            @if($errors->has('description'))
                                <span class="text-danger">{{ $errors->first('description') }}</span>
                            @endif
                        </div>
                        <div class="form-group">
                            <label for="preco">Preço (€)</label>
                            <input type="number" name="price" step="0.01" id="preco" class="form-control" value="{{ old('price') }}">
                            @if($errors->has('price'))
                                <span class="text-danger">{{ $errors->first('price') }}</span>
                            @endif
                        </div>
                        <div class="form-group">
                            <label for="price_day">Preço por dia (€)</label>
                            <input type="number" name="price_day" step="0.01" id="price_day" class="form-control" value="{{ old('price_day') }}">
                            @if($errors->has('price_day'))
                                <span class="text-danger">{{ $errors->first('price_day') }}</span>
                            @endif
                        </div>
                        <div class="form-group">
                            <label for="quantity">Quantidade total</label>
                            <input type="number" name="quantity" id="quantity" class="form-control" value="{{ old('quantity') }}">
                            @if($errors->has('quantity'))
                                <span class="text-danger">{{ $errors->first('quantity') }}</span>
                            @endif
                        </div>
                        <div class="form-group lia-admin-kit-image-field">
                            <label for="image">Imagem para o kit</label>
                            <input type="file" class="form-control-file" name="image" id="image">
                            @if($errors->has('image'))
                                <span class="text-danger">{{ $errors->first('image') }}</span>
                            @endif
                        </div>
                    </div>
                </div>
            </section>

            <div class="lia-admin-kit-form-actions">
                <button type="submit" class="btn lia-btn-principal">Seguinte</button>
            </div>
        </form>
    </div>
@endsection