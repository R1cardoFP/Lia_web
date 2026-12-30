@extends('layouts.conta', ['titulo' => 'Verificar email', 'foto' => 'mala-video.jpg', 'posicao' => '60% 50%', 'luz' => 0.5])

@section('title', 'Verificar email · LIA Reservas')

@section('formulario')
    @if (session('resent'))
        <div class="lia-aviso" role="status">Enviámos uma nova ligação para o teu email.</div>
    @endif
    <p>Enviámos uma ligação de confirmação para o teu email. Abre-a para confirmares a conta.</p>
    <form action="{{ route('verification.resend') }}" method="POST">
        @csrf
        <button type="submit" class="lia-botao lia-botao-cheio">Enviar novamente</button>
    </form>
    <div class="lia-conta-fim"><a href="{{ url('/') }}" class="lia-ligacao">Voltar ao início</a></div>
@endsection
