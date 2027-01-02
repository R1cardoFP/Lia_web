@extends('adminlte::page')

@section('title', 'Kit')

@section('content')
<div class="lia-admin-kit-detail">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('kits.index') }}">Kits</a></li>
        <li aria-current="page">{{ $unidade->lia_code }}</li>
    </ol>
    <div class="row mb-4">
        <div class="col-12">
            <header class="lia-admin-equipment-heading lia-admin-kit-detail-heading">
                <div>
                    <h1>{{ $kit->name }}</h1>
                    <p>Unidade {{ $unidade->lia_code }}</p>
                </div>
            </header>
        </div>
    </div>

    <div class="row lia-admin-kit-detail-grid">
       
          <div class="col-md-4 col-sm-12 mb-4 lia-admin-kit-detail-aside">
    <div class="lia-admin-kit-image">
        @php
            $kitImagePath = ltrim((string) ($kit->image ?? ''), '/');
            $kitImageUrl = $kitImagePath !== ''
                ? (is_file(public_path($kitImagePath)) ? asset($kitImagePath) : asset('storage/' . $kitImagePath))
                : null;
        @endphp
        @if($kitImageUrl)
            <img id="img" src="{{ $kitImageUrl }}" class="img-fluid" alt="{{ $kit->name }}">
        @else
            <span class="text-muted">Sem fotografia</span>
        @endif
    </div>
</div>

       
        <div class="col-md-8 col-sm-12 lia-admin-kit-detail-main">
            
            
            <div class="mb-4 lia-admin-kit-detail-section lia-admin-kit-unit-info">
                @php
                    $estadoKit = (int) $unidade->kit_unity_state_id;
                    // A API põe o kit oculto enquanto tiver algum equipamento que não esteja ativo
                    $porReativar = $unidade->itemUnities->filter(function ($itemUnity) {
                        return (int) $itemUnity->item_unity_state_id !== 1;
                    })->map(function ($itemUnity) {
                        return (optional($itemUnity->item)->nome ?: 'Equipamento') . ' (' . $itemUnity->lia_code . ')';
                    })->implode(', ');
                    $confirmacaoAtivar = $porReativar === ''
                        ? 'O kit ' . $unidade->lia_code . ' passa a Ativo e volta a ficar visível para reserva. Continuar?'
                        : 'O kit ' . $unidade->lia_code . ' sai de manutenção, mas fica Oculto, porque tem equipamentos por reativar: ' . $porReativar . '. Continuar?';
                @endphp
                <div class="lia-admin-unit-heading mb-3">
                    <h2 class="text-dark font-weight-bold m-0">Informações da unidade atual</h2>
                    @if ($estadoKit === 4 || ($estadoKit === 2 && $porReativar === ''))
                        <button type="button" id="ativar-unidade" class="btn lia-btn-positivo" data-confirmacao="{{ $confirmacaoAtivar }}">{{ $estadoKit === 4 ? 'Tirar de manutenção' : 'Tornar visível' }}</button>
                    @endif
                </div>
                @if ($porReativar !== '' && in_array($estadoKit, [2, 4], true))
                    <p class="lia-admin-unit-note">
                        {{ $estadoKit === 4 ? 'Ao sair de manutenção, o kit fica oculto.' : 'O kit está oculto.' }}
                        Para ficar visível, reativa primeiro: {{ $porReativar }}.
                    </p>
                @endif
                
                <form id="form-unidade" action="{{ route('kits.updateUnity', $unidade->id) }}" method="POST">
                    @csrf
                    @method('PUT')
                    
                    <ul class="list-group shadow-sm">
                        <li class="list-group-item d-flex align-items-center">
                            <label class="mr-2" for="lia_code">Código LIA</label>
                            <input type="text" id="lia_code" name="lia_code" class="form-control form-control-sm" value="{{ $unidade->lia_code }}">
                        </li>
                        
                        <li class="list-group-item d-flex align-items-center">
                            <label class="mr-2" for="kit_unity_state_id">Estado</label>
                            <select id="kit_unity_state_id" name="kit_unity_state_id" class="form-control form-control-sm mr-2">
                                <option value="1" {{ $unidade->kit_unity_state_id == 1 ? 'selected' : '' }}>Ativo (Visível)</option>
                                <option value="2" {{ $unidade->kit_unity_state_id == 2 ? 'selected' : '' }}>Oculto</option>
                                <option value="4" {{ $unidade->kit_unity_state_id == 4 ? 'selected' : '' }}>Manutenção</option>
                            </select>
                        </li>

                        <li class="list-group-item d-flex align-items-center">
                            <label class="mr-2" for="ipvc_ref">Referência IPVC</label>
                            <input type="text" id="ipvc_ref" name="ipvc_ref" class="form-control form-control-sm" value="{{ $unidade->ipvc_ref }}" placeholder="Ex: IPVC-XXXX">
                        </li>

                       {{-- O bloco fica visível se o estado for 2 (Oculto) ou 4 (Manutenção) --}}
                        <li class="list-group-item" id="bloco-observacoes" style="display: {{ in_array($unidade->kit_unity_state_id, [2, 4]) ? 'block' : 'none' }};">
                            <span class="mr-2 d-block mb-2">Motivo / Observações: </span>
                            <textarea id="observacoes" name="observacoes" class="form-control form-control-sm" rows="2" placeholder="Ex: Fecho da mala partido, a aguardar reparação.">{{ $unidade->observacoes }}</textarea>
                        </li>
                        {{-- FIM DO BLOCO --}}
                    </ul>   

                    
                    @foreach($unidade->itemUnities as $itemUnity)
                        <input type="hidden" name="items_kept[]" value="{{ $itemUnity->id }}">
                    @endforeach
                </form>
            </div>

            
<div class="mb-4 pt-3 lia-admin-kit-components lia-admin-kit-detail-section">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="text-dark font-weight-bold m-0">Equipamentos incluídos no kit</h2>
        <button type="button" class="btn lia-btn-editar" data-toggle="modal" data-target="#modalGerarItens">
            Gerir equipamentos
        </button>
    </div>

    @if($unidade->itemUnities->count() > 0)
        <div class="table-responsive shadow-sm rounded">
            <table class="table table-striped table-hover bg-white m-0 lia-admin-mobile-table">
                <thead class="thead-light">
                    <tr>
                        <th>Equipamento</th>
                        <th>Modelo</th>
                        <th>Preço / dia</th>
                        <th>Código LIA</th>  
                        <th>Estado</th> 
                    </tr>
                </thead>
                <tbody>
    @foreach ($unidade->itemUnities as $itemUnity)
    <tr>
        <td data-label="Equipamento"><strong>{{ $itemUnity->item->nome }}</strong></td>
        <td data-label="Modelo">{{ $itemUnity->item->model ?? 'N/A' }}</td>
        <td class="lia-valor" data-label="Preço / dia">{{ number_format($itemUnity->item->price_day ?? 0, 2, ',', '.') }} €</td>
        <td data-label="Código LIA">{{ $itemUnity->lia_code }}</td> 
        <td data-label="Estado">
            <span class="badge 
                @if($itemUnity->item_unity_state_id == 1) badge-success 
                @elseif($itemUnity->item_unity_state_id == 2) badge-secondary 
                @elseif($itemUnity->item_unity_state_id == 4) badge-warning 
                @else badge-danger @endif">
                {{ (int) $itemUnity->item_unity_state_id === 4 ? 'Em manutenção' : ($itemUnity->itemUnityState->description ?? 'Estado ' . $itemUnity->item_unity_state_id) }}
            </span>

            
            @if(!empty($itemUnity->observacoes) && in_array($itemUnity->item_unity_state_id, [2, 4]))
                <span class="d-block text-muted mt-1 small" style="line-height: 1.2;">
                    <i class="fas fa-exclamation-triangle text-warning"></i> {{ $itemUnity->observacoes }}
                </span>
            @endif
        </td>
    </tr>
    @endforeach
</tbody>
            </table>
        </div>
    @else
        <div class="alert alert-light border text-muted italic small shadow-sm">
            Nenhum equipamento associado a esta unidade de kit. Clique em "Gerir equipamentos" para adicionar.
        </div>
    @endif
</div>

            
            <div class="mb-4 pt-3 lia-admin-kit-detail-section">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="text-dark font-weight-bold m-0">Informações do kit</h2>
                    <a href="{{ route('kits.edit', $kit->id) }}" class="btn lia-btn-editar">Editar kit</a>
                </div>
                
                <ul class="list-group shadow-sm">
                    <li class="list-group-item">Descrição: {{ $kit->description }}</li>
                    <li class="list-group-item">Preço: {{ number_format($kit->price, 2, ',', '.') }} €</li>
                    <li class="list-group-item">Preço / dia : {{ number_format($kit->price_day, 2, ',', '.') }} € / dia</li>
                    

                    <li class="list-group-item text-muted italic small">
                        Mais unidades do mesmo kit registadas
                    </li>

                    <li class="list-group-item bg-light">Quantidade Total: {{ $kit->quantity }}</li>
                    @if(isset($unidadesDoKit) && $unidadesDoKit->count() > 0)
                    <li class="list-group-item bg-light p-0">
                        <table class="table table-sm m-0 lia-admin-mobile-table">
                            <thead>
                                <tr>
                                    <th class="border-top-0 pl-3">Código LIA</th>
                                    <th class="border-top-0">Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($unidadesDoKit as $u)
                                <tr>
                                    <td class="align-middle pl-3" data-label="Código LIA">
                                        <a href="{{ route('kits.show', $u->id) }}" style="color: black; font-weight: 500;">
                                            {{ $u->lia_code }}
                                        </a>
                                    </td>
                                    <td class="align-middle" data-label="Estado">
                                        @if($u->kit_unity_state_id == 1)
                                            <span class="badge badge-success">Ativo</span>
                                        @elseif($u->kit_unity_state_id == 2)
                                            <span class="badge badge-secondary">Oculto</span>
                                        @elseif($u->kit_unity_state_id == 3)
                                            <span class="badge badge-danger">Anulado</span>
                                        @elseif($u->kit_unity_state_id == 4)
                                            <span class="badge badge-warning">Em manutenção</span>
                                        @endif

                                        @php $reservaAtual = $u->reservaAtiva(); @endphp
                                        @if($reservaAtual)
                                            <span class="badge badge-info ml-1">
                                                <i class="fas fa-user-check"></i> Em Uso (Reserva #{{ $reservaAtual }})
                                            </span>
                                        @endif

                                        {{-- AQUI ESTÁ A PARTE QUE MOSTRA O PORQUÊ DA MALA ESTAR OCULTA OU EM MANUTENÇÃO --}}
                                        @if(!empty($u->observacoes) && in_array($u->kit_unity_state_id, [2, 4]))
                                            <span class="d-block text-muted mt-1 small" style="line-height: 1.2;">
                                                <i class="fas fa-info-circle"></i> {{ $u->observacoes }}
                                            </span>
                                        @endif

                                       
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </li>
                    @endif
                </ul>

                
                <div class="mt-3 pt-4 mb-5">
                    <form action="{{ route('kitUnity.destroy', $unidade->id) }}" method="POST" class="form-inline" onsubmit="return confirm('Tem a certeza que deseja anular esta unidade de kit? Os equipamentos associados serão libertados.');">
                        @csrf
                        @method('DELETE')
                        <button class="btn lia-btn-perigo">Anular unidade</button>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>


<div class="modal fade lia-admin-kit-manage-modal" id="modalGerarItens" tabindex="-1" role="dialog" aria-labelledby="modalGerarItensLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title" id="modalGerarItensLabel">Gerir equipamentos do kit</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            
            <form id="form-gerar-itens" action="{{ route('kits.updateUnity', $unidade->id) }}" method="POST">
                @csrf
                @method('PUT')
                {{-- Inputs ocultos sincronizados com o formulário principal --}}
                <input type="hidden" id="modal_lia_code" name="lia_code" value="{{ $unidade->lia_code }}">
                <input type="hidden" id="modal_ipvc_ref" name="ipvc_ref" value="{{ $unidade->ipvc_ref }}">
                <input type="hidden" id="modal_kit_state_id" name="kit_unity_state_id" value="{{ $unidade->kit_unity_state_id }}">

                <div class="modal-body">
                    {{-- Espaço de Alerta Dinâmico para Itens Ocultos --}}
                    <div id="aviso-item-oculto" class="alert alert-danger">
                        Existem equipamentos ocultos ou em manutenção selecionados. Ao guardar, esta unidade de kit passará automaticamente para oculto.
                    </div>

                    <p class="text-muted mb-3">Selecione os equipamentos desta unidade de kit. Desmarque para remover.</p>
                    
                    {{-- Barra de Pesquisa Geral dentro do Modal --}}
                    <div class="mb-3">
                        <div class="input-group">
                            <div class="input-group-prepend">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                            </div>
                            <label class="sr-only" for="search-items-modal">Pesquisar equipamentos por nome ou código LIA</label>
                            <input type="text" class="form-control" id="search-items-modal" placeholder="Pesquisar por nome ou código LIA..." autocomplete="off">
                        </div>
                    </div>

                    {{-- Lista 1: Equipamentos já associados --}}
                    <h6 class="font-weight-bold text-secondary mb-2">Equipamentos atuais do kit</h6>
                    <div class="available-items-container border p-2 rounded bg-white mb-4" style="max-height: 200px; overflow-y: auto;">
                        @foreach($unidade->itemUnities as $itemUnity)
                            <div class="item-row d-flex justify-content-between align-items-center mb-2 p-2 bg-light border rounded"
                                 data-nome="{{ $itemUnity->item->nome ?? 'Sem Nome' }}" 
                                 data-code="{{ $itemUnity->lia_code }}">
                                <span>
                                    <input type="checkbox" name="items_kept[]" value="{{ $itemUnity->id }}" class="check-item mr-2" data-state="{{ $itemUnity->item_unity_state_id }}" aria-label="Manter {{ $itemUnity->item->nome ?? 'equipamento' }} {{ $itemUnity->lia_code }}" checked>
                                    <strong>{{ $itemUnity->item->nome ?? 'Sem Nome' }}</strong>
                                    <span class="ml-3 text-secondary small">{{ $itemUnity->lia_code }}</span>
                                    @if($itemUnity->item_unity_state_id == 2)
                                          <span class="ml-2" style="color: red; font-size: 0.8rem; font-weight: bold;">Oculto</span>
                                    @elseif($itemUnity->item_unity_state_id == 4)
                                          <span class="ml-2 text-warning" style="font-size: 0.8rem; font-weight: bold;">Em manutenção</span>
                                    @endif
                                </span>
                            </div>
                        @endforeach
                    </div>

                    {{-- Lista 2: Equipamentos livres elegíveis --}}
                    <h6 class="font-weight-bold text-secondary mb-2">Adicionar equipamentos</h6>
                    <div class="available-items-container border p-2 rounded bg-white" style="max-height: 200px; overflow-y: auto;">
                        @if($itensLivres->count() > 0)
                            @foreach($itensLivres as $itemLivre)
                                <div class="item-row d-flex justify-content-between align-items-center mb-2 p-2 bg-light border rounded"
                                     data-nome="{{ $itemLivre->item->nome ?? 'Sem Nome' }}" 
                                     data-code="{{ $itemLivre->lia_code }}">
                                    <span>
                                        <input type="checkbox" name="items_kept[]" value="{{ $itemLivre->id }}" class="check-item mr-2" data-state="{{ $itemLivre->item_unity_state_id }}" aria-label="Adicionar {{ $itemLivre->item->nome ?? 'equipamento' }} {{ $itemLivre->lia_code }}">
                                        <strong>{{ $itemLivre->item->nome ?? 'Sem Nome' }}</strong>
                                        <span class="ml-3 text-secondary small">{{ $itemLivre->lia_code }}</span>
                                        @if($itemLivre->item_unity_state_id == 2)
                                            <span class="ml-2" style="color: red; font-size: 0.8rem; font-weight: bold;">Oculto</span>
                                        @elseif($itemLivre->item_unity_state_id == 4)
                                            <span class="ml-2 text-warning" style="font-size: 0.8rem; font-weight: bold;">Em manutenção</span>
                                        @endif
                                    </span>
                                </div>
                            @endforeach
                        @else
                            <div class="text-center text-muted p-3 small">Nenhum equipamento livre e elegível neste momento.</div>
                        @endif
                    </div>
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn lia-btn-neutro" data-dismiss="modal">Fechar</button>
                    <button type="submit" class="btn lia-btn-principal">Guardar alterações</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('js')
<script>
    $(document).ready(function() {

        // 1. VARIÁVEIS INICIAIS
        let liaOriginalValue = $('#lia_code').val();
        let ipvcOriginalValue = $('#ipvc_ref').val();
        let obsOriginalValue = $('#observacoes').val();

        
        // 2. AUTO-SAVE (OBSERVAÇÕES, ESTADO E LIA)
        // Auto-save das observações ao clicar fora
        $('#observacoes').on('blur', function() {
            if ($(this).val().trim() !== (obsOriginalValue || '').trim()) {
                $('#form-unidade').submit();
            }
        });

        // Sincroniza e faz auto-save do Estado
        $('#kit_unity_state_id').on('change', function() {
            $('#modal_kit_state_id').val($(this).val());
            $('#form-unidade').submit();
        });

        // Muda o Estado e deixa o campo guardar sozinho, como se fosse escolhido à mão
        $('#ativar-unidade').on('click', function() {
            if (confirm(this.dataset.confirmacao)) {
                $('#kit_unity_state_id').val('1').trigger('change');
            }
        });

        // Auto-save do LIA Code ao clicar fora
        $('#lia_code').on('blur', function() {
            if ($(this).val().trim() !== liaOriginalValue) {
                $('#form-unidade').submit();
            }
        });

        // Previne submissão ao carregar no Enter no campo LIA (faz blur em vez disso)
        $('#lia_code').on('keypress', function(e) {
            if (e.which == 13) {
                e.preventDefault();
                $(this).blur(); 
            }
        });

        // Sincroniza o LIA com o input escondido do Modal
        $('#lia_code').on('input change blur', function() {
            $('#modal_lia_code').val($(this).val().trim());
        });

        // ==========================================
        // 3. LÓGICA DO MODAL (GERIR ITENS)
        // ==========================================

        $('#ipvc_ref').on('blur', function() {
            if ($(this).val().trim() !== ipvcOriginalValue) {
                $('#form-unidade').submit();
            }
        });

        $('#ipvc_ref').on('keypress', function(e) {
            if (e.which == 13) {
                e.preventDefault();
                $(this).blur(); 
            }
        });

        $('#ipvc_ref').on('input change blur', function() {
            $('#modal_ipvc_ref').val($(this).val().trim());
        });

        
        function verificarItensOcultosSelecionados() {
            let itemOcultoMarcado = false;
            
            $('.check-item:checked').each(function() {
                let estadoItem = $(this).data('state');
                if (estadoItem == 2 || estadoItem == "2" || estadoItem == 4 || estadoItem == "4") {
                    itemOcultoMarcado = true;
                }
            });

            // Em manutenção (4) o kit mantém o estado, por isso não há aviso
            if (itemOcultoMarcado && $('#modal_kit_state_id').val() != 4) {
                $('#aviso-item-oculto').removeClass('d-none');
            } else {
                $('#aviso-item-oculto').addClass('d-none');
            }
        }

        $(document).on('change', '.check-item', function() {
            verificarItensOcultosSelecionados();
        });

        $('#modalGerarItens').on('shown.bs.modal', function () {
            verificarItensOcultosSelecionados();
        });

        // Pesquisa no Modal
        $('#search-items-modal').on('keyup', function() {
            let valor = $(this).val().toLowerCase().trim();
            
            $('#modalGerarItens .item-row').each(function() {
                let nome = $(this).data('nome') ? $(this).data('nome').toString().toLowerCase() : '';
                let code = $(this).data('code') ? $(this).data('code').toString().toLowerCase() : '';
                
                if (nome.includes(valor) || code.includes(valor)) {
                    $(this).removeClass('d-none').addClass('d-flex');
                } else {
                    $(this).removeClass('d-flex').addClass('d-none');
                }
            });
        });

        // Validação ao submeter o Modal
        $('#form-gerar-itens').on('submit', function(e) {
            let totalMarcados = $('.check-item:checked').length;

            if (totalMarcados === 0) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Ação bloqueada',
                    text: 'O kit não pode ficar sem equipamentos associados. Selecione pelo menos um equipamento.'
                });
                return false;
            }

            let temOculto = !$('#aviso-item-oculto').hasClass('d-none');
            if (temOculto) {
                let confirmacao = confirm('Os itens ocultos/em manutenção selecionados vão forçar esta unidade de Kit a ficar no estado Oculto.');
                if (!confirmacao) {
                    e.preventDefault();
                    return false;
                }
            }
        });

        // ==========================================
        // 4. MENSAGENS DE ERRO (TOASTS)
        // ==========================================
        @if($errors->any())
            let mensagemErro = @json($errors->first());
            Swal.fire({
                icon: 'error',
                title: 'Não foi possível guardar o kit',
                text: mensagemErro
            });
        @endif
    });
</script>
@endsection