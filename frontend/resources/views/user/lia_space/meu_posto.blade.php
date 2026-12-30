@extends('index')

@section('title', 'O meu posto · LIA Reservas')

@section('pagina')
@php($cores = ['Ativo' => 'is-concluida', 'Por começar' => 'is-curso', 'Terminado' => ''])
<section class="lia-faixa">
    <div class="lia-faixa-lista">
        <div class="lia-faixa-titulo">
            <h1 class="lia-h1">O meu posto</h1>
            <p>O posto que tens atribuído no Espaço LIA e os que já tiveste.</p>
        </div>
    </div>
</section>

<main id="conteudo" class="lia-largura lia-posto">
    @if ($falhou)
        <div class="lia-vazio" role="alert">
            <h2 class="lia-h2">Não foi possível carregar o teu posto</h2>
            <p>Tenta outra vez daqui a pouco. Se continuar, fala com o LIA.</p>
            <a href="{{ route('space.meu-posto') }}" class="lia-botao">Tentar outra vez</a>
        </div>
    @else
        @if ($postoAtual)
            <div class="lia-posto-atual">
                <section class="lia-ficha">
                    <div class="lia-ficha-titulo">
                        <h2 class="lia-h2">Posto {{ $postoAtual->space_code ?? 'sem número' }}</h2>
                        <span class="lia-estado {{ $cores[$postoAtual->estado] }}">{{ $postoAtual->estado }}</span>
                    </div>
                    <dl class="lia-pares">
                        <div><dt>Início</dt><dd>{{ $postoAtual->inicio }}</dd></div>
                        <div><dt>Fim</dt><dd>{{ $postoAtual->fim }}</dd></div>
                        <div><dt>Motivo</dt><dd>{{ $postoAtual->description ?? '—' }}</dd></div>
                        @if (! empty($postoAtual->cost_center_name))
                            <div><dt>Centro de custos</dt><dd>{{ $postoAtual->cost_center_name }}</dd></div>
                        @endif
                    </dl>
                </section>
                <section class="lia-ficha lia-posto-equipamento">
                    @include('user.lia_space.equipamento', ['posto' => $postoAtual])
                </section>
            </div>
        @else
            <div class="lia-ficha">
                <h2 class="lia-h2">Não tens nenhum posto atribuído</h2>
                <p>Quando te atribuírem um posto, aparece aqui.</p>
            </div>
        @endif

        <section class="lia-conteudo-kit lia-posto-historico">
            {{-- A API também devolve postos que ainda não começaram --}}
            <h2 class="lia-h2">{{ $historico->contains('estado', 'Por começar') ? 'Outros postos' : 'Postos anteriores' }}</h2>
            @if ($historico->isEmpty())
                <p>Ainda não tiveste outros postos.</p>
            @else
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Posto</th><th scope="col">Motivo</th><th scope="col">Início</th>
                            <th scope="col">Fim</th><th scope="col">Centro de custos</th><th scope="col">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($historico as $linha)
                            <tr>
                                <th scope="row">Posto {{ $linha->space_code ?? 'sem número' }}</th>
                                <td data-nome="Motivo">{{ $linha->description ?? '—' }}</td>
                                <td data-nome="Início">{{ $linha->inicio }}</td>
                                <td data-nome="Fim">{{ $linha->fim }}</td>
                                <td data-nome="Centro de custos">{{ $linha->cost_center_name ?? '—' }}</td>
                                <td data-nome="Estado"><span class="lia-estado {{ $cores[$linha->estado] }}">{{ $linha->estado }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @endif
</main>
@endsection
