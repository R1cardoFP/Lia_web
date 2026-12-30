@extends('index')

@section('title', 'Calendário dos postos · LIA Reservas')

@section('pagina')
<section class="lia-faixa">
    <div class="lia-faixa-lista">
        <div class="lia-faixa-titulo">
            <nav class="lia-caminho" aria-label="Caminho">
                <a href="{{ url('/lia-space') }}">Espaço LIA</a><span aria-hidden="true">/</span>
                <span aria-current="page">Calendário dos postos</span>
            </nav>
            <h1 class="lia-h1">Calendário dos postos</h1>
        </div>
    </div>
</section>

{{-- O lia.js pede os postos e as reservas e desenha a grelha --}}
<main id="conteudo" class="lia-largura lia-agenda" data-lia-agenda="{{ url('/lia-space') }}" data-hoje="{{ $hoje }}">
    <section class="lia-agenda-dia" aria-label="Postos livres por data">
        <div class="lia-campo">
            <label for="data-disponibilidade">Ver postos no dia</label>
            <input type="date" id="data-disponibilidade" value="{{ $hoje }}">
        </div>
        <div class="lia-agenda-postos" id="postos-disponibilidade" aria-live="polite"></div>
    </section>
    <div class="lia-horarios-titulo">
        <h2 class="lia-h2" id="agenda-mes" aria-live="polite"></h2>
        <button type="button" data-mes="-1" aria-label="Mês anterior">‹</button>
        <button type="button" data-mes="1" aria-label="Mês seguinte">›</button>
    </div>
    <div class="lia-agenda-caixa" role="region" aria-labelledby="agenda-mes" tabindex="0">
        <p>A carregar as reservas…</p>
    </div>
    <div class="lia-legenda">
        <span><i></i>Livre</span>
        <span><i class="is-ocupado"></i>Ocupado</span>
        <span><i class="is-inativo"></i>Inativo</span>
    </div>
    <section class="lia-ficha lia-agenda-ficha" aria-live="polite" aria-label="Detalhes da reserva" hidden></section>
</main>
@endsection
