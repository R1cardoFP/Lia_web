@extends('adminlte::page')

@section('title', 'Editar centro')

@section('content')
@php
    $selectedUserIds = collect(old('user_ids', $authorizedUserIds))
        ->map(function ($userId) {
            return (int) $userId;
        })
        ->all();
@endphp
<main class="lia-admin-cost-center-form">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('centro.index') }}">Centros de custos</a></li>
        <li><a href="{{ route('centro.reservas', $centro->id) }}">{{ $centro->name }}</a></li>
        <li aria-current="page">Editar</li>
    </ol>

    <header class="lia-admin-page-heading">
        <h1>Editar centro</h1>
    </header>

    <form action="{{ route('centro.update', $centro->id) }}" method="POST" class="lia-admin-cost-center-form-card lia-admin-cost-center-edit-form">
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
            <fieldset class="lia-admin-cost-center-users">
                <legend>Utilizadores autorizados</legend>
                <div class="lia-admin-cost-center-user-search">
                    <label class="sr-only" for="cost-center-user-search">Pesquisar utilizador</label>
                    <input id="cost-center-user-search" type="search" class="form-control"
                        placeholder="Pesquisar utilizador" autocomplete="off">
                    <span id="cost-center-user-count" aria-live="polite">
                        {{ count($selectedUserIds) }} {{ count($selectedUserIds) === 1 ? 'escolhido' : 'escolhidos' }}
                    </span>
                </div>

                <div class="lia-admin-cost-center-user-list">
                    @forelse ($users as $user)
                        <label class="lia-admin-cost-center-user {{ in_array((int) $user->id, $selectedUserIds, true) ? 'is-selected' : '' }}"
                            data-search="{{ trim($user->name . ' ' . ($user->email ?? '')) }}">
                            <input type="checkbox" name="user_ids[]" value="{{ $user->id }}"
                                {{ in_array((int) $user->id, $selectedUserIds, true) ? 'checked' : '' }}>
                            <span class="lia-admin-cost-center-user-name">{{ $user->name }}</span>
                            @if (!empty($user->email))
                                <span class="lia-admin-cost-center-user-email">{{ $user->email }}</span>
                            @endif
                        </label>
                    @empty
                        <p class="lia-admin-cost-center-no-users">Não existem utilizadores disponíveis.</p>
                    @endforelse
                </div>

                <small class="form-text text-muted">
                    Só estas pessoas podem usar o centro nas reservas. Se não escolheres ninguém, o centro fica sem utilizadores autorizados.
                </small>
                @error('user_ids')
                    <span class="text-danger d-block">{{ $message }}</span>
                @enderror
                @error('user_ids.*')
                    <span class="text-danger d-block">{{ $message }}</span>
                @enderror
            </fieldset>
        @endif

        <div class="lia-admin-cost-center-form-actions">
            <button type="submit" class="btn lia-btn-principal">Guardar alterações</button>
            <a href="{{ route('centro.index') }}" class="btn lia-btn-neutro">Cancelar</a>
        </div>
    </form>
</main>
@endsection

@section('js')
@if ((int) $centro->id !== 1)
<script>
    (function () {
        var search = document.getElementById('cost-center-user-search');
        var count = document.getElementById('cost-center-user-count');
        var users = Array.prototype.slice.call(document.querySelectorAll('.lia-admin-cost-center-user'));

        function updateCount() {
            var selected = users.filter(function (user) {
                return user.querySelector('input[type="checkbox"]').checked;
            }).length;
            count.textContent = selected + (selected === 1 ? ' escolhido' : ' escolhidos');
        }

        search.addEventListener('input', function () {
            var query = search.value.trim().toLocaleLowerCase();
            users.forEach(function (user) {
                user.hidden = !user.dataset.search.toLocaleLowerCase().includes(query);
            });
        });

        users.forEach(function (user) {
            var checkbox = user.querySelector('input[type="checkbox"]');
            checkbox.addEventListener('change', function () {
                user.classList.toggle('is-selected', checkbox.checked);
                updateCount();
            });
        });
    }());
</script>
@endif
@endsection
