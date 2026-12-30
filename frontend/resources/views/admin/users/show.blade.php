@extends('adminlte::page')

@section('title', 'Perfil de utilizador')

@section('content')
<main class="lia-admin-user-detail">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('user.index') }}">Utilizadores</a></li>
        <li aria-current="page">{{ $user->name ?: 'Utilizador' }}</li>
    </ol>

    <header class="lia-admin-page-heading lia-admin-user-heading">
        <h1>{{ $user->name ?: 'Utilizador' }}</h1>
        <a href="{{ route('user.edit', $user->id) }}" class="btn btn-dark">Editar permissões</a>
    </header>

    <div class="lia-admin-user-detail-grid">
        <section class="lia-admin-user-reservations">
            <h2>Reservas</h2>
            <div class="lia-admin-user-table-wrap">
                <table id="user-reserves" class="table lia-admin-user-reservations-table">
                    <thead>
                        <tr>
                            <th>Motivo</th>
                            <th>Início</th>
                            <th>Fim</th>
                            <th>Cíclica</th>
                            <th>Custo</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reserves as $reserve)
                            @if ($reserve->user_id == $user->id)
                                <tr>
                                    <td data-label="Motivo">{{ $reserve->description }}</td>
                                    <td data-label="Início" data-order="{{ $reserve->start_date }}">
                                        {{ \Carbon\Carbon::parse($reserve->start_date)->format('d/m/Y') }}
                                    </td>
                                    <td data-label="Fim" data-order="{{ $reserve->end_date }}">
                                        {{ \Carbon\Carbon::parse($reserve->end_date)->format('d/m/Y') }}
                                    </td>
                                    <td data-label="Cíclica">{{ $reserve->ciclica->dia_semana ?? '—' }}</td>
                                    <td data-label="Custo">{{ number_format($reserve->cost, 2, ',', '.') }} €</td>
                                    <td data-label="Estado">
                                        <span class="lia-admin-user-reserve-state">{{ $reserve->reserveState->description ?? '—' }}</span>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <aside class="lia-admin-user-data-card">
            <h2>Dados</h2>
            <dl class="lia-admin-user-data">
                <div>
                    <dt>Permissão</dt>
                    <dd>{{ $user->userType->description ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Estado</dt>
                    <dd><span class="lia-admin-user-status">{{ $user->userStatus->description ?? '—' }}</span></dd>
                </div>
                <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
                <div><dt>Telemóvel</dt><dd>{{ $user->phone }}</dd></div>
                <div><dt>Número</dt><dd>{{ $user->n_aluno }}</dd></div>
                <div><dt>Curso</dt><dd>{{ $user->curso }}</dd></div>
                <div>
                    <dt>Tipo</dt>
                    <dd>
                        @if ($user->tipo_user == 1)
                            Aluno
                        @elseif ($user->tipo_user == 2)
                            Docente
                        @elseif ($user->tipo_user == 3)
                            Funcionário
                        @elseif ($user->tipo_user == 4)
                            Outro
                        @endif
                    </dd>
                </div>
            </dl>
        </aside>
    </div>
</main>
@endsection

@section('js')
<script>
    jQuery(function ($) {
        $('#user-reserves').DataTable({
            order: [],
            columnDefs: [{ targets: 0, orderable: false }],
            language: {
                url: '//cdn.datatables.net/plug-ins/1.10.25/i18n/Portuguese.json'
            }
        });
    });
</script>
@endsection
