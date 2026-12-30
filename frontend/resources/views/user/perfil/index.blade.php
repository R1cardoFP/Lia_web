@extends('index')

@section('title', 'O meu perfil · LIA Reservas')

@section('pagina')
@php
    $user = Auth::user();
    $acesso = (int) $user->user_type_id;
    $tipo = \App\Services\PerfilReserva::TIPOS[(int) $user->tipo_user] ?? null;
    $curso = trim((string) $user->curso);
    $numero = trim((string) $user->n_aluno);

    // "Aluno de ECGM · n.º 29734"
    $resumo = $tipo === 'Aluno' && $curso !== '' ? ['Aluno de ' . $curso] : array_filter([$tipo, $curso], 'strlen');
    if ($numero !== '') {
        $resumo[] = 'n.º ' . $numero;
    }

    // As contas novas ficam com images/empty.png, que não é uma fotografia
    $foto = ltrim((string) $user->image, '/');
    $temFoto = $foto !== '' && $foto !== 'images/empty.png' && is_file(public_path($foto));

    // "Ana Maria Silva" dá AS e "RicardoTeste" dá RT
    $partes = preg_split('/\s+|(?<=\p{Ll})(?=\p{Lu})/u', trim($user->name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
    $iniciais = mb_strtoupper(mb_substr($partes[0], 0, 1) . (count($partes) > 1 ? mb_substr(end($partes), 0, 1) : ''));

    $ligacoes = [
        ['As minhas reservas', route('perfil.reserves')],
        ['Carrinho de reserva', route('reserve.index')],
        // Para todos: um posto pode ser reservado para quem não é bolseiro. No menu só aparece aos bolseiros
        ['O meu posto no LIA', route('space.meu-posto')],
    ];
    // O mesmo acesso do menu (layouts/navbar)
    if (in_array($acesso, [1, 2], true)) {
        $ligacoes[] = ['Administração', route('admin.home')];
    }
@endphp
<section class="lia-faixa">
    <div class="lia-faixa-lista lia-perfil-topo">
        @if ($temFoto)
            <img class="lia-perfil-foto" src="{{ asset($foto) }}" alt="A tua fotografia de perfil">
        @else
            <span class="lia-perfil-foto" aria-hidden="true">{{ $iniciais }}</span>
        @endif
        <div class="lia-perfil-nome">
            <h1 class="lia-h1">{{ $user->name }}</h1>
            @if ($resumo)
                <p>{{ implode(' · ', $resumo) }}</p>
            @endif
        </div>
        <a href="{{ route('perfil.edit') }}" class="lia-botao lia-botao-claro lia-botao-pequeno">Editar perfil</a>
    </div>
</section>

<main id="conteudo" class="lia-largura lia-perfil">
    <div class="lia-perfil-centro">
        @if ($contagens)
            <ul class="lia-numeros" aria-label="As minhas reservas">
                @foreach (['pendentes' => 'Pendentes', 'curso' => 'Em curso', 'concluidas' => 'Concluídas', 'canceladas' => 'Canceladas'] as $grupo => $nome)
                    <li>
                        <a href="{{ route('perfil.reserves') }}">
                            <span class="lia-titulo">{{ $contagens[$grupo] }}</span>
                            <span class="lia-numeros-nome is-{{ $grupo }}">{{ $nome }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
        <section class="lia-perfil-dados">
            <h2 class="lia-h2">Dados da conta</h2>
            <dl class="lia-dados">
                <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
                <div><dt>Telemóvel</dt><dd>{{ $user->phone ?: 'Por indicar' }}</dd></div>
                @if ($curso !== '')
                    <div><dt>Curso</dt><dd>{{ $curso }}</dd></div>
                @endif
                @if ($numero !== '')
                    <div><dt>Número</dt><dd>{{ $numero }}</dd></div>
                @endif
            </dl>
            @if ($user->hasVerifiedEmail())
                <span class="lia-stock">✓ Email verificado</span>
            @else
                @if (session('resent'))
                    <div class="lia-aviso" role="status">Enviámos uma nova ligação para o teu email.</div>
                @endif
                <form action="{{ route('verification.resend') }}" method="POST">
                    @csrf
                    <button type="submit" class="lia-botao lia-botao-branco lia-botao-pequeno">Verificar email</button>
                </form>
            @endif
        </section>
    </div>
    <nav class="lia-perfil-lado" aria-label="Conta">
        @foreach ($ligacoes as [$texto, $endereco])
            <a href="{{ $endereco }}">{{ $texto }}<span aria-hidden="true">›</span></a>
        @endforeach
        <button type="submit" form="logout-form">Sair<span aria-hidden="true">›</span></button>
    </nav>
</main>
@endsection
