@extends('adminlte::page')

@section('title', 'Categorias')

@section('content')
<main class="lia-admin-categories">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li aria-current="page">Categorias</li>
    </ol>

    <header class="lia-admin-page-heading lia-admin-categories-heading">
        <h1>Categorias</h1>
        <a href="{{ route('category.create') }}" class="btn btn-dark">Nova categoria</a>
    </header>

    <ul class="lia-admin-category-list">
        @forelse ($categories as $category)
            <li class="lia-admin-category">
                <img src="{{ asset(ltrim($category->image, '/')) }}" alt="{{ $category->description }}">
                <h2>{{ $category->description }}</h2>
                <div class="lia-admin-category-actions">
                    <a href="{{ route('category.edit', ['id' => $category->id]) }}">Editar</a>
                    <form action="{{ route('category.destroy', $category->id) }}" method="POST"
                        onsubmit="return confirm('Eliminar esta categoria?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit">Eliminar</button>
                    </form>
                </div>
            </li>
        @empty
            <li class="lia-admin-category-empty">Ainda não existem categorias.</li>
        @endforelse
    </ul>
</main>
@endsection
