@php($tipoRodape = Auth::check() ? (int) Auth::user()->user_type_id : 0)
<footer class="lia-rodape">
    <div class="lia-rodape-dentro">
        <div class="lia-rodape-colunas">
            <div class="lia-rodape-lia">
                <img src="{{ url('/images/lia/logo.png') }}" alt="LIA Reservas">
                <span>Laboratório de Interação e Audiovisuais da Escola Superior de Tecnologia e Gestão, IPVC.</span>
            </div>
            <nav class="lia-rodape-coluna" aria-label="Reservar">
                <b>Reservar</b>
                <a href="{{ route('catalogo') }}">Catálogo</a>
                <a href="{{ url('/kits') }}">Kits</a>
                @if (in_array($tipoRodape, [1, 3], true))
                    <a href="{{ url('/lia-space') }}">Espaço LIA</a>
                @endif
            </nav>
            <nav class="lia-rodape-coluna" aria-label="A minha conta">
                <b>A minha conta</b>
                @auth
                    <a href="{{ route('perfil.reserves') }}">As minhas reservas</a>
                    <a href="{{ route('reserve.index') }}">Carrinho</a>
                    <a href="{{ url('/perfil') }}">O meu perfil</a>
                @else
                    <a href="{{ route('login') }}">Entrar</a>
                    <a href="{{ route('register') }}">Criar conta</a>
                @endauth
            </nav>
            <div class="lia-rodape-coluna">
                <b>Contactos</b>
                {{-- Falta o email do LIA --}}
                <span>Sala L 3.6, ESTG</span>
                @auth
                    <a href="{{ route('disponibilidade.index') }}">Horários do técnico</a>
                @endauth
            </div>
        </div>
        <div class="lia-rodape-fim">
            @if (request()->is('/'))
                <span>Auditoria realizada por Alunos do Curso de Engenharia de Computação Gráfica e Multimédia.</span>
            @else
                <span>LIA Reservas</span>
            @endif
            <span>ESTG-IPVC, Viana do Castelo</span>
        </div>
    </div>
</footer>
