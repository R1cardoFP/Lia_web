{{-- Botão do cartão. O carrinho depende de js-cart-form e de data-card-quick --}}
@if ((int) $availableQty <= 0 || !is_numeric($priceDay ?? null))
    <button type="button" class="lia-botao lia-botao-cartao" disabled>Indisponível</button>
@else
    @auth
        <form action="{{ $addUrl }}" method="post" class="js-cart-form" data-card-quick="1">
            @csrf
            <input type="hidden" name="quantity" value="1">
            <button type="submit" class="lia-botao lia-botao-cartao">Adicionar<span class="lia-so-leitor"> {{ $nome }}</span></button>
        </form>
    @else
        <a class="lia-botao lia-botao-cartao" href="{{ route('login') }}">Reservar<span class="lia-so-leitor"> {{ $nome }}</span></a>
    @endauth
@endif
