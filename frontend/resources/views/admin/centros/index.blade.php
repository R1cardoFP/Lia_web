@extends('adminlte::page')

@section('title', 'Centros de custos')

@section('content')
@php
    $totalCost = $centros->sum('total_cost');
    $totalDebt = $centros->sum('total_debt');
@endphp
<main class="lia-admin-cost-centers">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li aria-current="page">Centros de custos</li>
    </ol>

    <header class="lia-admin-page-heading lia-admin-cost-centers-heading">
        <h1>Centros de custos</h1>
        <a href="{{ route('centro.create') }}" class="btn btn-dark">Criar centro</a>
    </header>

    <div class="lia-admin-cost-centers-table-wrap">
        <table id="centros" class="table lia-admin-cost-centers-table">
            <thead>
                <tr>
                    <th>Nome</th>
                    <th>Utilizadores autorizados</th>
                    <th>Custo total</th>
                    <th>Por pagar</th>
                    <th>Estado</th>
                    <th class="no-sort">Ações</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($centros as $centro)
                    @php
                        $authorizedNames = [];
                        if ((int) $centro->id === 1) {
                            $authorizedNames[] = 'Todos';
                        } else {
                            foreach ($cost_center_user as $centerUser) {
                                if ((int) $centerUser->cost_center_id !== (int) $centro->id) {
                                    continue;
                                }
                                foreach ($users as $user) {
                                    if ((int) $centerUser->user_id === (int) $user->id) {
                                        $authorizedNames[] = $user->name;
                                        break;
                                    }
                                }
                            }
                        }
                        $authorizedUsers = implode(', ', $authorizedNames);
                        $centroAtivo = (int) ($centro->active ?? 1) === 1;
                    @endphp
                    <tr>
                        <td data-label="Nome" class="lia-admin-cost-center-name">{{ $centro->name }}</td>
                        <td data-label="Utilizadores autorizados">{{ $authorizedUsers !== '' ? $authorizedUsers : '—' }}</td>
                        <td data-label="Custo total" data-order="{{ $centro->total_cost }}">
                            {{ number_format($centro->total_cost, 2, ',', '.') }} €
                        </td>
                        <td data-label="Por pagar" data-order="{{ $centro->total_debt }}"
                            @if ((float) $centro->total_debt > 0) class="lia-admin-cost-debt" @endif>
                            {{ number_format($centro->total_debt, 2, ',', '.') }} €
                        </td>
                        <td data-label="Estado">
                            <span class="lia-admin-cost-status {{ $centroAtivo ? 'is-active' : 'is-inactive' }}">
                                {{ $centroAtivo ? 'Ativo' : 'Inativo' }}
                            </span>
                        </td>
                        <td data-label="Ações" class="lia-admin-cost-center-actions">
                            <a href="{{ route('centro.pagar', $centro->id) }}">Pagar</a>
                            <a href="{{ route('centro.reservas', $centro->id) }}">Reservas</a>
                            <a href="{{ route('centro.edit', $centro->id) }}">Editar</a>
                            @if ((int) $centro->id !== 1)
                                @if ($centroAtivo)
                                    <form action="{{ route('centro.destroy', $centro->id) }}" method="POST"
                                        onsubmit="return confirm('Desativar este centro? Deixa de poder ser escolhido em novas reservas, mas as reservas e os valores mantêm-se.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="lia-admin-cost-action-danger">Desativar</button>
                                    </form>
                                @else
                                    <form action="{{ route('centro.activate', $centro->id) }}" method="POST">
                                        @csrf
                                        @method('PUT')
                                        <button type="submit" class="lia-admin-cost-action-success">Reativar</button>
                                    </form>
                                @endif
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="2">Total</th>
                    <th data-order="{{ $totalCost }}">{{ number_format($totalCost, 2, ',', '.') }} €</th>
                    <th data-order="{{ $totalDebt }}">{{ number_format($totalDebt, 2, ',', '.') }} €</th>
                    <th colspan="2"></th>
                </tr>
            </tfoot>
        </table>
    </div>
</main>
@endsection

@section('js')
<script>
    jQuery(function ($) {
        $('#centros').DataTable({
            order: [],
            columnDefs: [{ targets: 'no-sort', orderable: false }],
            language: {
                url: '//cdn.datatables.net/plug-ins/1.10.25/i18n/Portuguese.json'
            },
            initComplete: function () {
                var search = document.querySelector('#centros_filter input');
                if (search) {
                    search.setAttribute('placeholder', 'Pesquisar');
                    search.setAttribute('aria-label', 'Pesquisar centros de custos');
                }
            }
        });
    });
</script>
@endsection
