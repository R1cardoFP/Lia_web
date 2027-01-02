@extends('adminlte::page')

@section('title', 'Todas as Reservas')

@section('content')
<div class="lia-admin-reserves">
    <div class="lia-admin-page-heading">
        <nav aria-label="Navegação estrutural">
            <ol class="lia-admin-breadcrumb">
                <li><a href="{{ route('admin.home') }}">Painel</a></li>
                <li aria-current="page">Reservas</li>
            </ol>
        </nav>
        <h1>Reservas</h1>
    </div>

    @include('admin.reserves._tabs')

    <div class="table-responsive lia-admin-reserve-table-wrap">
        <table id="reserves" class="table lia-admin-reserve-table">
            <thead>
                <tr>
                    <th>Reservante</th>
                    <th class="no-sort">Descrição</th>
                    <th>Realizada em</th>
                    <th>Início</th>
                    <th>Fim</th>
                    <th>Cíclica</th>
                    <th>Estado da reserva</th>
                    <th>Pagamento</th>
                    <th class="no-sort lia-lista-acoes-titulo"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($reserves as $reserve)
                    <tr>
                        <td data-label="Reservante">{{ $reserve->user->name }}</td>
                        <td data-label="Descrição">{{ $reserve->description }}</td>
                        <td data-label="Realizada em" data-order="{{ \Carbon\Carbon::parse($reserve->created_at)->format('Y-m-d H:i') }}">{{ \Carbon\Carbon::parse($reserve->created_at)->format('d/m/Y H:i') }}</td>
                        <td data-label="Início" data-order="{{ \Carbon\Carbon::parse($reserve->start_date)->format('Y-m-d') }}">{{ \Carbon\Carbon::parse($reserve->start_date)->format('d/m/Y') }}</td>
                        <td data-label="Fim" data-order="{{ \Carbon\Carbon::parse($reserve->end_date)->format('Y-m-d') }}">{{ \Carbon\Carbon::parse($reserve->end_date)->format('d/m/Y') }}</td>
                        <td data-label="Cíclica">{{ $reserve->ciclica->dia_semana ?? '—' }}</td>
                        <td data-label="Estado">{{ $reserve->reserveState->description }}</td>
                        <td data-label="Pagamento">
                            @if (in_array($reserve->reserve_state_id, [3, 10]))
                                —
                            @elseif ($reserve->cost == 0 && $reserve->reserve_state_id == 1)
                                <span class="badge badge-secondary">Por calcular</span>
                            @elseif ($reserve->is_paid)
                                <span class="badge badge-success">Paga</span>
                            @else
                                <span class="badge badge-danger">Por pagar</span>
                            @endif
                        </td>
                        <td data-label="Ação" class="lia-lista-acoes-celula">
                            <a href="{{ route('reserves.show', $reserve->id) }}" class="btn lia-btn-neutro lia-btn-lista">Ver reserva</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

@section('js')
    <script>
        jQuery(function($){
            var table = 
            $('#reserves').DataTable({
                "order": [[ 2, "desc" ]], // ORDENAÇÃO NOVA: Coluna índice 2 (Realizada em) de forma decrescente
                "columnDefs": [{ targets: 'no-sort', orderable: false }]
            });
        })
    </script>
@endsection