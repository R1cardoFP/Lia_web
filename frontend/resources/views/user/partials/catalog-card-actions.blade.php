<div class="d-flex justify-content-center align-items-center flex-wrap" style="gap: 8px;">
    <a class="btn btn-outline-dark btn-sm" href="{{ $detailUrl }}">Ver Detalhes</a>
    @auth
        @if ((int) $availableQty > 0 && is_numeric($priceDay ?? null))
            <form action="{{ $addUrl }}" method="post" class="m-0 d-inline js-cart-form" data-card-quick="1">
                @csrf
                <input type="hidden" name="quantity" value="1">
                <button type="submit" class="btn btn-dark btn-sm">
                    <i class="bi bi-cart-plus mr-1"></i> Adicionar
                </button>
            </form>
        @else
            <button type="button" class="btn btn-secondary btn-sm" disabled>Indisponível</button>
        @endif
    @else
        <a class="btn btn-dark btn-sm" href="{{ route('login') }}">
            <i class="bi bi-cart-plus mr-1"></i> Reservar
        </a>
    @endauth
</div>
