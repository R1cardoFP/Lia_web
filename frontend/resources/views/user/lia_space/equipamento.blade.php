{{-- Equipamento de um posto. Usa: posto (com pc, teclado e rato) e, se houver, itens (lista da API).
     O lia.js monta a mesma lista na ficha da sala --}}
@php
    $base = ['Computador' => $posto->pc ?? null, 'Teclado' => $posto->teclado ?? null, 'Rato' => $posto->rato ?? null];
    $extra = $itens ?? [];
@endphp
<h2 class="lia-h2">Equipamento</h2>
@if (array_filter($base) || $extra)
    <dl class="lia-dados">
        @if (array_filter($base))
            @foreach ($base as $nome => $texto)
                <div><dt>{{ $nome }}</dt><dd>{{ $texto ?: 'Não indicado' }}</dd></div>
            @endforeach
        @endif
        @foreach ($extra as $item)
            <div><dt>{{ $item['description'] ?? 'Equipamento' }}</dt><dd>{{ ($item['lia_code'] ?? null) ?: 'Sem código' }}</dd></div>
        @endforeach
    </dl>
@else
    <p>Este posto ainda não tem equipamento registado.</p>
@endif
