@extends('index')

@section('title', $kit->name . ' · LIA Reservas')

@section('pagina')
<main id="conteudo" class="lia-largura">
    <nav class="lia-caminho" aria-label="Caminho">
        <a href="{{ url('/') }}">Início</a><span aria-hidden="true">/</span>
        <a href="{{ route('user.kits.index') }}">Kits</a><span aria-hidden="true">/</span>
        <span aria-current="page">{{ $kit->name }}</span>
    </nav>
    <div class="lia-detalhe">
        <div class="lia-detalhe-dados">
            @include('user.partials.catalog-image', ['image' => $kit->image, 'alt' => $kit->name, 'classes' => 'lia-foto-kit lia-foto-larga'])
            <section class="lia-conteudo-kit">
                <h2 class="lia-h2">O que vem neste kit</h2>
                @if ($kitUnityExemplo && $kitUnityExemplo->itemUnities->count() > 0)
                    <table>
                        <thead>
                            <tr><th scope="col">Equipamento</th><th scope="col">Modelo</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($kitUnityExemplo->itemUnities as $itemUnity)
                                <tr><th scope="row">{{ $itemUnity->item->nome }}</th><td>{{ $itemUnity->item->model ?: '—' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p>O conteúdo deste kit ainda não está registado.</p>
                @endif
            </section>
            <dl class="lia-dados">
                <div><dt>Descrição</dt><dd>{{ $kit->description ?: 'Sem descrição' }}</dd></div>
            </dl>
        </div>
        @include('user.partials.catalog-reservar', [
            'nome' => $kit->name,
            'preco' => $kit->price_day,
            'addUrl' => route('kit.add', ['id' => $kit->id]),
            'disponivel' => App\Services\PeriodoReserva::atual() ? $quantidadeDisponivel : $kitCount,
            'emCarrinho' => (int) data_get(session('reserve.kits'), $kit->id . '.quantity', 0),
            'total' => $kitCount,
        ])
    </div>
</main>
@endsection
