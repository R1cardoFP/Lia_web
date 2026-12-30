@extends('layouts.conta', ['titulo' => 'Recuperar palavra‑passe', 'foto' => 'projetor.jpg', 'posicao' => '62% 50%', 'luz' => 0.55])

@section('title', 'Recuperar palavra-passe · LIA Reservas')

@section('formulario')
    @if (session('status'))
        <div class="lia-aviso" role="status">{{ session('status') }}</div>
    @endif
    <p>Indica o email da tua conta. Enviamos uma ligação para definires uma nova palavra-passe.</p>
    <form action="{{ route('password.email') }}" method="POST">
        @csrf
        @include('layouts.campo', ['nome' => 'email', 'etiqueta' => 'Email', 'tipo' => 'email', 'mais' => 'autocomplete="email" required autofocus'])
        <button type="submit" class="lia-botao lia-botao-cheio">Enviar ligação</button>
    </form>
    <div class="lia-conta-fim"><a href="{{ route('login') }}" class="lia-ligacao">Voltar a entrar</a></div>
@endsection
