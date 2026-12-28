@extends('adminlte::page')

@section('title', 'Editar Centro de Custo')

@section('content')
<br>
    <div class="container-fluid">
        <form action="{{ route('centro.update', $centro->id) }}" method="POST">
            @csrf
            @method('PUT')

            <div class="form-group">
                <label for="name">Nome</label>
                <input id="name" type="text" name="name" class="form-control" maxlength="255"
                    value="{{ old('name', $centro->name) }}" required>
                @error('name')
                    <span class="text-danger">{{ $message }}</span>
                @enderror
            </div>

            @if ((int) $centro->id === 1)
                <div class="alert alert-info">
                    Este é o centro padrão. Todos os utilizadores podem utilizá-lo e as suas autorizações não podem ser alteradas.
                </div>
            @else
                @php($selectedUserIds = collect(old('user_ids', $authorizedUserIds))->map(fn ($userId) => (int) $userId)->all())
                <div class="form-group">
                    <label for="user_ids">Utilizadores autorizados</label>
                    <select id="user_ids" name="user_ids[]" class="form-control" multiple size="10">
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}"
                                {{ in_array((int) $user->id, $selectedUserIds, true) ? 'selected' : '' }}>
                                {{ $user->name }}{{ $user->email ? ' — ' . $user->email : '' }}
                            </option>
                        @endforeach
                    </select>
                    <small class="form-text text-muted">
                        Seleciona todos os utilizadores que podem usar este centro. Para escolher vários, mantém Ctrl premido.
                        Se não selecionares ninguém, o centro fica sem utilizadores autorizados.
                    </small>
                    @error('user_ids')
                        <span class="text-danger">{{ $message }}</span>
                    @enderror
                    @error('user_ids.*')
                        <span class="text-danger">{{ $message }}</span>
                    @enderror
                </div>
            @endif

            <button type="submit" class="btn btn-success">Guardar alterações</button>
            <a href="{{ route('centro.index') }}" class="btn btn-secondary">Cancelar</a>
        </form>
    </div>
@endsection
