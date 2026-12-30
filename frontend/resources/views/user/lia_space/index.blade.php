@extends('index')

@section('title', 'Espaço LIA · LIA Reservas')

@section('pagina')
<section class="lia-faixa">
    <div class="lia-faixa-lista">
        <div class="lia-faixa-titulo">
            <h1 class="lia-h1">Espaço LIA</h1>
            <p>Reserva um dos postos de trabalho da sala.</p>
        </div>
        <div class="lia-sala-datas">
            <div class="lia-campo">
                <label for="sala-inicio">De</label>
                <input type="date" id="sala-inicio" value="{{ $hoje }}" min="{{ $hoje }}">
            </div>
            <div class="lia-campo">
                <label for="sala-fim">Até</label>
                <input type="date" id="sala-fim" value="{{ $hoje }}" min="{{ $hoje }}">
            </div>
            <a href="{{ url('/lia-space/callendar') }}" class="lia-botao lia-botao-claro lia-botao-pequeno">Calendário</a>
        </div>
    </div>
</section>

{{-- O lia.js pede os postos, pinta a sala e escreve a ficha --}}
<main id="conteudo" class="lia-largura lia-sala" data-lia-sala="{{ url('/lia-space') }}">
    <div class="lia-sala-centro">
        <div class="lia-sala-caixa">
            <canvas role="img" aria-label="Modelo 3D do Espaço LIA com os oito postos de trabalho"></canvas>
            <p class="lia-sala-aviso" role="status" hidden></p>
            <div class="lia-sala-zoom">
                <button type="button" aria-label="Aproximar">+</button>
                <button type="button" aria-label="Afastar">−</button>
            </div>
        </div>
        <div class="lia-sala-escolha">
            <div class="lia-sala-postos" role="group" aria-label="Escolher posto">
                @for ($n = 1; $n <= 8; $n++)
                    <button type="button" data-posto="{{ $n }}" aria-label="Posto {{ $n }}" aria-pressed="false">{{ $n }}</button>
                @endfor
            </div>
            <div class="lia-legenda lia-legenda-sala">
                <span><i></i>Livre</span>
                <span><i class="is-ocupado"></i>Ocupado</span>
                <span><i class="is-inativo"></i>Inativo</span>
                <span><i class="is-escolhido"></i>Escolhido</span>
            </div>
        </div>
        <p class="lia-sala-ajuda">Arrasta para rodar a sala. Clica num posto para ver os detalhes.</p>
    </div>
    <section class="lia-ficha lia-sala-ficha" aria-live="polite" aria-label="Posto escolhido">
        <p>A carregar os postos…</p>
    </section>
</main>
<script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/three@0.128/examples/js/controls/OrbitControls.js"></script>
<script src="{{ url('/js/lia-sala.js') }}"></script>
@endsection
