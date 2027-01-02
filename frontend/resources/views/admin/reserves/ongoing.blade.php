@extends('adminlte::page')

@section('title', 'Reservas em Curso')

@section('content')
<div class="lia-admin-reserves">
    <div class="lia-admin-page-heading">
        <nav aria-label="Navegação estrutural">
            <ol class="lia-admin-breadcrumb">
                <li><a href="{{ route('admin.home') }}">Painel</a></li>
                <li><a href="{{ route('reserves.all') }}">Reservas</a></li>
                <li aria-current="page">Em curso</li>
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
                    <th>Dias até ao fim da reserva</th>
                    <th>Cíclica</th>
                    <th>Estado da reserva</th>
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
                        <td data-label="Dias até ao fim">
                            @php
                                $hoje = \Carbon\Carbon::today();
                                $fim = \Carbon\Carbon::parse($reserve->end_date)->startOfDay();
                                $diasAteFim = $hoje->diffInDays($fim, false);
                            @endphp
                            @if ($diasAteFim > 0)
                                {{ $diasAteFim }} dia(s)
                            @elseif ($diasAteFim === 0)
                                Termina hoje
                            @else
                                {{ abs($diasAteFim) }} dia(s) em atraso
                            @endif
                        </td>
                        <td data-label="Cíclica">{{ $reserve->ciclica->dia_semana ?? '—' }}</td>
                        <td data-label="Estado">{{ $reserve->reserveState->description }}</td>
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
            "order": [[ 2, "desc" ]],
            "columnDefs": [{ targets: 'no-sort', orderable: false }]});
        })
    </script>
@endsection