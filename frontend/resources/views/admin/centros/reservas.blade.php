@extends('adminlte::page')

@section('title', 'Reservas do centro')

@section('content')
@php
    $reservasContabilizadas = $reserves->filter(function ($reserve) {
        return !in_array((int) ($reserve->reserve_state_id ?? 0), [1, 3, 10], true);
    });
    $totalCostCents = $reservasContabilizadas->sum(function ($reserve) {
        return (int) round((float) ($reserve->cost ?? 0) * 100);
    });
    $paidCents = $reservasContabilizadas->filter(function ($reserve) {
        return (int) ($reserve->is_paid ?? 0) === 1;
    })->sum(function ($reserve) {
        return (int) round((float) ($reserve->cost ?? 0) * 100);
    });
    $debtCents = $totalCostCents - $paidCents;
    $topEquipmentMaximum = $topEquipamentos->max('total') ?: 1;
    $centroAtivo = (int) ($centro->active ?? 1) === 1;
@endphp
<main class="lia-admin-cost-center-reservations">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('centro.index') }}">Centros de custos</a></li>
        <li aria-current="page">Reservas do {{ $centro->name }}</li>
    </ol>

    <header class="lia-admin-page-heading lia-admin-cost-summary-heading">
        <h1>{{ $centro->name }}</h1>
        <div>
            <span class="lia-admin-cost-status {{ $centroAtivo ? 'is-active' : 'is-inactive' }}">
                {{ $centroAtivo ? 'Ativo' : 'Inativo' }}
            </span>
            <a href="{{ route('centro.edit', $centro->id) }}" class="btn lia-btn-editar">Editar centro</a>
        </div>
    </header>

    <section class="lia-admin-cost-summary-stats" aria-label="Resumo dos custos">
        <article class="lia-admin-cost-summary-stat">
            <strong>{{ number_format($totalCostCents / 100, 2, ',', '.') }} €</strong>
            <span>Custo total do centro</span>
        </article>
        <article class="lia-admin-cost-summary-stat is-paid">
            <strong>{{ number_format($paidCents / 100, 2, ',', '.') }} €</strong>
            <span>Pago</span>
        </article>
        <article class="lia-admin-cost-summary-stat">
            <strong>{{ number_format($debtCents / 100, 2, ',', '.') }} €</strong>
            <span>Por pagar</span>
        </article>
    </section>

    <section class="lia-admin-cost-summary-panels">
        @if ($topEquipamentos->isNotEmpty())
            <article class="lia-admin-cost-summary-panel">
                <h2>Equipamentos mais requisitados</h2>
                <ol class="lia-admin-cost-top-equipment">
                    @foreach ($topEquipamentos as $equipamento)
                        @php
                            $equipmentWidth = min(100, max(0, (float) $equipamento['total'] / (float) $topEquipmentMaximum * 100));
                        @endphp
                        <li>
                            <div>
                                <span>{{ $equipamento['nome'] }}</span>
                                <strong>{{ $equipamento['total'] }}</strong>
                            </div>
                            <span class="lia-admin-cost-top-bar">
                                <span style="width: {{ $equipmentWidth }}%"></span>
                            </span>
                        </li>
                    @endforeach
                </ol>
            </article>
        @endif

        <article class="lia-admin-cost-summary-panel lia-admin-cost-export-panel">
            <h2>Exportar resumo</h2>
            <p>PDF com as reservas e os totais do centro no período escolhido.</p>
            <form action="{{ route('centro.exportar', $id) }}" method="POST">
                @csrf
                <div class="form-group">
                    <label for="data_inicio">De</label>
                    <input type="date" id="data_inicio" name="data_inicio" class="form-control"
                        value="{{ old('data_inicio') }}" required>
                </div>
                <div class="form-group">
                    <label for="data_fim">Até</label>
                    <input type="date" id="data_fim" name="data_fim" class="form-control"
                        value="{{ old('data_fim') }}" required>
                </div>
                <button type="submit" class="btn lia-btn-principal">Exportar PDF</button>
            </form>
        </article>
    </section>

    <section class="lia-admin-cost-reservations">
        <h2>Reservas</h2>
        <div class="lia-admin-cost-center-table-wrap">
            <table id="reservas-centro" class="table lia-admin-cost-reservations-table">
                <thead>
                    <tr>
                        <th>Requisitante</th>
                        <th>Motivo</th>
                        <th>Início</th>
                        <th>Fim</th>
                        <th>Estado</th>
                        <th>Pagamento</th>
                        <th class="no-sort lia-lista-acoes-titulo">Ação</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reserves as $reserve)
                        <tr>
                            <td data-label="Requisitante">{{ $reserve->user->name ?? '—' }}</td>
                            <td data-label="Motivo">{{ $reserve->description }}</td>
                            <td data-label="Início" data-order="{{ \Carbon\Carbon::parse($reserve->start_date)->format('Y-m-d') }}">
                                {{ \Carbon\Carbon::parse($reserve->start_date)->format('d/m/Y') }}
                            </td>
                            <td data-label="Fim" data-order="{{ \Carbon\Carbon::parse($reserve->end_date)->format('Y-m-d') }}">
                                {{ \Carbon\Carbon::parse($reserve->end_date)->format('d/m/Y') }}
                            </td>
                            <td data-label="Estado">
                                <span class="lia-admin-cost-reserve-state">{{ $reserve->reserveState->description ?? '—' }}</span>
                            </td>
                            <td data-label="Pagamento">
                                @if (in_array($reserve->reserve_state_id, [3, 10]))
                                    —
                                @elseif ($reserve->cost == 0 && $reserve->reserve_state_id == 1)
                                    <span class="lia-admin-cost-payment is-pending">Por calcular</span>
                                @elseif ($reserve->is_paid)
                                    <span class="lia-admin-cost-payment is-paid">Paga</span>
                                @else
                                    <span class="lia-admin-cost-payment is-due">Por pagar</span>
                                @endif
                            </td>
                            <td data-label="Ação" class="lia-lista-acoes-celula">
                                <a href="{{ route('reserves.show', $reserve->id) }}" class="btn lia-btn-neutro lia-btn-lista">Ver</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</main>
@endsection

@section('js')
<script>
    jQuery(function ($) {
        $('#reservas-centro').DataTable({
            order: [],
            columnDefs: [{ targets: 'no-sort', orderable: false }]
        });
    });
</script>
@endsection
