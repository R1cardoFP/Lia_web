{{-- Os quatro passos de uma reserva. Usa: reserva (App\Services\ReservaUtilizador) --}}
@php
    $leitor = ['feito' => 'concluído', 'atual' => 'passo atual', 'aviso' => 'concluído fora de prazo', 'erro' => 'atenção', 'espera' => 'por fazer', 'anulado' => 'sem efeito'];
@endphp
@if ($reserva->passos)
    <ol class="lia-estados" aria-label="Estado do pedido">
        @foreach ($reserva->passos as $i => [$nome, $nota, $tipo])
            <li class="is-{{ $tipo }}" @if (in_array($tipo, ['atual', 'erro'], true)) aria-current="step" @endif>
                <span class="lia-estados-bola" aria-hidden="true">
                    @if (in_array($tipo, ['feito', 'aviso'], true))
                        <svg width="14" height="14" viewBox="0 0 14 14"><path d="M2 7.5l3.2 3.2L12 3.8" fill="none" stroke="currentColor" stroke-width="2.4"/></svg>
                    @elseif ($tipo === 'erro')
                        <svg width="14" height="14" viewBox="0 0 14 14"><path d="M3 3l8 8M11 3l-8 8" fill="none" stroke="currentColor" stroke-width="2.4"/></svg>
                    @else
                        {{ $i + 1 }}
                    @endif
                </span>
                <b>{{ $nome }}<span class="lia-so-leitor">, {{ $leitor[$tipo] }}</span></b>
                <span>{{ $nota }}</span>
            </li>
        @endforeach
    </ol>
@endif
