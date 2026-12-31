@extends('adminlte::page')

@section('title', 'Painel')

@section('content')
<div class="lia-admin-dashboard">
    <header class="lia-admin-dashboard-heading">
        <h1>Painel</h1>
        <p><strong>{{ $totalUsers }}</strong> utilizadores registados</p>
    </header>

    <section class="lia-admin-dashboard-stats" aria-label="Resumo">
        <a class="lia-admin-stat-card" href="{{ route('reserves.pending') }}">
            <span>Por decidir</span>
            <strong>{{ $pendingCount }}</strong>
            <small>Autorizar ou recusar</small>
        </a>
        <a class="lia-admin-stat-card" href="{{ route('reserves.ongoing') }}">
            <span>Em curso</span>
            <strong>{{ $ongoingCount }}</strong>
            <small>Reservas em curso</small>
        </a>
        <div class="lia-admin-stat-card lia-admin-stat-financial">
            <span>Por pagar</span>
            <strong>{{ number_format($totalDebt, 2, ',', '.') }} €</strong>
            <small>Valor total: {{ number_format($totalCost, 2, ',', '.') }} €</small>
            @php
                $percentPaid = $totalCost > 0 ? (($totalCost - $totalDebt) / $totalCost * 100) : 0;
            @endphp
            <span class="lia-admin-progress" role="img" aria-label="{{ number_format($percentPaid, 0, ',', '.') }}% do valor pago">
                <span style="width: {{ $percentPaid }}%"></span>
            </span>
        </div>
    </section>

    <section class="lia-admin-dashboard-lists" aria-label="Reservas a acompanhar">
        <article class="card lia-admin-dashboard-card">
            <div class="card-header">
                <h2>Reservas em atraso</h2>
                <a href="{{ route('reserves.delayed') }}">Ver reservas</a>
            </div>
            <div class="card-body">
                @forelse ($delayedReserves as $reserve)
                    @php
                        $todayDate = \Carbon\Carbon::today();
                        $endDate = \Carbon\Carbon::parse($reserve->end_date);
                        $daysLate = $endDate->diffInDays($todayDate);
                    @endphp
                    <a class="lia-admin-dashboard-row" href="{{ route('reserves.show', $reserve->id) }}">
                        <span>
                            <strong>{{ optional($reserve->user)->name ?? '—' }}</strong>
                            <small>{{ \Carbon\Carbon::parse($reserve->end_date)->format('d/m/Y') }}</small>
                        </span>
                        <span class="lia-admin-status-danger">{{ $daysLate }} dias em atraso</span>
                    </a>
                @empty
                    <p class="lia-admin-empty">Não há reservas em atraso.</p>
                @endforelse
            </div>
        </article>

        <article class="card lia-admin-dashboard-card">
            <div class="card-header">
                <h2>Reservas a terminar</h2>
                <a href="{{ route('reserves.ongoing') }}">Ver reservas</a>
            </div>
            <div class="card-body">
                @php
                    $todayDate = \Carbon\Carbon::today();
                    $endingSoon = $ongoingReserves->filter(function ($reserve) use ($todayDate) {
                        return $todayDate->diffInDays(\Carbon\Carbon::parse($reserve->end_date), false) <= 5;
                    });
                @endphp
                @forelse ($endingSoon as $reserve)
                    @php
                        $daysRemaining = max(0, $todayDate->diffInDays(\Carbon\Carbon::parse($reserve->end_date), false));
                    @endphp
                    <a class="lia-admin-dashboard-row" href="{{ route('reserves.show', $reserve->id) }}">
                        <span>
                            <strong>{{ optional($reserve->user)->name ?? '—' }}</strong>
                            <small>{{ \Carbon\Carbon::parse($reserve->end_date)->format('d/m/Y') }}</small>
                        </span>
                        <span>{{ $daysRemaining === 0 ? 'Termina hoje' : $daysRemaining . ' dia(s)' }}</span>
                    </a>
                @empty
                    <p class="lia-admin-empty">Não há reservas a terminar nos próximos cinco dias.</p>
                @endforelse
            </div>
        </article>
    </section>

    @if ((!empty($labels) && !empty($values) && count($labels) === count($values)) || (!empty($topNomes) && !empty($topValores) && count($topNomes) === count($topValores)))
    <section class="lia-admin-dashboard-charts" aria-label="Estatísticas">
        @if (!empty($labels) && !empty($values) && count($labels) === count($values))
        <article class="card lia-admin-dashboard-card">
            <div class="card-header">
                <h2>Reservas por centro de custos</h2>
            </div>
            <div class="card-body lia-admin-chart-body">
                <canvas id="costCenterChart"
                        data-chart-labels="{{ json_encode($labels) }}"
                        data-chart-values="{{ json_encode($values) }}"
                        aria-label="Quantidade de reservas por centro de custos"></canvas>
            </div>
        </article>
        @endif

        @if (!empty($topNomes) && !empty($topValores) && count($topNomes) === count($topValores))
        <article class="card lia-admin-dashboard-card">
            <div class="card-header">
                <h2>Equipamentos e kits mais requisitados</h2>
            </div>
            <div class="card-body lia-admin-chart-body">
                <canvas id="topItemsChart"
                        data-chart-labels="{{ json_encode($topNomes) }}"
                        data-chart-values="{{ json_encode($topValores) }}"
                        aria-label="Equipamentos e kits mais requisitados"></canvas>
            </div>
        </article>
        @endif
    </section>
    @endif

    @if (isset($topDinheiro) && $topDinheiro->isNotEmpty())
        <article class="card lia-admin-dashboard-card lia-admin-revenue">
            <div class="card-header">
                <h2>Equipamentos e kits com mais receita</h2>
            </div>
            <div class="table-responsive">
                <table class="table lia-admin-dashboard-table">
                    <thead>
                        <tr>
                            <th>Posição</th>
                            <th>Equipamento ou kit</th>
                            <th>Receita gerada</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($topDinheiro as $index => $material)
                            <tr>
                                <td>{{ $index + 1 }}.º</td>
                                <td>{{ $material['nome'] }}</td>
                                <td class="lia-valor">{{ number_format($material['dinheiro_gerado'], 2, ',', '.') }} €</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </article>
    @endif

    <section class="card lia-admin-dashboard-card lia-admin-reports">
        <div class="card-header">
            <h2>Relatórios</h2>
        </div>
        <div class="card-body">
            <div class="lia-admin-report-links">
                <a class="btn lia-btn-principal" href="{{ route('pdfitensdisp-download') }}">Equipamentos disponíveis (PDF)</a>
                <a class="btn lia-btn-principal" href="{{ route('pdfitensind-download') }}">Equipamentos indisponíveis (PDF)</a>
            </div>

            <div class="lia-admin-report-grid">
                <form action="{{ route('excelres-download') }}" method="POST">
                    @csrf
                    @method('POST')
                    <h3>Reservas de equipamento</h3>
                    <div class="lia-admin-report-dates">
                        <div class="form-group">
                            <label for="dataInicio">De</label>
                            <input type="date" id="dataInicio" name="dataInicio" class="form-control">
                        </div>
                        <div class="form-group">
                            <label for="dataFim">Até</label>
                            <input type="date" id="dataFim" name="dataFim" class="form-control">
                        </div>
                    </div>
                    <button type="submit" class="btn lia-btn-principal">Exportar Excel</button>
                </form>

                <form action="{{ route('excelreslia-download') }}" method="POST">
                    @csrf
                    @method('POST')
                    <h3>Reservas do Espaço LIA</h3>
                    <div class="lia-admin-report-dates">
                        <div class="form-group">
                            <label for="dataIniciolia">De</label>
                            <input type="date" id="dataIniciolia" name="dataIniciolia" class="form-control">
                        </div>
                        <div class="form-group">
                            <label for="dataFimlia">Até</label>
                            <input type="date" id="dataFimlia" name="dataFimlia" class="form-control">
                        </div>
                    </div>
                    <button type="submit" class="btn lia-btn-principal">Exportar Excel</button>
                </form>

                <form action="{{ route('pdfstats-download') }}" method="POST">
                    @csrf
                    @method('POST')
                    <h3>Estatísticas</h3>
                    <div class="lia-admin-report-dates">
                        <div class="form-group">
                            <label for="dataInicioStats">De</label>
                            <input type="date" id="dataInicioStats" name="dataInicioStats" class="form-control">
                        </div>
                        <div class="form-group">
                            <label for="dataFimStats">Até</label>
                            <input type="date" id="dataFimStats" name="dataFimStats" class="form-control">
                        </div>
                    </div>
                    <button type="submit" class="btn lia-btn-principal">Exportar PDF</button>
                </form>
            </div>
        </div>
    </section>
</div>
@endsection

@section('js')
@if ((!empty($labels) && !empty($values) && count($labels) === count($values)) || (!empty($topNomes) && !empty($topValores) && count($topNomes) === count($topValores)))
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var costCenterCanvas = document.getElementById('costCenterChart');
        if (costCenterCanvas) {
            new Chart(costCenterCanvas.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: JSON.parse(costCenterCanvas.dataset.chartLabels),
                    datasets: [{
                        label: 'Reservas',
                        data: JSON.parse(costCenterCanvas.dataset.chartValues),
                        backgroundColor: '#111111'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
                    plugins: { legend: { display: false } }
                }
            });
        }

        var topItemsCanvas = document.getElementById('topItemsChart');
        if (topItemsCanvas) {
            new Chart(topItemsCanvas.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: JSON.parse(topItemsCanvas.dataset.chartLabels),
                    datasets: [{
                        label: 'Unidades requisitadas',
                        data: JSON.parse(topItemsCanvas.dataset.chartValues),
                        backgroundColor: '#111111'
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: { x: { beginAtZero: true, ticks: { precision: 0 } } },
                    plugins: { legend: { display: false } }
                }
            });
        }
    });
</script>
@endif
@endsection
