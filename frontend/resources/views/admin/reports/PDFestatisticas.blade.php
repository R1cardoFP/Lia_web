<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <title>Relatório de Estatísticas</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
        h1 { font-size: 16px; margin-bottom: 4px; }
        h2 { font-size: 13px; margin-top: 16px; border-bottom: 1px solid #ccc; padding-bottom: 3px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border: 1px solid #ccc; padding: 5px; text-align: left; }
        th { background: #f2f2f2; }
    </style>
</head>
<body>
    <h1>Relatório de Estatísticas</h1>
    <p>Período: {{ $stats['start_date'] ?? '-' }} a {{ $stats['end_date'] ?? '-' }} ({{ $stats['dias_periodo'] ?? 0 }} dias)</p>

    <h2>Centros de Custo com Mais Requisições</h2>
    <table>
        <thead><tr><th>Centro de Custo</th><th>Requisições</th></tr></thead>
        <tbody>
            @forelse($stats['top_cost_centers'] ?? [] as $row)
                <tr><td>{{ $row['name'] }}</td><td>{{ $row['total'] }}</td></tr>
            @empty
                <tr><td colspan="2">Sem dados no período.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Material Mais Requisitado</h2>
    <table>
        <thead><tr><th>Material</th><th>Quantidade</th></tr></thead>
        <tbody>
            @forelse($stats['top_materials'] ?? [] as $row)
                <tr><td>{{ $row['nome'] }}</td><td>{{ $row['total'] }}</td></tr>
            @empty
                <tr><td colspan="2">Sem dados no período.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Material com Mais Receita</h2>
    <table>
        <thead><tr><th>Material</th><th>Receita (€)</th></tr></thead>
        <tbody>
            @forelse($stats['top_revenue'] ?? [] as $row)
                <tr><td>{{ $row['nome'] }}</td><td>{{ number_format((float) $row['dinheiro_gerado'], 2, ',', '.') }} €</td></tr>
            @empty
                <tr><td colspan="2">Sem dados no período.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Material Mais Requisitado por Centro</h2>
    <table>
        <thead><tr><th>Centro de Custo</th><th>Material</th><th>Quantidade</th></tr></thead>
        <tbody>
            @forelse($stats['top_by_cost_center'] ?? [] as $row)
                <tr><td>{{ $row['centro'] }}</td><td>{{ $row['material'] }}</td><td>{{ $row['total'] }}</td></tr>
            @empty
                <tr><td colspan="3">Sem dados no período.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Ocupação do Espaço LIA</h2>
    <table>
        <thead><tr><th>Posto</th><th>Reservas</th><th>Dias Ocupados</th><th>Taxa de Ocupação</th></tr></thead>
        <tbody>
            @forelse($stats['lia_occupancy'] ?? [] as $row)
                <tr>
                    <td>Posto {{ $row['space_code'] }}</td>
                    <td>{{ $row['total_reservas'] }}</td>
                    <td>{{ $row['dias_ocupados'] }}</td>
                    <td>{{ $row['taxa_ocupacao'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="4">Sem postos ativos.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
