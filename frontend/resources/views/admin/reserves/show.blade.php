@extends('adminlte::page')

@section('title', 'Reserva')

@section('content')
@php
    $reserveStateId = (int) $reserve->reserveState->id;
    $isRefusedOrCancelled = in_array($reserveStateId, [3, 10], true);
    $statusBadge = 'badge-secondary';
    if ($reserveStateId === 1) {
        $statusBadge = 'badge-warning';
    } elseif (in_array($reserveStateId, [2, 5, 6], true)) {
        $statusBadge = 'badge-success';
    } elseif (in_array($reserveStateId, [3, 4, 10], true)) {
        $statusBadge = 'badge-danger';
    } elseif (in_array($reserveStateId, [7, 8, 9], true)) {
        $statusBadge = 'badge-info';
    }

    $inicioPrev = \Carbon\Carbon::parse($reserve->start_date)->format('d/m');
    $fimPrev = \Carbon\Carbon::parse($reserve->end_date)->format('d/m');
    $dataEntrega = $reserve->delivery_date ? \Carbon\Carbon::parse($reserve->delivery_date)->format('d/m/Y') : 'Entregue';
    $dataDevolucao = $reserve->return_date ? \Carbon\Carbon::parse($reserve->return_date)->format('d/m/Y') : 'Devolvido';

    $decisaoClass = 'is-complete';
    $decisaoTexto = 'Autorizada';
    $entregaClass = 'is-complete';
    $entregaTexto = $dataEntrega;
    $devolucaoClass = 'is-complete';
    $devolucaoTexto = $dataDevolucao;

    if ($reserveStateId === 1) {
        $decisaoClass = 'is-current';
        $decisaoTexto = 'Por decidir';
        $entregaClass = '';
        $entregaTexto = 'Prevista: ' . $inicioPrev;
        $devolucaoClass = '';
        $devolucaoTexto = 'Prevista: ' . $fimPrev;
    } elseif ($reserveStateId === 2) {
        $entregaClass = 'is-current';
        $entregaTexto = 'Prevista: ' . $inicioPrev;
        $devolucaoClass = '';
        $devolucaoTexto = 'Prevista: ' . $fimPrev;
    } elseif ($reserveStateId === 7) {
        $devolucaoClass = 'is-current';
        $devolucaoTexto = 'Prevista: ' . $fimPrev;
    } elseif ($reserveStateId === 4) {
        $devolucaoClass = 'is-error';
        $devolucaoTexto = 'Era até ' . $fimPrev;
    } elseif (in_array($reserveStateId, [6, 9], true)) {
        $devolucaoTexto = $dataDevolucao . ', fora de prazo';
    } elseif ($reserveStateId === 3) {
        $decisaoClass = 'is-error';
        $decisaoTexto = 'Não autorizada';
        $entregaClass = 'is-cancelled';
        $entregaTexto = 'Sem efeito';
        $devolucaoClass = 'is-cancelled';
        $devolucaoTexto = 'Sem efeito';
    } elseif ($reserveStateId === 10) {
        if ($reserve->delivery_date) {
            $devolucaoClass = 'is-error';
            $devolucaoTexto = 'Cancelada';
        } else {
            $decisaoClass = 'is-error';
            $decisaoTexto = 'Cancelada';
            $entregaClass = 'is-cancelled';
            $entregaTexto = 'Sem efeito';
            $devolucaoClass = 'is-cancelled';
            $devolucaoTexto = 'Sem efeito';
        }
    }
@endphp
<div class="container-fluid lia-reserve-detail">
    <header class="lia-admin-page-heading">
        <nav aria-label="Navegação estrutural">
            <ol class="lia-admin-breadcrumb">
                <li><a href="{{ route('admin.home') }}">Painel</a></li>
                <li><a href="{{ route('reserves.all') }}">Reservas</a></li>
                <li aria-current="page">N.º {{ $reserve->id }} · {{ $reserve->reserveState->description }}</li>
            </ol>
        </nav>
        <h1>Reserva n.º {{ $reserve->id }}</h1>
    </header>

    <section class="card lia-reserve-status-card" aria-label="Estado da reserva">
        <div class="card-body">
            <div class="lia-reserve-status-heading">
                <h2>Estado</h2>
                <span class="badge {{ $statusBadge }}">{{ $reserve->reserveState->description }}</span>
            </div>
            <ol class="lia-reserve-timeline">
                <li class="is-complete">
                    <span class="lia-reserve-step-marker">1</span>
                    <strong>Pedido</strong>
                    @if ($reserve->created_at)
                        <span>{{ \Carbon\Carbon::parse($reserve->created_at)->format('d/m/Y') }}</span>
                    @endif
                </li>
                <li class="{{ $decisaoClass }}">
                    <span class="lia-reserve-step-marker">2</span>
                    <strong>Decisão</strong>
                    <span>{{ $decisaoTexto }}</span>
                </li>
                <li class="{{ $entregaClass }}">
                    <span class="lia-reserve-step-marker">3</span>
                    <strong>Entrega</strong>
                    <span>{{ $entregaTexto }}</span>
                </li>
                <li class="{{ $devolucaoClass }}">
                    <span class="lia-reserve-step-marker">4</span>
                    <strong>Devolução</strong>
                    <span>{{ $devolucaoTexto }}</span>
                </li>
            </ol>
        </div>
    </section>

    <div class="row lia-reserve-metadata">
        <div class="col-md-3">
            <div class="card card-dark card-outline">
                <div class="card-header">
                    Quem pediu
                </div>
                <div class="card-body">
                    <ul class="list-group list-group-unbordered mb-3">
                        <li class="list-group-item">
                            <b>Nome:</b>
                            <div class="float-right">{{ $reserve->user->name }}</div>
                        </li>
                        
                        <li class="list-group-item">
                            <b>ID Utilizador:</b>
                            <div class="float-right text-muted font-weight-bold">{{ $reserve->user->id }}</div>
                        </li>
                        <li class="list-group-item">
                            <b>Nº Aluno:</b>
                            <div class="float-right">{{ $reserve->user->n_aluno ?? 'N/A' }}</div>
                        </li>
                        <li class="list-group-item">
                            <b>Email:</b>
                            <div class="float-right">{{ $reserve->user->email }}</div>
                        </li>
                        <li class="list-group-item">
                            <b>Telefone:</b>
                            <div class="float-right">{{ $reserve->user->phone }}</div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="col-md-9">
            <div class="card card-dark card-outline">
                <div class="card-header">
                    Dados da reserva
                </div>

                @php
                    $start = \Carbon\Carbon::parse($reserve->start_date);
                    $end = \Carbon\Carbon::parse($reserve->end_date);
                    $dias = 0;

                    if ($reserve->ciclica_id == 1 || $reserve->ciclica_id == null) {
                        $dias = $start->diffInDays($end) + 1;
                        if ($dias == 0) $dias = 1;
                    } else {
                        $diaSemanaAlvo = $reserve->ciclica_id - 2;
                        $dias = $start->diffInDaysFiltered(function (\Carbon\Carbon $date) use ($diaSemanaAlvo) {
                            return $date->dayOfWeek === $diaSemanaAlvo;
                        }, $end);

                        if ($end->dayOfWeek === $diaSemanaAlvo) {
                            $dias++;
                        }
                        if ($dias == 0) $dias = 1;
                    }

                    $custo_calculado = 0;

                    foreach ($reserve_itens as $ri) {
                        $custo_calculado += (($ri->item->price_day ?? 0) * $dias * ($ri->quantity ?? 1));
                    }

                    foreach ($reserve_kits as $rk) {
                        $custo_calculado += (($rk->kit->price_day ?? 0) * $dias * ($rk->quantity ?? 1));
                    }
                @endphp

                <div class="card-body">
                    <ul class="list-group list-group-unbordered mb-3">
                        <li class="list-group-item">
                            <b>Descrição: </b>{{ $reserve->description }}
                        </li>
                        <li class="list-group-item">
                            <b>Data de inicio: </b> {{ \Carbon\Carbon::parse($reserve->start_date)->format('d/m/Y') }}
                        </li>
                        <li class="list-group-item">
                            <b>Data de fim: </b>{{ \Carbon\Carbon::parse($reserve->end_date)->format('d/m/Y') }}
                        </li>
                        <li class="list-group-item">
                            <b>Cíclica: </b>{{ optional($reserve->ciclica)->dia_semana ?? '—' }}
                        </li>
                        <li class="list-group-item">
                            <b>Estado da reserva: </b>{{ $reserve->reserveState->description }}
                        </li>
                        <li class="list-group-item">
                            <b>Centro de custos: </b>{{ $reserve->costCenter->name }}
                        </li>
                        <li class="list-group-item">
                            <b>Custo Estimado ({{ $dias }} {{ $dias == 1 ? 'dia' : 'dias' }}): </b>
                            <span class="text-info font-weight-bold">{{ number_format($reserve->estimated_cost, 2, ',', '.') }} €</span>
                        </li>

                        @if (in_array($reserve->reserveState->id, [2, 4, 5, 6, 7, 8, 9]))
                        <li class="list-group-item d-flex justify-content-start align-items-center">
                            <b>Requisição(PDF): </b>
                            <a href="{{ route('pdf-download', $reserve->id) }}" class="btn btn-sm lia-btn-principal ml-2">
                                <i class="fas fa-file-pdf"></i> Download
                            </a>
                        </li>
                        @endif

                        <li class="list-group-item">
                            <b>Estado do Pagamento: </b>
                            @if(in_array($reserve->reserve_state_id, [3, 10]))
                                —
                            @elseif($reserve->cost == 0 && $reserve->reserve_state_id == 1)
                                <span class="badge badge-secondary">Por calcular</span>
                            @elseif($reserve->is_paid)
                                <span class="badge badge-success">Paga</span>
                            @else
                                <span class="badge badge-danger">Por Pagar</span>
                            @endif
                        </li>

                        @if (in_array($reserve->reserveState->id, [4, 5, 6, 7, 8, 9]))
                        <li class="list-group-item">
                            <b>Data de Entrega do Equipamento: </b> {{ \Carbon\Carbon::parse($reserve->delivery_date)->format('d/m/Y') }}
                        </li>
                        @endif

                        @if (in_array($reserve->reserveState->id, [5, 6, 8, 9]))
                        <li class="list-group-item">
                            <b>Data da Retoma do Equipamento: </b> {{ \Carbon\Carbon::parse($reserve->return_date)->format('d/m/Y') }}
                        </li>
                        @endif

                        @if($reserve->return_notes)
                        <li class="list-group-item" style="background-color: #fff3f3;">
                            <b class="text-danger"><i class="fas fa-exclamation-triangle"></i> Problema na Devolução: </b>
                            <span class="text-danger">{{ $reserve->return_notes }}</span>
                        </li>
                        @endif
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <br>

    {{-- AÇÕES --}}
    <div class="row lia-reserve-actions">
        <div class="container-fluid">

            {{-- Estado 1: Pendente - Autorizar / Recusar --}}
            @if ($reserve->reserveState->id == 1)
            <div class="lia-reserve-primary-actions">
                <form action="{{ route('reserve.autorize', $reserve->id) }}" method="post">
                    @csrf
                    <button type="submit" class="btn lia-btn-positivo">Autorizar</button>
                </form>
                <form action="{{ route('reserve.decline', $reserve->id) }}" method="post">
                    @csrf
                    <button type="submit" class="btn lia-btn-perigo">Recusar</button>
                </form>
            </div>
            @endif

            {{-- Marcar como Paga (exceto estados 1, 3 e 10) --}}
            @if (!$reserve->is_paid && !in_array($reserve->reserve_state_id, [1, 3, 10]))
            <div class="mt-3 mb-3">
                <form action="{{ route('reserve.pay', $reserve->id) }}" method="post">
                    @csrf
                    <button type="submit" class="btn lia-btn-positivo font-weight-bold" onclick="return confirm('Confirmar pagamento desta reserva?')">
                        Marcar como Paga <i class="fas fa-euro-sign"></i>
                    </button>
                </form>
            </div>
            @endif

            {{-- Cancelar Reserva (exceto se já não autorizada/concluída/devolvida/cancelada) --}}
            @if (!in_array($reserve->reserveState->id, [3, 5, 6, 8, 9, 10]))
            <div class="mt-3 mb-3">
                <form action="{{ route('reserve.admincancel', $reserve->id) }}" method="post"
                      onsubmit="return confirm('Tem a certeza que quer cancelar esta reserva? As unidades atribuídas voltam a ficar disponíveis.');">
                    @csrf
                    <button type="submit" class="btn lia-btn-perigo">
                        <i class="fas fa-ban"></i> Cancelar Reserva
                    </button>
                </form>
            </div>
            @endif

            {{-- Estado 2: Autorizada - Atribuição de Equipamento (Entrega) --}}
            {{-- FORMULÁRIO DE ENTREGA COMPLETO (KITS + ITENS) --}}
@if ($reserve->reserveState->id == 2)
<div class="card card-warning card-outline mt-3">
    <div class="card-header">
        <h3 class="card-title">Atribuição de Equipamento (Entrega)</h3>
    </div>
    <div class="card-body">
        <form action="{{ route('reserve.deliver', $reserve->id) }}" method="POST">
            @csrf
            <div class="row">
                
                {{-- A. ATRIBUIR KITS --}}
                @foreach ($reserve_kits as $rk)
                        @php
                            $assignedKitCount = $rk->assigned_count;
                            $quantidadeKitPedida = $rk->quantity ?? 1;
                            $toAssignKit = $quantidadeKitPedida - $assignedKitCount;
                            $kitAtual = $rk->kit;
                            $kitsDisponiveis = $rk->available_unities;
                        @endphp

                        @if ($toAssignKit > 0)
                            @if (count($kitsDisponiveis) < $toAssignKit)
                            <div class="col-12">
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <strong>{{ optional($kitAtual)->name }} (Kit):</strong>
                                    foram pedidas {{ $toAssignKit }} mala(s), mas só há {{ count($kitsDisponiveis) }} disponível(is) para atribuir.
                                    As restantes estão <strong>incompletas</strong> (uma peça está em manutenção ou já foi entregue individualmente noutra reserva) ou já atribuídas a outra reserva em curso.
                                </div>
                            </div>
                            @endif

                            @for ($i = 0; $i < $toAssignKit; $i++)
                            <div class="col-md-4 mb-3" style="background-color: #f8f9fa; padding: 10px; border-radius: 8px;">
                                <label class="text-primary">
                                    <strong><i class="fas fa-box"></i> {{ optional($kitAtual)->name }} (KIT)</strong>
                                    <br><small class="text-dark">Unid. {{ $i + 1 }}/{{ $toAssignKit }}</small>
                                </label>
                                <select name="atribuicao_kit[{{ $rk->id }}][]" class="form-control border-primary" required>
                                    <option value="">-- Escolha LIA do Kit --</option>
                                    @foreach($kitsDisponiveis as $unity)
                                        <option value="{{ $unity->id }}">LIA: {{ $unity->lia_code }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @endfor
                        @endif
                    @endforeach

                {{-- 2. ATRIBUIR UNIDADES FÍSICAS DOS ITENS --}}
                @foreach ($reserve_itens as $ri)
                    @php
                        $assignedCount = $ri->assigned_count;

                        $quantidadePedida = $ri->quantity ?? 1;
                        $toAssign = $quantidadePedida - $assignedCount;

                        $unidadesDisponiveis = $ri->available_unities;
                    @endphp

                    @if ($toAssign > 0)
                        @if (count($unidadesDisponiveis) < $toAssign)
                        <div class="col-12">
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle"></i>
                                <strong>{{ $ri->item->nome }} (Equipamento):</strong>
                                foram pedidas {{ $toAssign }} unidade(s), mas só há {{ count($unidadesDisponiveis) }} unidade(s) solta(s) disponível(is) para atribuir.
                                As restantes estão <strong>dentro de um kit desta reserva</strong> ou já atribuídas a outra reserva em curso — por isso não podem ser entregues individualmente.
                            </div>
                        </div>
                        @endif

                        @for ($i = 0; $i < $toAssign; $i++)
                        <div class="col-md-4 mb-3">
                            <label>
                                <strong>{{ $ri->item->nome }} (Equipamento)</strong>
                                <br><small>Unid. {{ $i + 1 }}/{{ $toAssign }}</small>
                            </label>
                            <select name="atribuicao[{{ $ri->id }}][]" class="form-control" required>
                                <option value="">-- Escolha LIA do Equipamento --</option>
                                @foreach($unidadesDisponiveis as $unity)
                                    <option value="{{ $unity->id }}">LIA: {{ $unity->lia_code }} (Ref: {{ $unity->ipvc_ref ?? 'N/A' }})</option>
                                @endforeach
                            </select>
                        </div>
                        @endfor
                    @endif
                @endforeach

            </div>
            
            <button type="submit" class="btn lia-btn-positivo btn-lg mt-3">
                <i class="fas fa-truck"></i> Confirmar Entrega
            </button>
        </form>
    </div>
</div>
@endif  

            {{-- Estados 4 e 7: Receber equipamento --}}
            @if (in_array($reserve->reserveState->id, [4, 7]))
            <div class="d-flex mb-3">
                <form action="{{ route('reserve.receive', $reserve->id) }}" method="post" class="mr-2">
                    @csrf
                    <button type="submit" class="btn lia-btn-positivo" onclick="return confirm('Confirmas que o material veio todo e sem danos? A reserva fica concluída.')">
                        <i class="fas fa-check"></i> Receber e finalizar
                    </button>
                </form>
                <button type="button" class="btn lia-btn-perigo" data-toggle="modal" data-target="#modalProblema">
                    <i class="fas fa-exclamation-triangle"></i> Receber com danos
                </button>
            </div>

            <div class="modal fade" id="modalProblema" tabindex="-1" role="dialog" aria-labelledby="modalProblemaLabel" aria-hidden="true">
                <div class="modal-dialog" role="document">
                    <div class="modal-content border-danger">
                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title" id="modalProblemaLabel">
                                <i class="fas fa-exclamation-triangle"></i> Receber com danos
                            </h5>
                            <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <form action="{{ route('reserve.receive', $reserve->id) }}" method="post">
                            @csrf
                            <div class="modal-body">
                                
                                <p><strong>1. Selecione as unidades avariadas:</strong></p>
                                <div style="max-height: 180px; overflow-y: auto; border: 1px solid #ccc; padding: 10px; border-radius: 5px; margin-bottom: 15px; background-color: #f8f9fa;">
                                    
                                    {{-- Listar KITS para Checkbox --}}
                                    @foreach ($reserve_kits as $rk)
                                        @php
                                            $kit = $rk->kit;
                                            $assignedKitUnities = $rk->assigned_unities;
                                        @endphp
                                        @if($kit)
                                            @foreach($assignedKitUnities as $unity)
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="broken_kits[]" value="{{ $unity->id }}" id="kit_{{ $unity->id }}">
                                                    <label class="form-check-label text-danger font-weight-bold" for="kit_{{ $unity->id }}">
                                                        [KIT] {{ $kit->name }} (LIA: {{ $unity->lia_code }})
                                                    </label>
                                                </div>
                                            @endforeach
                                        @endif
                                    @endforeach

                                    {{-- Listar ITENS para Checkbox --}}
                                    @foreach ($reserve_itens as $ri)
                                        @php
                                            $item = $ri->item;
                                            $assignedUnities = $ri->assigned_unities;
                                        @endphp
                                        @if($item)
                                            @foreach($assignedUnities as $unity)
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="broken_items[]" value="{{ $unity->id }}" id="item_{{ $unity->id }}">
                                                    <label class="form-check-label text-danger font-weight-bold" for="item_{{ $unity->id }}">
                                                        [EQUIPAMENTO] {{ $item->nome }} (LIA: {{ $unity->lia_code }})
                                                    </label>
                                                </div>
                                            @endforeach
                                        @endif
                                    @endforeach

                                </div>

                                <p><strong>2. Descreva o problema geral:</strong></p>
                                <div class="form-group">
                                    <textarea class="form-control" name="return_notes" rows="3" placeholder="Ex: O utilizador deixou cair a câmara com o LIA XPTO..." required></textarea>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn lia-btn-neutro" data-dismiss="modal">Cancelar</button>
                                <button type="submit" class="btn lia-btn-perigo">Confirmar receção com danos</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            @endif

            {{-- Estados 8 e 9: Finalizar reserva --}}
            @if (in_array($reserve->reserveState->id, [8, 9]))
            <div class="mt-3">
                <form action="{{ route('reserve.finalize', $reserve->id) }}" method="post">
                    @csrf
                    <button type="submit" class="btn lia-btn-positivo">Finalizar Reserva</button>
                </form>
            </div>
            @endif

        </div>
    </div>
    <br>
{{-- KITS DA RESERVA (VISUALIZAÇÃO) --}}
    <div class="card card-dark card-outline">
        <div class="card-header">Kits</div>
        <div class="card-body">
            <table class="table table-hover lia-admin-mobile-table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>Descrição / Quantidade</th>
                        <th>Estado / LIA Atribuído</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reserve_kits as $rk)
                            @php $k = $rk->kit; @endphp
                            @if ($k)
                            <tr>
                                <td data-label="Nome">{{ $k->name }}</td>
                                <td data-label="Descrição / Quantidade">
                                    {{ $k->description }}
                                    <span class="badge badge-secondary ml-2">Qtd: {{ $rk->quantity ?? 1 }}</span>
                                </td>
                                <td data-label="Estado / LIA Atribuído">
                                    @php $assignedKitUnities = $rk->assigned_unities; @endphp

                                    @if (count($assignedKitUnities) > 0)
                                        @foreach($assignedKitUnities as $unity)
                                            <span class="badge badge-info mb-1" style="font-size: 14px;">LIA: {{ $unity->lia_code }}</span><br>
                                        @endforeach
                                    @elseif ($isRefusedOrCancelled)
                                        <span class="badge badge-secondary">Não entregue</span>
                                    @else
                                        <span class="badge badge-warning">Pendente de Entrega</span>
                                    @endif
                                </td>
                            </tr>
                            @endif
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- EQUIPAMENTOS DA RESERVA (VISUALIZAÇÃO) --}}
    <div class="card card-dark card-outline mt-3">
        <div class="card-header">Equipamentos</div>
        <div class="card-body">
            <table class="table table-hover lia-admin-mobile-table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>Modelo / Quantidade</th>
                        <th>Estado / LIA Atribuído</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reserve_itens as $ri)
                    <tr>
                        <td data-label="Nome">{{ $ri->item->nome }}</td>
                        <td data-label="Modelo / Quantidade">
                            {{ $ri->item->model }} 
                            <span class="badge badge-secondary ml-2">Qtd: {{ $ri->quantity ?? 1 }}</span>
                        </td>
                        <td data-label="Estado / LIA Atribuído">
                            @php $assignedUnities = $ri->assigned_unities; @endphp

                            @if (count($assignedUnities) > 0)
                                @foreach($assignedUnities as $unity)
                                    <span class="badge badge-info mb-1" style="font-size: 14px;">LIA: {{ $unity->lia_code }}</span><br>
                                @endforeach
                            @elseif ($isRefusedOrCancelled)
                                <span class="badge badge-secondary">Não entregue</span>
                            @else
                                <span class="badge badge-warning">Pendente de Entrega</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>


</div>
@endsection
