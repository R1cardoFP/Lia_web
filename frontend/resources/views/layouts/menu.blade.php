@extends('index')

@section('title', 'Catálogo · LIA Reservas')

@section('pagina')
<section class="lia-faixa" data-lia-slides>
    <div class="lia-slides">
        <img src="{{ url('/images/lia/equipamento.jpg') }}" alt="" class="is-on">
        <img src="{{ url('/images/lia/lentes.jpg') }}" alt="" style="object-position: 50% 60%">
        <img src="{{ url('/images/lia/luzes.jpg') }}" alt="" style="object-position: 50% 22%">
        <img src="{{ url('/images/lia/microfone.jpg') }}" alt="">
    </div>
    <div class="lia-faixa-sombra"></div>
    <div class="lia-faixa-dentro">
        <h1 class="lia-h1">Catálogo</h1>
        <p>Câmaras, lentes, iluminação, áudio e acessórios para os teus trabalhos.</p>
        <a href="{{ route('user.equipamentos.all') }}" class="lia-botao lia-botao-claro">Ver todos os equipamentos</a>
    </div>
    @include('layouts.slides-botoes', ['total' => 4])
</section>
<main id="conteudo" class="lia-largura">
    <ul class="lia-categorias">
        @forelse ($categories as $category)
            <li>
                <a href="{{ route('user.categoria.index', $category->id) }}">
                    <span class="lia-categorias-foto"><img src="{{ asset(ltrim($category->image, '/')) }}" alt="" loading="lazy"></span>
                    <span class="lia-titulo">{{ $category->description }}</span>
                </a>
            </li>
        @empty
            <li>Ainda não há categorias no catálogo.</li>
        @endforelse
    </ul>
</main>
@endsection
