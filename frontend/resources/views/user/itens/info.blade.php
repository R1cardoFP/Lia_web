@extends('index')

@section('title', $item->nome . ' · LIA Reservas')

@section('pagina')
<main id="conteudo" class="lia-largura">
    <nav class="lia-caminho" aria-label="Caminho">
        <a href="{{ url('/') }}">Início</a><span aria-hidden="true">/</span>
        <a href="{{ route('catalogo') }}">Catálogo</a><span aria-hidden="true">/</span>
        @if ($item->categoria_id)
            <a href="{{ route('user.categoria.index', $item->categoria_id) }}">{{ $item->itemCategorie->description }}</a><span aria-hidden="true">/</span>
        @endif
        <span aria-current="page">{{ $item->nome }}</span>
    </nav>
    <div class="lia-detalhe">
        <div class="lia-detalhe-dados">
            @include('user.partials.catalog-image', ['image' => $item->image, 'alt' => $item->nome])
            <dl class="lia-dados">
                <div><dt>Modelo</dt><dd>{{ $item->model ?: 'Sem modelo registado' }}</dd></div>
                <div><dt>Categoria</dt><dd>{{ $item->itemCategorie->description }}</dd></div>
                <div><dt>Acessórios</dt><dd>{{ $item->acessorio ?: 'Nenhum acessório registado' }}</dd></div>
                <div><dt>Observação</dt><dd>{{ $item->observation ?: 'Nenhuma observação' }}</dd></div>
            </dl>
        </div>
        @include('user.partials.catalog-reservar', [
            'nome' => $item->nome,
            'preco' => $item->price_day,
            'addUrl' => route('item.add', ['id' => $item->id]),
            'disponivel' => $quantidadeDisponivel,
            'emCarrinho' => (int) data_get(session('reserve.items'), $item->id . '.quantity', 0),
            'total' => $itemCount,
        ])
    </div>
</main>
@endsection
