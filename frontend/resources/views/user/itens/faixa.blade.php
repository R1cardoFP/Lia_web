{{-- Topo preto das listas de equipamentos --}}
<section class="lia-faixa">
    <div class="lia-faixa-lista">
        <div class="lia-faixa-titulo">
            <nav class="lia-caminho" aria-label="Caminho">
                <a href="{{ url('/') }}">Início</a><span aria-hidden="true">/</span>
                <a href="{{ route('catalogo') }}">Catálogo</a><span aria-hidden="true">/</span>
                <span aria-current="page">{{ $category->description }}</span>
            </nav>
            <h1 class="lia-h1">{{ $category->description }}</h1>
        </div>
        @include('user.partials.catalog-pesquisa')
    </div>
</section>
