{{-- Um campo com etiqueta, ajuda e erro.
     Usa: @include('layouts.campo', ['nome' => 'email', 'etiqueta' => 'Email', 'tipo' => 'email', 'mais' => 'required']) --}}
<div class="lia-campo">
    <label for="{{ $nome }}">{{ $etiqueta }}</label>
    <input id="{{ $nome }}" name="{{ $nome }}" type="{{ $tipo ?? 'text' }}"
        @if (($tipo ?? 'text') !== 'password') value="{{ $valor ?? old($nome) }}" @endif
        @error($nome) aria-invalid="true" @enderror
        @if ($errors->has($nome) || ! empty($ajuda)) aria-describedby="{{ $nome }}-nota" @endif
        {!! $mais ?? '' !!}>
    @error($nome)
        <span class="lia-campo-erro" id="{{ $nome }}-nota" role="alert">{{ $message }}</span>
    @else
        @if (! empty($ajuda))
            <span class="lia-campo-ajuda" id="{{ $nome }}-nota">{{ $ajuda }}</span>
        @endif
    @enderror
</div>
