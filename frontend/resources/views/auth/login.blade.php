@extends('layouts.conta', ['titulo' => 'Entrar', 'foto' => 'microfone.jpg', 'posicao' => '25% 50%'])

@section('title', 'Entrar · LIA Reservas')

@section('formulario')
    @if (session('status'))
        <div class="lia-aviso" role="status">{{ session('status') }}</div>
    @endif
    <form action="{{ route('login') }}" method="POST">
        @csrf
        @include('layouts.campo', ['nome' => 'email', 'etiqueta' => 'Email', 'tipo' => 'email', 'mais' => 'autocomplete="email" required autofocus'])
        @include('layouts.campo', ['nome' => 'password', 'etiqueta' => 'Palavra-passe', 'tipo' => 'password', 'mais' => 'autocomplete="current-password" required'])
        <div class="lia-linha">
            <label class="lia-visto"><input type="checkbox" name="remember" {{ old('remember') ? 'checked' : '' }}> Manter sessão iniciada</label>
            <a href="{{ route('password.request') }}" class="lia-ligacao lia-ligacao-leve">Esqueci-me da palavra-passe</a>
        </div>
        <button type="submit" class="lia-botao lia-botao-cheio">Entrar</button>
    </form>
    <div class="lia-conta-fim">Ainda não tens conta? <a href="{{ route('register') }}" class="lia-ligacao">Criar conta</a></div>
@endsection
