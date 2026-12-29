@extends('index')

@section('content')
<div class="page-title">
    <nav class="breadcrumbs">
        <div class="container d-flex justify-content-between align-items-center">
            <ol class="d-flex mb-0">
                <li><a href="{{ url('/') }}"><i class="bi bi-house"></i></a></li>
                <li><a class="current" href="#">Meu Posto LIA</a></li>
            </ol>
        </div>
    </nav>
</div>

<div class="container my-4">
    <h4 class="mb-3">Posto Atual</h4>
    @if($postoAtual)
        <div class="card mb-4">
            <div class="card-body">
                <h5 class="card-title">Posto {{ $postoAtual->space_code ?? 'N/A' }}</h5>
                <p class="mb-1"><strong>Descrição:</strong> {{ $postoAtual->description }}</p>
                <p class="mb-1"><strong>Período:</strong> {{ $postoAtual->start_date }} a {{ $postoAtual->end_date }}</p>
                @if(!empty($postoAtual->cost_center_name))
                    <p class="mb-1"><strong>Centro de Custos:</strong> {{ $postoAtual->cost_center_name }}</p>
                @endif
                @if(!empty($postoAtual->pc) || !empty($postoAtual->teclado) || !empty($postoAtual->rato))
                    <p class="mb-0"><strong>Equipamento:</strong> PC {{ $postoAtual->pc ?? '-' }} | Teclado {{ $postoAtual->teclado ?? '-' }} | Rato {{ $postoAtual->rato ?? '-' }}</p>
                @endif
            </div>
        </div>
    @else
        <div class="alert alert-info mb-4">Não tens nenhum posto atribuído atualmente.</div>
    @endif

    <h4 class="mb-3">Histórico de Postos</h4>
    @if($historico->isEmpty())
        <p class="text-muted">Sem atribuições anteriores registadas.</p>
    @else
        <div class="table-responsive">
            <table class="table table-bordered table-striped">
                <thead>
                    <tr>
                        <th>Posto</th>
                        <th>Descrição</th>
                        <th>Início</th>
                        <th>Fim</th>
                        <th>Centro de Custos</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($historico as $item)
                        <tr>
                            <td>Posto {{ $item->space_code ?? 'N/A' }}</td>
                            <td>{{ $item->description }}</td>
                            <td>{{ $item->start_date }}</td>
                            <td>{{ $item->end_date }}</td>
                            <td>{{ $item->cost_center_name ?? '-' }}</td>
                            <td>
                                @if(!empty($item->ativo))
                                    <span class="badge bg-success text-white">Ativo</span>
                                @else
                                    <span class="badge bg-secondary text-white">Terminado</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
