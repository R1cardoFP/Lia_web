{{-- Datas e repetição da reserva, no carrinho com e sem equipamento. Usa: selectedStart, selectedEnd, ciclicas --}}
<div class="lia-campos-datas" id="reservation-period">
    @include('layouts.campo', ['nome' => 'start_date', 'etiqueta' => 'Data de início', 'tipo' => 'date', 'valor' => $selectedStart, 'mais' => 'required'])
    @include('layouts.campo', ['nome' => 'end_date', 'etiqueta' => 'Data de fim', 'tipo' => 'date', 'valor' => $selectedEnd, 'mais' => 'required'])
</div>
<div class="lia-campo">
    <label for="ciclica">Repetir num dia da semana</label>
    <select name="ciclica_id" id="ciclica">
        @foreach ($ciclicas as $c)
            <option value="{{ $c->id }}" {{ (int) $c->id === (int) old('ciclica_id', session('reserve.ciclica_id', 1)) ? 'selected' : '' }}>{{ $c->dia_semana }}</option>
        @endforeach
    </select>
</div>
