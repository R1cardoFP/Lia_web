@extends('layouts.conta', ['titulo' => 'Criar conta', 'foto' => 'tripe.jpg', 'posicao' => '50% 40%'])

@section('title', 'Criar conta · LIA Reservas')

@section('formulario')
    <form action="{{ route('register') }}" method="POST">
        @csrf
        @include('layouts.campo', ['nome' => 'name', 'etiqueta' => 'Nome completo', 'mais' => 'autocomplete="name" maxlength="255" required autofocus'])
        @include('layouts.campo', ['nome' => 'email', 'etiqueta' => 'Email', 'tipo' => 'email', 'mais' => 'autocomplete="email" maxlength="255" required'])
        @include('layouts.campo', ['nome' => 'phone', 'etiqueta' => 'Telemóvel', 'tipo' => 'tel', 'ajuda' => '9 dígitos', 'mais' => 'autocomplete="tel-national" inputmode="numeric" pattern="[0-9]{9}" minlength="9" maxlength="9" required'])
        @include('layouts.campo', ['nome' => 'password', 'etiqueta' => 'Palavra-passe', 'tipo' => 'password', 'ajuda' => 'Pelo menos 8 caracteres', 'mais' => 'autocomplete="new-password" minlength="8" required'])
        @include('layouts.campo', ['nome' => 'password_confirmation', 'etiqueta' => 'Confirmar palavra-passe', 'tipo' => 'password', 'mais' => 'autocomplete="new-password" minlength="8" required'])
        <button type="submit" class="lia-botao lia-botao-cheio">Criar conta</button>
    </form>
    <div class="lia-conta-fim">Já tens conta? <a href="{{ route('login') }}" class="lia-ligacao">Entrar</a></div>
@endsection
