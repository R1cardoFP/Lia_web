@extends('adminlte::page')

@section('title', 'Criar equipamento')

@section('content')
<div class="lia-admin-equipment lia-admin-equipment-form-page">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('itens.index') }}">Equipamentos</a></li>
        <li aria-current="page">Criar equipamento</li>
    </ol>

    <header class="lia-admin-equipment-heading lia-admin-equipment-form-heading">
        <h1>Criar equipamento</h1>
        <p>Passo 1 de 2</p>
    </header>

    <section class="card lia-admin-equipment-form-card">
        <div class="card-body">
            <form action="{{ route('itens.store') }}" enctype="multipart/form-data" method="POST">
                @csrf
                <div class="lia-admin-item-fields">
                    <div class="form-group">
                        <label for="nome">Nome</label>
                        <input type="text" id="nome" name="nome" class="form-control" value="{{ old('nome') }}">
                        <span class="text-danger">{{ $errors->first('nome') }}</span>
                    </div>

                    <div class="form-group">
                        <label for="model">Modelo</label>
                        <input type="text" id="model" name="model" class="form-control" value="{{ old('model') }}">
                        <span class="text-danger">{{ $errors->first('model') }}</span>
                    </div>

                    <div class="form-group">
                        <label for="categoria_id">Categoria</label>
                        <select id="categoria_id" name="categoria_id" class="form-control">
                            @foreach ($categorias as $cat)
                                <option value="{{ $cat->id }}" {{ old('categoria_id') == $cat->id ? 'selected' : '' }}>
                                    {{ $cat->description }}
                                </option>
                            @endforeach
                        </select>
                        <span class="text-danger">{{ $errors->first('categoria_id') }}</span>
                    </div>

                    <div class="form-group">
                        <label for="quantity">Quantidade total</label>
                        <input type="number" id="quantity" name="quantity" class="form-control" value="{{ old('quantity') }}">
                        <span class="text-danger">{{ $errors->first('quantity') }}</span>
                    </div>

                    <div class="form-group">
                        <label for="preco">Preço do equipamento (€)</label>
                        <input type="number" id="preco" name="preco" class="form-control" step="0.01" value="{{ old('preco') }}">
                        <span class="text-danger">{{ $errors->first('preco') }}</span>
                    </div>

                    <div class="form-group">
                        <label for="price_day">Preço por dia (€)</label>
                        <input type="number" id="price_day" name="price_day" class="form-control" step="0.01" value="{{ old('price_day') }}">
                        <span class="text-danger">{{ $errors->first('price_day') }}</span>
                    </div>

                    <div class="form-group">
                        <label for="acessorio">Acessórios</label>
                        <input type="text" id="acessorio" name="acessorio" class="form-control" value="{{ old('acessorio') }}">
                        <span class="text-danger">{{ $errors->first('acessorio') }}</span>
                    </div>

                    <div class="form-group">
                        <label for="observation">Observações</label>
                        <input type="text" id="observation" name="observation" class="form-control" value="{{ old('observation') }}">
                        <span class="text-danger">{{ $errors->first('observation') }}</span>
                    </div>

                    <div class="form-group lia-admin-item-image-field">
                        <label for="image">Imagem do equipamento</label>
                        <input type="file" id="image" name="image" class="form-control-file">
                        <small>JPEG, PNG ou WebP, até 2 MB</small>
                        <span class="text-danger">{{ $errors->first('image') }}</span>
                    </div>
                </div>

                <button type="submit" class="btn lia-btn-principal">Seguinte</button>
            </form>
        </div>
    </section>
</div>
@endsection
