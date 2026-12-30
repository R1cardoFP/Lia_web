{{-- Cartões da lista e da pesquisa (gerarHtmlParaPesquisa). Usa: itens, kit (true nos kits) --}}
@php
    $temDatas = App\Services\PeriodoReserva::atual() !== null;
    $pesquisou = trim((string) request('search')) !== '';
    $indisponiveis = request()->routeIs('*.indisponivel');
    $todos = request()->routeIs('*.all');
    $todasCategorias = request()->routeIs('user.equipamentos.*');
@endphp
@forelse ($itens as $item)
    @php
        $nome = $kit ? $item->name : $item->nome;
        $quantidade = (int) ($item->quantidade_disponivel ?? 0);
        $preco = $item->price_day ?? null;
        $endereco = url(($kit ? '/kit/' : '/item/') . $item->id);
    @endphp
    <article class="lia-cartao {{ $quantidade <= 0 ? 'is-esgotado' : '' }}">
        <a href="{{ $endereco }}" class="lia-cartao-foto" tabindex="-1" aria-hidden="true">
            @include('user.partials.catalog-image', ['image' => $item->image, 'alt' => '', 'classes' => $kit ? 'lia-foto-kit' : ''])
        </a>
        <div class="lia-cartao-nome">
            <a href="{{ $endereco }}">{{ $nome }}</a>
            <span class="lia-cartao-preco">
                @if (is_numeric($preco))
                    {{ number_format($preco, 2, ',', '.') }} €<span> /dia</span>
                @else
                    Sob consulta
                @endif
            </span>
        </div>
        <div class="lia-cartao-fim">
            {{-- Sem datas, a quantidade é o total do LIA e não a disponibilidade de um período --}}
            @if ($quantidade <= 0)
                <span class="lia-stock is-esgotado">{{ $temDatas ? 'Esgotado' : 'Sem unidades' }}</span>
            @elseif ($temDatas)
                <span class="lia-stock">{{ $quantidade }} {{ $quantidade === 1 ? 'disponível' : 'disponíveis' }}</span>
            @else
                <span class="lia-stock is-neutro">{{ $quantidade }} {{ $quantidade === 1 ? 'unidade' : 'unidades' }} no LIA</span>
            @endif
            @include('user.partials.catalog-card-actions', [
                'nome' => $nome,
                'addUrl' => route($kit ? 'kit.add' : 'item.add', ['id' => $item->id]),
                'availableQty' => $quantidade,
                'priceDay' => $preco,
            ])
        </div>
    </article>
@empty
    <div class="lia-vazio">
        @if ($pesquisou)
            <h2 class="lia-h2">Sem resultados</h2>
            <p>Não encontrámos {{ $kit ? 'nenhum kit' : 'nenhum equipamento' }} com esse nome nesta lista.</p>
        @elseif ($indisponiveis)
            <h2 class="lia-h2">Nada indisponível</h2>
            <p>{{ $kit ? 'Não há kits indisponíveis.' : ($todasCategorias ? 'Não há equipamentos indisponíveis.' : 'Não há equipamentos indisponíveis nesta categoria.') }}</p>
        @elseif ($todos)
            <h2 class="lia-h2">{{ $kit ? 'Ainda não há kits' : 'Ainda não há equipamentos' }}</h2>
            <p>{{ $kit ? 'Procura equipamentos no catálogo.' : ($todasCategorias ? 'Entretanto, vê os kits.' : 'Procura noutra categoria ou vê os kits.') }}</p>
        @else
            <h2 class="lia-h2">{{ $kit ? 'Sem kits disponíveis' : 'Sem equipamentos disponíveis' }}</h2>
            <p>{{ $temDatas ? 'Experimenta outras datas ou procura' : 'Procura' }} {{ $kit ? 'equipamentos no catálogo.' : ($todasCategorias ? 'nos kits.' : 'noutra categoria ou nos kits.') }}</p>
        @endif
        @if (!$pesquisou && !$indisponiveis)
            <a class="lia-ligacao" href="{{ $kit ? route('catalogo') : route('user.kits.disponivel') }}">{{ $kit ? 'Ver o catálogo' : 'Ver os kits' }}</a>
        @endif
    </div>
@endforelse
