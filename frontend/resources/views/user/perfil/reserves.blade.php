@extends('index')

@section('title', 'As minhas reservas · LIA Reservas')

@section('pagina')
<section class="lia-faixa" data-lia-slides>
    <div class="lia-slides">
        <img src="{{ url('/images/lia/equipamento.jpg') }}" alt="" class="is-on">
        <img src="{{ url('/images/lia/lentes.jpg') }}" alt="" style="object-position: 50% 60%">
        <img src="{{ url('/images/lia/microfone.jpg') }}" alt="">
    </div>
    <div class="lia-faixa-sombra"></div>
    <div class="lia-faixa-dentro">
        <h1 class="lia-h1">As minhas reservas</h1>
        <a href="{{ route('catalogo') }}" class="lia-botao lia-botao-claro">Nova reserva</a>
    </div>
    @include('layouts.slides-botoes', ['total' => 3])
</section>
<main id="conteudo" class="lia-largura">
    @if ($reservas->isEmpty())
        <div class="lia-vazio">
            <h2 class="lia-h2">Ainda não tens reservas</h2>
            <p>Escolhe o equipamento no catálogo e faz o teu primeiro pedido.</p>
            <a href="{{ route('catalogo') }}" class="lia-botao">Ver catálogo</a>
        </div>
    @else
        <ul class="lia-linhas lia-reservas">
            @foreach ($reservas as $reserva)
                @php
                    $inicio = $reserva->periodo->inicio;
                    $fim = $reserva->periodo->fim;
                    $nome = $reserva->nomes ?: 'Reserva n.º ' . $reserva->id;
                @endphp
                <li>
                    <span class="lia-minis">
                        @foreach (array_slice($reserva->linhas, 0, 2) as $linha)
                            @include('user.partials.catalog-image', ['image' => $linha->imagem, 'alt' => '', 'classes' => 'lia-foto-mini'])
                        @endforeach
                    </span>
                    <span class="lia-linha-nome">
                        <a href="{{ route('perfil.reserve', $reserva->id) }}">{{ $nome }}</a>
                        <span>{{ $reserva->descricao }}</span>
                    </span>
                    <span class="lia-reservas-datas">
                        @if ($inicio->equalTo($fim))
                            {{ $fim->format('d/m/Y') }}
                        @else
                            {{ $inicio->format($inicio->year === $fim->year ? 'd/m' : 'd/m/Y') }} a {{ $fim->format('d/m/Y') }}
                        @endif
                    </span>
                    <span class="lia-reservas-estado"><span class="lia-estado {{ $reserva->estadoCor }}">{{ $reserva->estadoTexto }}</span></span>
                    <a href="{{ route('perfil.reserve', $reserva->id) }}" class="lia-ligacao">Ver detalhes<span class="lia-so-leitor"> da reserva n.º {{ $reserva->id }}</span></a>
                </li>
            @endforeach
        </ul>
    @endif
</main>
@endsection
