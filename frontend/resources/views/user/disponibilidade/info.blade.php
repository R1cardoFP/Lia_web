@extends('index')

@section('title', 'Horários do técnico · LIA Reservas')

@section('pagina')
@php
    if ($mesPassou) {
        $aviso = ['Este mês já passou', 'Avança para um dos próximos meses para veres os horários.'];
    } elseif ($tinhaHorarios) {
        $aviso = ['Sem mais horários este mês', 'Os dias com horário deste mês já passaram. Vê o mês seguinte.'];
    } else {
        $aviso = ['Sem horários este mês', 'Ainda não há horários do técnico para ' . mb_strtolower($mes) . '.'];
    }
@endphp
<section class="lia-faixa">
    <div class="lia-slides">
        <img src="{{ url('/images/lia/microfone.jpg') }}" alt="" class="is-on">
    </div>
    <div class="lia-faixa-sombra"></div>
    <div class="lia-faixa-dentro lia-horarios-topo">
        <h1 class="lia-h1">Horários do técnico</h1>
        <p>Dias em que o técnico está no LIA para entregar e receber material.</p>
    </div>
</section>

<main id="conteudo" class="lia-largura lia-horarios" data-lia-horarios>
    <section class="lia-horarios-mes" aria-labelledby="lia-mes">
        <div class="lia-horarios-titulo">
            <h2 class="lia-h2" id="lia-mes">{{ $mes }}</h2>
            <a href="{{ route('disponibilidade.previous', [$month, $year]) }}" aria-label="Mês anterior">‹</a>
            <a href="{{ route('disponibilidade.next', [$month, $year]) }}" aria-label="Mês seguinte">›</a>
        </div>
        <div class="lia-dias">
            {{-- O nome de cada botão já diz o dia da semana --}}
            @foreach (['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'] as $nome)
                <span class="lia-dias-semana" aria-hidden="true">{{ $nome }}</span>
            @endforeach
            @foreach ($dias as $dia)
                <button type="button" data-dia="{{ $dia->data }}" data-nome="{{ $dia->nome }}"
                    class="lia-dia {{ $dia->descricoes && ! $dia->passou ? 'is-horario' : '' }}"
                    aria-label="{{ $dia->nome }}, {{ $dia->passou ? 'já passou' : ($dia->descricoes ? 'com horário' : 'sem horário') }}"
                    @if ($loop->first) style="grid-column-start: {{ $vazios + 1 }}" @endif
                    @if ($dia->hoje) aria-current="date" @endif
                    @if ($dia->passou) disabled @else aria-pressed="{{ $dia->data === $escolhido ? 'true' : 'false' }}" @endif>
                    <span>{{ $dia->numero }}</span>
                    @if ($dia->descricoes && ! $dia->passou)
                        <span class="lia-dia-nota">Com horário</span>
                    @endif
                </button>
            @endforeach
        </div>
        <div class="lia-legenda">
            <span><i></i>Com horário</span>
            <span><i class="is-escolhido"></i>Dia escolhido</span>
        </div>
    </section>

    <div class="lia-horarios-lado">
        {{-- Tudo escrito aqui, com escape. O lia.js só mostra e esconde --}}
        <div class="lia-ficha" aria-live="polite">
            @foreach ($proximos as $dia)
                <div data-painel="{{ $dia->data }}" {{ $dia->data === $escolhido ? '' : 'hidden' }}>
                    <h2 class="lia-h2">{{ $dia->nome }}</h2>
                    <span class="lia-estado is-concluida">Com horário</span>
                    @foreach ($dia->descricoes as $descricao)
                        <p class="lia-horas">{{ $descricao }}</p>
                    @endforeach
                </div>
            @endforeach
            <div data-painel="sem" hidden>
                <h2 class="lia-h2" data-titulo></h2>
                <span class="lia-estado">Sem horário</span>
                <p>O técnico não tem horário marcado neste dia.</p>
            </div>
            @if (! $escolhido)
                <div data-painel="aviso">
                    <h2 class="lia-h2">{{ $aviso[0] }}</h2>
                    <p>{{ $aviso[1] }}</p>
                </div>
            @endif
        </div>
        @if ($proximos)
            <section class="lia-horarios-lista">
                <h2 class="lia-h2">Dias com horário</h2>
                <ul>
                    @foreach ($proximos as $dia)
                        <li><button type="button" data-dia="{{ $dia->data }}" data-nome="{{ $dia->nome }}" aria-pressed="{{ $dia->data === $escolhido ? 'true' : 'false' }}">{{ $dia->nome }}</button></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</main>
@endsection
