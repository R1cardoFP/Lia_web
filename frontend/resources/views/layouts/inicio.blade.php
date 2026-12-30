@extends('index')

@section('title', 'LIA Reservas')

@section('pagina')
<main id="conteudo">
    <section class="lia-capa" data-lia-slides>
        <div class="lia-capa-texto">
            <h1 class="lia-h1">Reservas de equipamento audiovisual do&nbsp;LIA</h1>
            <p>Este é o site do Laboratório de Interação e Audiovisuais da ESTG&#8209;IPVC para reservar câmaras, lentes, iluminação, áudio e tripés. Para alunos e docentes.</p>
            <div class="lia-capa-botoes">
                <a href="{{ route('catalogo') }}" class="lia-botao lia-botao-claro">Ver o catálogo</a>
                @guest
                    <a href="{{ route('login') }}" class="lia-botao lia-botao-linha">Entrar</a>
                @else
                    <a href="{{ route('perfil.reserves') }}" class="lia-botao lia-botao-linha">As minhas reservas</a>
                @endguest
            </div>
        </div>
        <div class="lia-capa-foto">
            <div class="lia-slides">
                <img src="{{ url('/images/lia/luzes.jpg') }}" alt="" class="is-on" style="object-position: 46% 0">
                <img src="{{ url('/images/lia/microfone.jpg') }}" alt="" style="object-position: 35% 50%">
                <img src="{{ url('/images/lia/lentes.jpg') }}" alt="">
                <img src="{{ url('/images/lia/tripe.jpg') }}" alt="" style="object-position: 50% 30%">
            </div>
            @include('layouts.slides-botoes', ['total' => 4])
        </div>
    </section>

    <section class="lia-passos">
        <h2 class="lia-h2">Como reservar</h2>
        <ol>
            <li><span class="lia-titulo">Escolher</span><span>Indica as datas e adiciona o equipamento ao carrinho.</span></li>
            <li><span class="lia-titulo">Pedir</span><span>Envia o pedido com o motivo e o centro de custos.</span></li>
            <li><span class="lia-titulo">Aguardar</span><span>O LIA analisa o pedido e responde por email.</span></li>
            <li><span class="lia-titulo">Levantar e devolver</span><span>No LIA, no horário de atendimento do técnico.</span></li>
        </ol>
    </section>
</main>
@endsection
