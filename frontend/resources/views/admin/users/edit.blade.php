@extends('adminlte::page')

@section('title', 'Editar permissões')

@section('content')
<main class="lia-admin-user-permissions">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('user.index') }}">Utilizadores</a></li>
        <li><a href="{{ route('user.show', $user->id) }}">{{ $user->name ?: 'Utilizador' }}</a></li>
        <li aria-current="page">Permissões</li>
    </ol>

    <header class="lia-admin-page-heading">
        <h1>Editar permissões</h1>
    </header>

    <form action="{{ route('user.update', $user->id) }}" method="POST" class="lia-admin-user-permissions-form">
        @csrf
        @method('PUT')

        <fieldset>
            <legend>Permissão no sistema</legend>
            @foreach ($user_types as $type)
                <label class="lia-admin-user-role">
                    <input type="radio" id="user-type-{{ $type->id }}" name="user_type_id" value="{{ $type->id }}"
                        {{ (string) old('user_type_id', $user->user_type_id) === (string) $type->id ? 'checked' : '' }}>
                    <span>{{ $type->description }}</span>
                </label>
            @endforeach
        </fieldset>

        <div class="lia-admin-user-permissions-actions">
            <button type="submit" class="btn lia-btn-principal">Guardar</button>
            <a href="{{ route('user.show', $user->id) }}" class="btn lia-btn-neutro">Cancelar</a>
        </div>
    </form>
</main>
@endsection
