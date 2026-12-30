@extends('layouts.conta', ['titulo' => 'Nova palavra‑passe', 'foto' => 'projetor.jpg', 'posicao' => '62% 50%', 'luz' => 0.55])

@section('title', 'Nova palavra-passe · LIA Reservas')

@section('formulario')
    <form action="{{ route('password.update') }}" method="POST">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        @include('layouts.campo', ['nome' => 'email', 'etiqueta' => 'Email', 'tipo' => 'email', 'valor' => old('email', $email ?? ''), 'mais' => 'autocomplete="email" required'])
        @include('layouts.campo', ['nome' => 'password', 'etiqueta' => 'Nova palavra-passe', 'tipo' => 'password', 'ajuda' => 'Pelo menos 8 caracteres', 'mais' => 'autocomplete="new-password" minlength="8" required autofocus'])
        @include('layouts.campo', ['nome' => 'password_confirmation', 'etiqueta' => 'Confirmar palavra-passe', 'tipo' => 'password', 'mais' => 'autocomplete="new-password" minlength="8" required'])
        <button type="submit" class="lia-botao lia-botao-cheio">Guardar palavra-passe</button>
    </form>
    <div class="lia-conta-fim"><a href="{{ route('login') }}" class="lia-ligacao">Voltar a entrar</a></div>
@endsection
