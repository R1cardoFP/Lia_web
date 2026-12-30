{{-- Topo preto das listas de kits --}}
<section class="lia-faixa" data-lia-slides>
    <div class="lia-slides">
        <img src="{{ url('/images/lia/mala-video.jpg') }}" alt="" class="is-on" style="object-position: 50% 62%">
        <img src="{{ url('/images/lia/tripe.jpg') }}" alt="" style="object-position: 60% 40%">
        <img src="{{ url('/images/lia/projetor.jpg') }}" alt="" style="object-position: 50% 30%">
    </div>
    <div class="lia-faixa-sombra"></div>
    <div class="lia-faixa-dentro">
        <h1 class="lia-h1">Kits</h1>
        <p>Conjuntos já preparados, com tudo o que precisas para gravar ou fotografar.</p>
        @include('user.partials.catalog-pesquisa')
    </div>
    @include('layouts.slides-botoes', ['total' => 3])
</section>
