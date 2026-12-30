{{-- Botões das fotografias. Usa: @include('layouts.slides-botoes', ['total' => 4]) --}}
<div class="lia-slides-botoes" role="group" aria-label="Fotografias">
    @for ($i = 0; $i < $total; $i++)
        <button type="button" class="lia-slides-ir" aria-label="Fotografia {{ $i + 1 }} de {{ $total }}" aria-pressed="{{ $i === 0 ? 'true' : 'false' }}"><span></span></button>
    @endfor
    <button type="button" class="lia-slides-pausa" aria-label="Parar as fotografias">
        <svg class="pausa" width="14" height="14" viewBox="0 0 14 14" fill="currentColor" aria-hidden="true"><path d="M3 2h3v10H3zM8 2h3v10H8z"/></svg>
        <svg class="toca" width="14" height="14" viewBox="0 0 14 14" fill="currentColor" aria-hidden="true"><path d="M3 1.5l9 5.5-9 5.5z"/></svg>
    </button>
</div>
