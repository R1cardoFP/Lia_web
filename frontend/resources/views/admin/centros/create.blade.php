@extends('adminlte::page')

@section('title', 'Criar centro')

@section('content')
<main class="lia-admin-cost-center-form">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('centro.index') }}">Centros de custos</a></li>
        <li aria-current="page">Criar centro</li>
    </ol>

    <header class="lia-admin-page-heading">
        <h1>Criar centro</h1>
    </header>

    <form action="{{ route('centro.store') }}" enctype="multipart/form-data" method="POST" class="lia-admin-cost-center-form-card">
        @csrf
        @method('POST')
        <div class="form-group">
            <label for="name">Nome</label>
            <input id="name" type="text" name="name" class="form-control" value="{{ old('name') }}" required>
            @error('name')
                <span class="text-danger">{{ $message }}</span>
            @enderror
        </div>

        <div class="form-group">
            <label for="user_id">Responsável pelo centro</label>
            <select id="user_id" name="user_id" class="form-control" required>
                <option value="" disabled {{ old('user_id') ? '' : 'selected' }}>Escolher utilizador</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}" {{ (string) old('user_id') === (string) $user->id ? 'selected' : '' }}>
                        {{ $user->name }}
                    </option>
                @endforeach
            </select>
            <small class="form-text text-muted">
                Fica logo autorizado a usar o centro. Podes juntar mais pessoas depois, em Editar.
            </small>
            @error('user_id')
                <span class="text-danger">{{ $message }}</span>
            @enderror
        </div>

        <div class="lia-admin-cost-center-form-actions">
            <button type="submit" class="btn lia-btn-principal">Criar centro</button>
            <a href="{{ route('centro.index') }}" class="btn lia-btn-neutro">Cancelar</a>
        </div>
    </form>
</main>
@endsection
