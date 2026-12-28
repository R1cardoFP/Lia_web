<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <title>Resumo do Centro de Custo</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #333; }
        h1 { text-align: center; font-size: 18px; margin-bottom: 4px; }
        h2 { font-size: 13px; margin: 18px 0 6px; }
        .subtitulo { text-align: center; color: #777; margin-bottom: 16px; font-size: 10px; }
        .cabecalho { margin-bottom: 10px; }
        .cabecalho td { border: none; padding: 0; vertical-align: middle; }
        .cabecalho .lab { text-align: right; font-size: 10px; color: #555; }
        .info td { border: none; padding: 2px 8px 2px 0; }
        table.cabecalho tr, table.info tr { background-color: transparent !important; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #ccc; padding: 5px 6px; text-align: left; vertical-align: top; }
        th { background-color: #f2f2f2; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        tbody tr:nth-child(even) { background-color: #fafafa; }
        .totais td { width: 25%; }
        .valor { text-align: right; white-space: nowrap; }
        .excluida { color: #999; }
        .vazio { text-align: center; color: #999; padding: 20px; }
        .nota { margin-top: 14px; font-size: 9px; color: #777; }
    </style>
</head>
<body>
    <table class="cabecalho">
        <tr>
            <td>
                <img src="{{ 'data:image/png;base64,' . base64_encode(file_get_contents(public_path('images/default.png'))) }}" width="200" height="80">
            </td>
            <td class="lab">
                <strong>Laboratório de Interação e Audiovisuais (L 3.6)</strong><br>
                lia.estg.ipvc.pt
            </td>
        </tr>
    </table>

    <h1>Resumo do Centro de Custo</h1>
    <p class="subtitulo">
        Gerado em {{ \Carbon\Carbon::now()->format('d/m/Y H:i') }}
        @if (optional(Auth::user())->name)
            por {{ Auth::user()->name }}
        @endif
    </p>

    <table class="info">
        <tr>
            <td><strong>Centro:</strong></td>
            <td>{{ $centro->name }}</td>
        </tr>
        <tr>
            <td><strong>Estado:</strong></td>
            <td>{{ (int) ($centro->active ?? 1) === 1 ? 'Ativo' : 'Inativo' }}</td>
        </tr>
        <tr>
            <td><strong>Período:</strong></td>
            <td>
                {{ \Carbon\Carbon::parse($dataInicio)->format('d/m/Y') }}
                a {{ \Carbon\Carbon::parse($dataFim)->format('d/m/Y') }}
            </td>
        </tr>
    </table>

    <h2>Totais</h2>
    <table class="totais">
        <tr>
            <th>Reservas no período</th>
            <td>{{ $totais->reservas ?? 0 }}</td>
            <th>Contabilizadas</th>
            <td>{{ $totais->contabilizadas ?? 0 }}</td>
        </tr>
        <tr>
            <th>Custo total</th>
            <td class="valor">{{ number_format($totais->custo_total ?? 0, 2, ',', '.') }} €</td>
            <th>Pendentes</th>
            <td>{{ $totais->pendentes ?? 0 }}</td>
        </tr>
        <tr>
            <th>Pago</th>
            <td class="valor">{{ number_format($totais->pago ?? 0, 2, ',', '.') }} €</td>
            <th>Não autorizadas</th>
            <td>{{ $totais->nao_autorizadas ?? 0 }}</td>
        </tr>
        <tr>
            <th>Por pagar</th>
            <td class="valor">{{ number_format($totais->por_pagar ?? 0, 2, ',', '.') }} €</td>
            <th>Canceladas</th>
            <td>{{ $totais->canceladas ?? 0 }}</td>
        </tr>
    </table>

    <h2>Reservas de equipamento</h2>
    @if ($reservas->count() > 0)
        <table>
            <thead>
                <tr>
                    <th>Reservante</th>
                    <th>Descrição</th>
                    <th>Início</th>
                    <th>Fim</th>
                    <th>Estado</th>
                    <th class="valor">Custo</th>
                    <th>Pagamento</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($reservas as $reserva)
                    @php($contaParaTotais = !empty($reserva->conta_para_totais))
                    <tr class="{{ $contaParaTotais ? '' : 'excluida' }}">
                        <td>{{ $reserva->user->name ?? '—' }}</td>
                        <td>{{ $reserva->description }}</td>
                        <td>{{ \Carbon\Carbon::parse($reserva->start_date)->format('d/m/Y') }}</td>
                        <td>{{ \Carbon\Carbon::parse($reserva->end_date)->format('d/m/Y') }}</td>
                        <td>{{ $reserva->reserveState->description ?? '—' }}</td>
                        <td class="valor">
                            @if ($contaParaTotais)
                                {{ number_format($reserva->cost ?? 0, 2, ',', '.') }} €
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            @if (!$contaParaTotais)
                                —
                            @elseif ($reserva->is_paid)
                                Paga
                            @else
                                Por pagar
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="vazio">Sem reservas neste período.</p>
    @endif

    <p class="nota">
        Os valores referem-se às reservas de equipamento deste centro com início no período indicado.
        Pendentes, não autorizadas e canceladas não entram nos totais.
        Estes valores podem diferir dos totais acumulados do centro (por exemplo, pagamentos registados
        diretamente no centro ou reservas do Espaço LIA).
    </p>
</body>
</html>
