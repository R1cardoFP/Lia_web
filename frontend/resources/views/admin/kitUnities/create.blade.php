@extends('adminlte::page')

@section('title', 'Configurar Unidades do Kit')

@section('content')
<div class="lia-admin-kit-create">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('kits.index') }}">Kits</a></li>
        <li aria-current="page">Configurar unidades</li>
    </ol>
    <header class="lia-admin-equipment-heading lia-admin-kit-form-heading">
        <div>
            <h1>Configurar unidades do kit</h1>
            <p>{{ $kitName }} · {{ $quantity }} {{ $quantity === 1 ? 'unidade' : 'unidades' }}</p>
        </div>
    </header>

    <form action="{{ route('kits.storeUnities') }}" method="POST" class="lia-admin-kit-unit-form" novalidate>
        @csrf
        @method('POST')

        
        @for ($i = 0; $i < $quantity; $i++)
            <section class="card lia-admin-equipment-form-card lia-admin-kit-unit-card">
                <div class="card-header">
                    <h2>Unidade #{{ $i + 1 }}</h2>
                </div>
                <div class="card-body">
                <div class="form-group">
                    <label for="lia_code_{{ $i }}">Código LIA</label>
                
                {{-- Campo do Código LIA desta unidade específica --}}
                    <input type="text" id="lia_code_{{ $i }}" name="lia_codes[{{ $i }}]" class="form-control" value="{{ old('lia_codes.'.$i) }}" required>
                    @if($errors->has("lia_codes.$i"))
                        <span class="text-danger">{{ $errors->first("lia_codes.$i") }}</span>
                    @endif
                </div>

                <div class="form-group">
                    <label for="ipvc_ref_{{ $i }}">Referência IPVC</label>
                    <input type="text" id="ipvc_ref_{{ $i }}" name="ipvc_ref[{{ $i }}]" class="form-control" value="{{ old('ipvc_ref.'.$i) }}">
                    @if($errors->has("ipvc_ref.$i"))
                        <span class="text-danger">{{ $errors->first("ipvc_ref.$i") }}</span>
                    @endif
                </div>
                
                <div class="form-group">
                    <div class="lia-admin-kit-selector-heading">
                        <label class="m-0">Equipamentos integrados nesta unidade</label>
                        {{-- Botão elegante para disparar o Modal --}}
                        <button type="button" class="btn btn-sm btn-outline-primary open-selector-btn" data-unit="{{ $i }}">
                            <i class="fas fa-plus" aria-hidden="true"></i> Associar equipamentos
                        </button>
                    </div>

                    
                    <div class="alert alert-danger d-none hidden-item-warning" id="warning-unity-{{ $i }}">
                         Selecionou um equipamento oculto ou em manutenção. Esta unidade ficará automaticamente oculta.
                    </div>

                   <div class="selected-items-list lia-admin-kit-selected-items" id="selected-container-{{ $i }}">
                        @if(old("items_for_unity.$i"))
                            @foreach(old("items_for_unity.$i") as $oldItemId)
                                @php
                                    // Encontra o objeto do item correspondente para recuperar o Nome e o Código LIA
                                    $itemRecuperado = $itensLivres->firstWhere('id', $oldItemId);
                                @endphp
                                
                                @if($itemRecuperado)
                                    <div class="lia-admin-kit-selected-row style-row"
                                        id="selected-item-{{ $itemRecuperado->id }}" data-state="{{ $itemRecuperado->item_unity_state_id }}">
                                        <input type="hidden" name="items_for_unity[{{ $i }}][]" value="{{ $itemRecuperado->id }}">
                                        <span>
                                            <strong>{{ $itemRecuperado->item->nome ?? 'Sem Nome' }}</strong> 
                                            <span class="ml-3 text-secondary" style="font-size: 0.95rem; font-weight: 500;">({{ $itemRecuperado->lia_code }})</span>
                                            
                                            @if($itemRecuperado->item_unity_state_id == 2)
                                                <span class="badge badge-danger ml-2">Oculto</span>
                                            @elseif($itemRecuperado->item_unity_state_id == 4)
                                                <span class="badge badge-warning ml-2 text-dark">Manutenção</span>
                                            @endif
                                        </span>
                                        <button type="button" class="btn btn-outline-danger btn-sm remove-item-btn" data-id="{{ $itemRecuperado->id }}" data-unit="{{ $i }}" aria-label="Remover equipamento {{ $itemRecuperado->lia_code }}">Remover</button>
                                    </div>
                                @endif
                            @endforeach
                        @else
                            {{-- Estado inicial padrão quando a página é aberta pela primeira vez --}}
                            <p class="text-muted m-0 small visual-placeholder">Nenhum equipamento adicionado a esta unidade.</p>
                        @endif
                    </div>
                    @if($errors->has("items_for_unity.$i"))
                        <span class="text-danger">
                             {{ $errors->first("items_for_unity.$i") }}
                        </span>
                    @endif
                </div>
                </div>
            </section>
            @if($i < $quantity - 1)
                <div class="lia-admin-kit-unit-spacer" aria-hidden="true"></div>
            @endif
        @endfor

        
         <div class="lia-admin-kit-form-actions">
            <button type="button" onclick="window.history.back();" class="btn btn-secondary">Voltar</button>
            <button type="submit" class="btn btn-primary">Criar kit</button>
        </div>
    </form>
</div>


<div class="modal fade lia-admin-kit-selector-modal" id="itemSelectorModal" tabindex="-1" aria-labelledby="itemSelectorModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title" id="itemSelectorModalLabel">Associar equipamentos à <span id="modal-unit-title" class="font-weight-bold">Unidade</span></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div>
                    <h6><i class="fas fa-search" aria-hidden="true"></i> Procurar e adicionar equipamentos livres</h6>
                    <label class="sr-only" for="search-items-modal">Pesquisar equipamentos por nome ou código LIA</label>
                    <input type="text" class="form-control mb-3" id="search-items-modal" placeholder="Pesquisar por nome ou código LIA..." autocomplete="off">
                    
                    <div class="available-items-container border p-2 rounded bg-white">
                        @foreach ($itensLivres as $item)
                            
                            <div class="available-item d-flex justify-content-between align-items-center mb-2 p-2 bg-light border rounded"
                                data-nome="{{ $item->item->nome ?? 'Sem Nome' }}" 
                                data-code="{{ $item->lia_code }}"
                                data-state="{{ $item->item_unity_state_id }}">
                                <span class="lia-admin-kit-available-name">
                                    <strong>{{ $item->item->nome ?? 'Sem Nome' }}</strong> 
                                   <span class="lia-admin-kit-available-code">
                                        {{ $item->lia_code }}
                                    </span>
                                    
                                   
                                    @if($item->item_unity_state_id == 2)
                                        <span class="badge badge-secondary ml-2">Oculto</span>
                                    @elseif($item->item_unity_state_id == 4)
                                        <span class="badge badge-warning ml-2">Manutenção</span>
                                    @endif
                                </span>
                                <button type="button" class="btn btn-primary btn-sm modal-add-btn" 
                                        data-id="{{ $item->id }}" 
                                        data-nome="{{ $item->item->nome ?? 'Sem Nome' }}" 
                                        data-code="{{ $item->lia_code }}"
                                        data-state="{{ $item->item_unity_state_id }}">
                                    Adicionar
                                </button>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-white">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Concluir</button>
            </div>
        </div>
    </div>
</div>

{{-- Teu Modal de Alerta Original adaptado --}}
<div class="modal fade" id="itemAlreadySelectedModal" tabindex="-1" aria-labelledby="itemAlreadySelectedModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title text-white" id="itemAlreadySelectedModalLabel">Aviso</h5>
            </div>
            <div class="modal-body text-center">
                <p class="font-weight-bold m-0">Este equipamento já foi adicionado a uma unidade deste kit.</p>
                <p style="color:gray;" class="small mt-2 mb-0">Clique em "Ok" para prosseguir.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Ok</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
<script type="text/javascript">
document.addEventListener("DOMContentLoaded", function () {
    
    let activeUnitId = null;

    // Ação ao clicar no botão para associar equipamentos a uma unidade
    $(document).on('click', '.open-selector-btn', function() {
        activeUnitId = $(this).attr('data-unit');
        
        $('#modal-unit-title').text('Unidade #' + (parseInt(activeUnitId) + 1));
        
        $('#search-items-modal').val('');
        $('.available-item').removeClass('d-none').show();
        
        $('.modal-add-btn').each(function() {
            const itemId = $(this).attr('data-id');
            if ($(`input[value="${itemId}"][name^="items_for_unity"]`).length > 0) {
                $(this).prop('disabled', true).text('Adicionado');
            } else {
                $(this).prop('disabled', false).text('Adicionar');
            }
        });

        $('#itemSelectorModal').modal('show');
    });

    $(document).on('input', '#search-items-modal', function() {
        var valor = $(this).val().toLowerCase().trim();
        $('.available-items-container .item-row, .available-items-container .available-item').each(function() {
            var nome = ($(this).data('nome') || '').toString().toLowerCase();
            var codigo = ($(this).data('code') || '').toString().toLowerCase();
            $(this).toggleClass('d-none', nome.indexOf(valor) === -1 && codigo.indexOf(valor) === -1);
        });
    });
    // Evento de adicionar equipamento
    $(document).on('click', '.modal-add-btn', function(e) {
        e.preventDefault();
        
        const btn = $(this);
        const itemId = btn.attr('data-id');
        const nome = btn.attr('data-nome');
        const code = btn.attr('data-code');
        const state = btn.attr('data-state'); 

        if ($(`input[value="${itemId}"][name^="items_for_unity"]`).length > 0) {
            $('#itemAlreadySelectedModal').modal('show');
            return;
        }

        $(`#selected-container-${activeUnitId} .visual-placeholder`).remove();

        const row = document.createElement('div');
        row.className = 'lia-admin-kit-selected-row style-row';
        row.id = 'selected-item-' + itemId;
        row.dataset.state = state;

        const selectedInput = document.createElement('input');
        selectedInput.type = 'hidden';
        selectedInput.name = 'items_for_unity[' + activeUnitId + '][]';
        selectedInput.value = itemId;
        row.appendChild(selectedInput);

        const details = document.createElement('span');
        details.className = 'lia-admin-kit-selected-details';
        const name = document.createElement('strong');
        name.textContent = nome;
        details.appendChild(name);
        const codeElement = document.createElement('span');
        codeElement.className = 'lia-admin-kit-available-code';
        codeElement.textContent = '(' + code + ')';
        details.appendChild(codeElement);
        if (state == 2 || state == 4) {
            const badge = document.createElement('span');
            badge.className = 'badge ' + (state == 2 ? 'badge-secondary' : 'badge-warning');
            badge.textContent = state == 2 ? 'Oculto' : 'Manutenção';
            details.appendChild(badge);
        }
        row.appendChild(details);

        const removeButton = document.createElement('button');
        removeButton.type = 'button';
        removeButton.className = 'btn btn-outline-danger btn-sm remove-item-btn';
        removeButton.dataset.id = itemId;
        removeButton.dataset.unit = activeUnitId;
        removeButton.textContent = 'Remover';
        removeButton.setAttribute('aria-label', 'Remover equipamento ' + code);
        row.appendChild(removeButton);

        document.getElementById('selected-container-' + activeUnitId).appendChild(row);
        btn.prop('disabled', true).text('Adicionado');

        
        verificarItensOcultos(activeUnitId);
    });

    // Evento de remover item
    $(document).on('click', '.remove-item-btn', function() {
        const itemId = $(this).attr('data-id');
        const unitId = $(this).attr('data-unit');

        const selectedItem = document.getElementById('selected-item-' + itemId);
        if (selectedItem) {
            selectedItem.remove();
        }

        if ($(`#selected-container-${unitId} .style-row`).length === 0) {
            const placeholder = document.createElement('p');
            placeholder.className = 'text-muted m-0 small visual-placeholder';
            placeholder.textContent = 'Nenhum equipamento adicionado a esta unidade.';
            document.getElementById('selected-container-' + unitId).appendChild(placeholder);
        }

        
        verificarItensOcultos(unitId);
    });

    // Função global de deteção
    function verificarItensOcultos(unitId) {
        let temOculto = false;
        
        $(`#selected-container-${unitId} .style-row`).each(function() {
            let estado = $(this).attr('data-state');
            if (estado == '2' || estado == '4') {
                temOculto = true;
            }
        });

        if (temOculto) {
            $(`#warning-unity-${unitId}`).removeClass('d-none');
        } else {
            $(`#warning-unity-${unitId}`).addClass('d-none');
        }
    }

    for (let unitIdx = 0; unitIdx < {{ $quantity }}; unitIdx++) {
        verificarItensOcultos(unitIdx);
    }
});
</script>
@endsection