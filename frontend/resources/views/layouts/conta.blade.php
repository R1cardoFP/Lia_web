{{-- Entrar, criar conta e palavra-passe: fotografia de um lado, formulário do outro --}}
@extends('index')

@section('pagina')
<main id="conteudo" class="lia-conta-pagina">
    <div class="lia-conta-foto">
        <img src="{{ url('/images/lia/' . $foto) }}" alt="" style="object-position: {{ $posicao ?? '50% 50%' }}; filter: grayscale(1) brightness({{ $luz ?? 1 }})">
    </div>
    <div class="lia-conta-lado">
        <div class="lia-conta-caixa">
            <h1 class="lia-h1">{{ $titulo }}</h1>
            @yield('formulario')
        </div>
    </div>
</main>
@endsection
