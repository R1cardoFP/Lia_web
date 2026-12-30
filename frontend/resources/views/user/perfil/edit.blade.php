@extends('index')

@section('title', 'Editar perfil · LIA Reservas')

@section('pagina')
@php
    $user = Auth::user();
    // Depois de um erro valem os dados escritos, mesmo os que ficaram vazios
    // ("$tipo" não pode ser usado aqui: o partial campo lê-o como o tipo do input)
    $tipoUser = old('tipo_user', $user->tipo_user);
    $curso = old('curso', $user->curso);
    $numero = old('n_aluno', $user->n_aluno);
    $telemovel = old('phone', $user->phone);

    $temTipo = \App\Services\PerfilReserva::tipoValido($tipoUser);
    $aluno = \App\Services\PerfilReserva::aluno($tipoUser);
    $feitos = \App\Services\PerfilReserva::passos($tipoUser, $curso, $numero, $telemovel);

    // [nome, está feito, texto]. O lia.js muda isto enquanto se escreve
    $passos = [
        'tipo' => ['Tipo de utilizador', $feitos['tipo'], $feitos['tipo'] ? 'Feito' : 'Falta'],
        'curso' => ['Curso e número', $temTipo && $feitos['curso'], ! $temTipo ? 'Depende do tipo' : (! $aluno ? 'Opcional' : ($feitos['curso'] ? 'Feito' : 'Falta'))],
        'telemovel' => ['Telemóvel', $feitos['telemovel'], $feitos['telemovel'] ? 'Feito' : 'Falta'],
    ];
@endphp
<section class="lia-faixa">
    <div class="lia-faixa-lista">
        <div class="lia-faixa-titulo">
            <nav class="lia-caminho" aria-label="Caminho">
                <a href="{{ route('perfil.index') }}">O meu perfil</a><span aria-hidden="true">/</span>
                <span aria-current="page">Editar perfil</span>
            </nav>
            <h1 class="lia-h1">Editar perfil</h1>
        </div>
    </div>
</section>

<main id="conteudo" class="lia-largura lia-perfil">
    <form action="{{ route('perfil.update') }}" method="POST" enctype="multipart/form-data" class="lia-perfil-form"
          data-lia-perfil="{{ json_encode(\App\Services\PerfilReserva::regras()) }}">
        @csrf
        @method('PUT')
        <div class="lia-perfil-campos">
            @include('layouts.campo', ['nome' => 'name', 'etiqueta' => 'Nome', 'valor' => old('name', $user->name), 'mais' => 'autocomplete="name"'])
            @include('layouts.campo', ['nome' => 'phone', 'etiqueta' => 'Telemóvel', 'valor' => $telemovel, 'mais' => 'inputmode="numeric" maxlength="9" placeholder="9 dígitos" autocomplete="tel-national"'])
            <div class="lia-campo">
                <label for="tipo_user">Tipo de utilizador</label>
                <select name="tipo_user" id="tipo_user" required @error('tipo_user') aria-invalid="true" aria-describedby="tipo_user-nota" @enderror>
                    @unless (\App\Services\PerfilReserva::tipoValido($user->tipo_user) && $temTipo)
                        <option value="">Escolhe o tipo</option>
                    @endunless
                    @foreach (\App\Services\PerfilReserva::TIPOS as $id => $nome)
                        <option value="{{ $id }}" {{ $temTipo && (int) $tipoUser === $id ? 'selected' : '' }}>{{ $nome }}</option>
                    @endforeach
                </select>
                @error('tipo_user')
                    <span class="lia-campo-erro" id="tipo_user-nota" role="alert">{{ $message }}</span>
                @enderror
            </div>
            @include('layouts.campo', ['nome' => 'curso', 'etiqueta' => 'Curso', 'valor' => $curso])
            @include('layouts.campo', ['nome' => 'n_aluno', 'etiqueta' => 'Número', 'valor' => $numero])
        </div>
        <p class="lia-perfil-nota" data-lia-nota="aluno" {{ $aluno ? '' : 'hidden' }}>O curso e o número são obrigatórios para alunos fazerem reservas.</p>
        <p class="lia-perfil-nota" data-lia-nota="outro" {{ $temTipo && ! $aluno ? '' : 'hidden' }}>O curso e o número são opcionais para o teu tipo de utilizador.</p>

        {{-- Tamanho e formatos aceites pela API: api/src/middleware/profile-image.middleware.js --}}
        <div class="lia-campo" data-lia-fotografia data-max="{{ 5 * 1024 * 1024 }}">
            <label for="image">Fotografia de perfil</label>
            <div class="lia-fotografia">
                <input type="file" name="image" id="image" accept="image/jpeg,image/png,image/webp" aria-describedby="image-ajuda image-nota"
                    @error('image') aria-invalid="true" @enderror>
                <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M4 16v3.5h16V16M12 15V4.5M7.5 9L12 4.5 16.5 9"/></svg>
                <img alt="" hidden>
                <span class="lia-fotografia-texto">
                    <b>Escolher imagem</b>
                    <span id="image-ajuda" aria-live="polite">JPEG, PNG ou WebP, até 5 MB</span>
                </span>
            </div>
            <span class="lia-campo-erro" id="image-nota" role="alert">{{ $errors->first('image') }}</span>
            @if ($errors->any())
                <span class="lia-campo-ajuda">Se tinhas escolhido uma fotografia, escolhe-a outra vez.</span>
            @endif
        </div>
        <div class="lia-botoes">
            <button type="submit" class="lia-botao lia-botao-pequeno">Guardar</button>
            <a href="{{ route('perfil.index') }}" class="lia-botao lia-botao-branco lia-botao-pequeno">Cancelar</a>
        </div>
    </form>

    <aside class="lia-ficha lia-perfil-falta">
        <h2 class="lia-h2">Para poderes reservar</h2>
        <ul id="lia-perfil-passos">
            @foreach ($passos as $id => [$nome, $feito, $texto])
                <li data-passo="{{ $id }}" class="{{ $feito ? 'is-feito' : '' }}">
                    <span class="lia-perfil-bola" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 14 14"><path d="M2 7.5l3.2 3.2L12 3.8" fill="none" stroke="#fff" stroke-width="2.4"/></svg></span>
                    <span>{{ $nome }}</span>
                    <span class="lia-perfil-estado">{{ $texto }}</span>
                </li>
            @endforeach
        </ul>
        @if (\App\Services\PerfilReserva::visitante($user))
            <p>A tua conta ainda é de visitante. Só podes reservar depois de guardares o perfil.</p>
        @endif
    </aside>
</main>
@endsection
