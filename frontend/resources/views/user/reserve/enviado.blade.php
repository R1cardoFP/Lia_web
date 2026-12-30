@extends('index')

@section('title', 'Pedido enviado · LIA Reservas')

@section('pagina')
<section class="lia-faixa">
    <div class="lia-slides">
        <img src="{{ url('/images/lia/equipamento.jpg') }}" alt="" class="is-on">
    </div>
    <div class="lia-faixa-sombra"></div>
    <div class="lia-faixa-dentro">
        <h1 class="lia-h1 lia-enviado">
            Pedido enviado
            <svg width="48" height="48" viewBox="0 0 48 48" aria-hidden="true"><circle cx="24" cy="24" r="24" fill="#1b6b38"/><path d="M15 25l6 6 12-13" fill="none" stroke="#fff" stroke-width="4"/></svg>
        </h1>
        <p>O LIA vai analisar o teu pedido e responde por email. Só podes levantar o material depois de ser autorizado.</p>
    </div>
</section>
<main id="conteudo" class="lia-largura">
    <div class="lia-pedido">
        @if ($aviso)
            <div class="lia-aviso lia-aviso-atencao" role="status">{{ $aviso }}</div>
        @endif
        @include('user.partials.reserva-passos')
        <section class="lia-ficha">
            <div class="lia-ficha-titulo">
                <h2 class="lia-h2">{{ $numero ? 'Reserva n.º ' . $numero : 'A tua reserva' }}</h2>
                <span class="lia-estado {{ $reserva->estadoCor }}">{{ $reserva->estadoTexto }}</span>
            </div>
            <div class="lia-ficha-material">
                <span class="lia-minis">
                    @foreach ($reserva->linhas as $linha)
                        @include('user.partials.catalog-image', ['image' => $linha->imagem, 'alt' => '', 'classes' => 'lia-foto-mini'])
                    @endforeach
                </span>
                <b>{{ $reserva->nomes }}</b>
            </div>
            <dl class="lia-dados">
                <div><dt>Período</dt><dd>{{ $reserva->periodo->inicio->format('d/m/Y') }} a {{ $reserva->periodo->fim->format('d/m/Y') }}</dd></div>
                @if ($reserva->centro)
                    <div><dt>Centro de custos</dt><dd>{{ $reserva->centro }}</dd></div>
                @endif
                <div><dt>Total estimado ({{ $reserva->periodo->texto }})</dt><dd>{{ number_format($reserva->total, 2, ',', '.') }} €</dd></div>
            </dl>
        </section>
        <div class="lia-botoes">
            <a href="{{ route('perfil.reserves') }}" class="lia-botao">Ver as minhas reservas</a>
            <a href="{{ route('catalogo') }}" class="lia-botao lia-botao-branco">Voltar ao catálogo</a>
        </div>
    </div>
</main>
@endsection
