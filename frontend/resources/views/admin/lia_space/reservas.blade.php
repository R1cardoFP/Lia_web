@extends('adminlte::page')

@section('title', 'Reservas de postos')

@section('content')
<div class="lia-admin-space-reservations">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('space.index') }}">Espaço LIA</a></li>
        <li aria-current="page">Reservas de postos</li>
    </ol>
    <header class="lia-admin-equipment-heading">
        <h1>Reservas de postos</h1>
    </header>

    <div class="table-responsive lia-admin-space-reservations-table">
        <table id="reserves" class="table table-hover">
            <thead>
                <tr>
                    <th>Reservado por</th>
                    <th class="no-sort">Motivo</th>
                    <th>Início</th>
                    <th>Fim</th>
                    <th>Custo</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($reservas as $reserve)
                    @php
                        $user = $users->firstWhere('id', $reserve->user_id);
                    @endphp
                    <tr>
                        <td>{{ $user ? $user->name : '—' }}</td>
                        <td>{{ $reserve->description }}</td>
                        <td data-order="{{ \Carbon\Carbon::parse($reserve->start_date)->format('Y-m-d') }}">{{ \Carbon\Carbon::parse($reserve->start_date)->format('d/m/Y') }}</td>
                        <td data-order="{{ \Carbon\Carbon::parse($reserve->end_date)->format('Y-m-d') }}">{{ \Carbon\Carbon::parse($reserve->end_date)->format('d/m/Y') }}</td>
                        <td class="lia-valor">{{ number_format($reserve->cost, 2, ',', '.') }} €</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

@section('js')
<script>
    jQuery(function ($) {
        $('#reserves').DataTable({
            columnDefs: [{ targets: 'no-sort', orderable: false }]
        });
    });
</script>
@endsection
