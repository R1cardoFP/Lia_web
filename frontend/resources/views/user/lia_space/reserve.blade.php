@extends('index')

@php($titulo = $space ? 'Reservar posto ' . $space->space_code : 'Reservar posto')
@section('title', $titulo . ' · LIA Reservas')

@section('pagina')
<section class="lia-faixa">
    <div class="lia-faixa-lista">
        <div class="lia-faixa-titulo">
            <nav class="lia-caminho" aria-label="Caminho">
                <a href="{{ url('/lia-space') }}">Espaço LIA</a><span aria-hidden="true">/</span>
                <span aria-current="page">{{ $titulo }}</span>
            </nav>
            <h1 class="lia-h1">{{ $titulo }}</h1>
        </div>
    </div>
</section>

@if (! $space)
<main id="conteudo" class="lia-largura">
    <div class="lia-vazio">
        @if ($falhou)
            <h2 class="lia-h2">Não foi possível abrir este posto</h2>
            <p>Tenta outra vez daqui a pouco.</p>
        @else
            <h2 class="lia-h2">Este posto não está disponível</h2>
            <p>O posto não existe ou não está em utilização. Escolhe outro na sala.</p>
        @endif
        <a href="{{ url('/lia-space') }}" class="lia-botao">Voltar ao Espaço LIA</a>
    </div>
</main>
@else
<main id="conteudo" class="lia-largura lia-perfil">
    <form id="confirmForm" action="{{ route('space.reserve', $space->id) }}" method="post" class="lia-perfil-form"
          data-lia-posto="{{ $space->space_code }}" data-disponibilidade="{{ url('/lia-space/availability') }}"
          data-lia-confirma="Queres mesmo reservar este posto?" data-titulo="Concluir reserva" data-sim="Sim, reservar" data-cor="#111111">
        @csrf
        @error('reserva')
            <div class="lia-aviso lia-aviso-erro" role="alert">{{ $message }}</div>
        @enderror
        <div class="lia-perfil-campos">
            @include('layouts.campo', ['nome' => 'start_date', 'etiqueta' => 'Data de início', 'tipo' => 'date', 'valor' => old('start_date', $start_date), 'mais' => 'required min="' . $hoje . '"'])
            @include('layouts.campo', ['nome' => 'end_date', 'etiqueta' => 'Data de fim', 'tipo' => 'date', 'valor' => old('end_date', $end_date), 'mais' => 'required min="' . $hoje . '"'])
        </div>
        <div class="lia-aviso lia-aviso-erro" id="lia-posto-aviso" role="alert" hidden></div>
        @include('layouts.campo', ['nome' => 'description', 'etiqueta' => 'Motivo da reserva', 'mais' => 'required maxlength="191"'])
        <div class="lia-campo">
            <label for="cost_center_id">Centro de custos</label>
            <select name="cost_center_id" id="cost_center_id" required @error('cost_center_id') aria-invalid="true" aria-describedby="cost_center_id-nota" @enderror>
                @foreach ($costCenters as $costCenter)
                    <option value="{{ $costCenter->id }}" {{ (string) old('cost_center_id') === (string) $costCenter->id ? 'selected' : '' }}>{{ $costCenter->name }}</option>
                @endforeach
            </select>
            @error('cost_center_id')
                <span class="lia-campo-erro" id="cost_center_id-nota" role="alert">{{ $message }}</span>
            @enderror
        </div>
        @if ($users->isNotEmpty())
            <div class="lia-campo">
                <label for="occupant_id">Utilizador do posto</label>
                <select name="occupant_id" id="occupant_id" @error('occupant_id') aria-invalid="true" aria-describedby="occupant_id-nota" @enderror>
                    <option value="">Escolher utilizador</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" {{ (string) old('occupant_id') === (string) $user->id ? 'selected' : '' }}>{{ $user->name }} ({{ $user->email }})</option>
                    @endforeach
                </select>
                @error('occupant_id')
                    <span class="lia-campo-erro" id="occupant_id-nota" role="alert">{{ $message }}</span>
                @enderror
            </div>
        @endif
        @php($erroEmail = $errors->first('occupant_email') ?: ($users->isEmpty() ? $errors->first('occupant_id') : ''))
        <div class="lia-campo">
            <label for="occupant_email">{{ $users->isEmpty() ? 'Email do utilizador do posto' : 'Ou email de um novo utilizador' }}</label>
            <input type="email" name="occupant_email" id="occupant_email" value="{{ old('occupant_email') }}" maxlength="191" autocomplete="off"
                aria-describedby="occupant_email-ajuda occupant_email-nota" {{ $erroEmail ? 'aria-invalid=true' : '' }}>
            <span class="lia-campo-erro" id="occupant_email-nota" role="alert">{{ $erroEmail }}</span>
            <span class="lia-campo-ajuda" id="occupant_email-ajuda">Se o email já tiver conta, a reserva fica nessa conta e não é enviado convite. Se ainda não tiver, é criada uma conta de bolseiro e enviado um convite para definir a palavra-passe. A pessoa encontra o posto em O meu perfil → O meu posto no LIA.{{ $users->isEmpty() ? '' : ' Se preencheres os dois campos, conta o email.' }}</span>
        </div>
        <div class="lia-botoes">
            <button type="submit" class="lia-botao lia-botao-pequeno" data-lia-a-enviar="A enviar…">Concluir reserva</button>
            <a href="{{ url('/lia-space') }}" class="lia-botao lia-botao-branco">Cancelar</a>
        </div>
    </form>

    <aside class="lia-ficha lia-posto-lado">
        <h2 class="lia-h2">Posto {{ $space->space_code }}</h2>
        <span class="lia-estado" id="lia-posto-estado" role="status">A verificar…</span>
        <dl class="lia-dados">
            @if (! empty($space->description))
                <div><dt>Descrição</dt><dd>{{ $space->description }}</dd></div>
            @endif
            <div><dt>Custo</dt><dd>{{ number_format((float) $space->cost, 2, ',', '.') }} € por dia</dd></div>
            <div><dt>Dias</dt><dd id="lia-posto-dias">—</dd></div>
        </dl>
        @include('user.lia_space.equipamento', ['posto' => $space])
    </aside>
</main>
@endif
@endsection
