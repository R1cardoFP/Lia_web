@extends('index')

@section('title', 'Reserva n.º ' . $reserva->id . ' · LIA Reservas')

@section('pagina')
@php
    $repeticao = $reserva->periodo->repeticao;
@endphp
<section class="lia-faixa">
    <div class="lia-faixa-lista">
        <div class="lia-faixa-titulo">
            <nav class="lia-caminho" aria-label="Caminho">
                <a href="{{ route('perfil.reserves') }}">As minhas reservas</a><span aria-hidden="true">/</span>
                <span aria-current="page">Reserva n.º {{ $reserva->id }}</span>
            </nav>
            <div class="lia-reserva-titulo">
                <h1 class="lia-h1">Reserva n.º {{ $reserva->id }}</h1>
                <span class="lia-estado {{ $reserva->estadoCor }}">{{ $reserva->estadoTexto }}</span>
            </div>
        </div>
        @if ($reserva->pendente)
            <form action="{{ route('reserve.usercancel', $reserva->id) }}" method="post" class="lia-faixa-lado"
                  data-lia-confirma="Queres mesmo cancelar esta reserva? Não dá para voltar atrás."
                  data-titulo="Cancelar pedido" data-sim="Sim, cancelar">
                @csrf
                <button type="submit" class="lia-botao lia-botao-perigo lia-botao-pequeno">Cancelar pedido</button>
            </form>
        @endif
    </div>
</section>
<main id="conteudo" class="lia-largura">
    @include('user.partials.reserva-passos')
    <div class="lia-reserva lia-reserva-detalhe">
        <section class="lia-reserva-centro">
            <h2 class="lia-h2">Equipamento pedido</h2>
            <ul class="lia-linhas lia-linhas-grandes">
                @forelse ($reserva->linhas as $linha)
                    <li>
                        @include('user.partials.catalog-image', ['image' => $linha->imagem, 'alt' => '', 'classes' => 'lia-foto-pedido' . (count($reserva->linhas) > 1 ? ' is-varias' : '')])
                        <span class="lia-linha-nome">
                            <b>{{ $linha->nome }}</b>
                            <span>{{ $linha->kit ? 'Kit · ' : '' }}{{ $linha->quantidade }} {{ $linha->quantidade === 1 ? 'unidade' : 'unidades' }} · {{ number_format($linha->preco, 2, ',', '.') }} € por dia</span>
                        </span>
                        <b>{{ number_format($linha->total, 2, ',', '.') }} €</b>
                    </li>
                @empty
                    <li>O equipamento desta reserva já não existe no catálogo.</li>
                @endforelse
            </ul>
            <div class="lia-linhas-total"><span>Total estimado ({{ $reserva->periodo->texto }})</span><span>{{ number_format($reserva->total, 2, ',', '.') }} €</span></div>
            @if ($reserva->pendente)
                <p>Só é possível cancelar enquanto o pedido estiver pendente.</p>
            @endif
        </section>
        <section class="lia-ficha">
            <h2 class="lia-h2">Dados</h2>
            <dl class="lia-dados">
                <div><dt>Motivo</dt><dd>{{ $reserva->descricao }}</dd></div>
                <div><dt>Início</dt><dd>{{ $reserva->periodo->inicio->format('d/m/Y') }}</dd></div>
                <div><dt>Fim</dt><dd>{{ $reserva->periodo->fim->format('d/m/Y') }}</dd></div>
                <div><dt>Repetição</dt><dd>{{ mb_strtoupper(mb_substr($repeticao, 0, 1)) . mb_substr($repeticao, 1) }}</dd></div>
                @if ($reserva->centro)
                    <div><dt>Centro de custos</dt><dd>{{ $reserva->centro }}</dd></div>
                @endif
            </dl>
        </section>
    </div>
</main>
@endsection
