{{-- Pesquisa das listas: o lia.js troca os cartões enquanto se escreve --}}
<form method="get" class="lia-pesquisa" role="search" data-lia-pesquisa="#lia-cartoes">
    <label for="search" class="lia-so-leitor">Pesquisar</label>
    <input id="search" name="search" type="search" placeholder="Pesquisar" value="{{ request('search') }}" autocomplete="off">
</form>
