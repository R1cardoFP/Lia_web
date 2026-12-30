@extends('adminlte::page')

@section('title', 'Utilizadores')

@section('content')
<main class="lia-admin-users">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li aria-current="page">Utilizadores</li>
    </ol>

    <header class="lia-admin-page-heading">
        <h1>Utilizadores</h1>
    </header>

    <div class="lia-admin-users-table-wrap">
        <table id="users" class="table lia-admin-users-table">
            <thead>
                <tr>
                    <th>Nome</th>
                    <th>Email</th>
                    <th>Número</th>
                    <th>Tipo</th>
                    <th class="no-sort">Ação</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr>
                        <td data-label="Nome" class="lia-admin-user-name">{{ $user->name }}</td>
                        <td data-label="Email">{{ $user->email }}</td>
                        <td data-label="Número">{{ $user->n_aluno }}</td>
                        <td data-label="Tipo">
                            @if ($user->tipo_user == 1)
                                Aluno
                            @elseif ($user->tipo_user == 2)
                                Docente
                            @elseif ($user->tipo_user == 3)
                                Funcionário
                            @elseif ($user->tipo_user == 4)
                                Outro
                            @endif
                        </td>
                        <td data-label="Ação">
                            <a href="{{ route('user.show', $user->id) }}" class="btn btn-outline-dark btn-sm">Ver</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</main>
@endsection

@section('js')
<script>
    jQuery(function ($) {
        $('#users').DataTable({
            order: [],
            columnDefs: [{ targets: 'no-sort', orderable: false }],
            language: {
                url: '//cdn.datatables.net/plug-ins/1.10.25/i18n/Portuguese.json'
            },
            initComplete: function () {
                var search = document.querySelector('#users_filter input');
                if (search) {
                    search.setAttribute('placeholder', 'Pesquisar');
                    search.setAttribute('aria-label', 'Pesquisar utilizadores');
                }
            }
        });
    });
</script>
@endsection
