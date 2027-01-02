@extends('adminlte::page')

@section('title', 'Editar categoria')

@section('content')
<main class="lia-admin-category-form-page">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ url('/admin/categories') }}">Categorias</a></li>
        <li aria-current="page">Editar categoria</li>
    </ol>

    <header class="lia-admin-page-heading">
        <h1>Editar categoria</h1>
    </header>

    <form action="{{ route('category.update', $categoria->id) }}" method="POST" enctype="multipart/form-data"
        class="lia-admin-category-form">
        @csrf
        @method('POST')

        <div class="form-group">
            <label for="description">Nome</label>
            <input id="description" type="text" name="description" class="form-control"
                value="{{ old('description', $categoria->description) }}" required>
            @error('description')
                <span class="text-danger">{{ $message }}</span>
            @enderror
        </div>

        <div class="lia-admin-category-current-image">
            <img src="{{ asset(ltrim($categoria->image, '/')) }}" alt="{{ $categoria->description }}">
        </div>

        <div class="form-group">
            <label for="image">Trocar imagem</label>
            <div class="lia-admin-category-file-control">
                <input id="image" type="file" class="sr-only" name="image" accept=".jpg,.jpeg,.png,.webp">
                <label class="lia-admin-category-upload" for="image">
                    <span aria-hidden="true" class="lia-admin-category-upload-icon">&#8593;</span>
                    <span>
                        <strong>Escolher imagem</strong>
                        <small>JPEG, PNG ou WebP, até 2 MB</small>
                    </span>
                </label>
                <span id="image-name" class="lia-admin-category-file-name" aria-live="polite">Nenhum ficheiro selecionado.</span>
            </div>
            @error('image')
                <span class="text-danger d-block">{{ $message }}</span>
            @enderror
        </div>

        <div class="lia-admin-category-form-actions">
            <button type="submit" class="btn lia-btn-principal">Guardar</button>
            <a href="{{ url('/admin/categories') }}" class="btn lia-btn-neutro">Cancelar</a>
        </div>
    </form>
</main>
@endsection

@section('js')
<script>
    document.getElementById('image').addEventListener('change', function () {
        var file = this.files && this.files[0];
        document.getElementById('image-name').textContent = file ? file.name : 'Nenhum ficheiro selecionado.';
    });
</script>
@endsection
