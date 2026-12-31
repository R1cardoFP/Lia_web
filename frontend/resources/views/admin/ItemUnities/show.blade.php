@extends('adminlte::page')

@section('title', 'Equipamentos')

@section('content')
<div class="lia-admin-equipment lia-admin-item-detail">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('itens.index') }}">Equipamentos</a></li>
        <li>{{ $item->nome }}</li>
        <li aria-current="page">{{ $unidade->lia_code }}</li>
    </ol>

    <header class="lia-admin-equipment-heading">
        <h1>{{ $item->nome }}</h1>
        <a href="{{ route('itens.edit', $item->id) }}" class="btn lia-btn-editar">Editar equipamento</a>
    </header>

    <div class="lia-admin-item-detail-grid">
        <div class="lia-admin-item-detail-main">
            <section class="card lia-admin-equipment-panel">
                @php
                    $estadoUnidade = (int) $unidade->item_unity_state_id;
                    $kitDaUnidade = $unidade->kitUnity;
                    $confirmacaoAtivar = 'A unidade ' . $unidade->lia_code . ' passa a Ativo e volta a ficar visível para reserva.';
                    if ($kitDaUnidade) {
                        // A API volta a calcular o estado do kit, exceto se ele próprio estiver em manutenção
                        $confirmacaoAtivar .= ' Faz parte do kit "' . (optional($kitDaUnidade->kit)->name ?: $kitDaUnidade->lia_code) . '" (' . $kitDaUnidade->lia_code . '), que '
                            . ((int) $kitDaUnidade->kit_unity_state_id === 4
                                ? 'continua em manutenção.'
                                : 'fica ativo se os outros equipamentos do kit estiverem todos ativos, ou oculto se algum não estiver.');
                    }
                    $confirmacaoAtivar .= ' Continuar?';
                @endphp
                <div class="card-header lia-admin-unit-heading">
                    <h2>Unidade {{ $unidade->lia_code }}</h2>
                    @if (in_array($estadoUnidade, [2, 4], true))
                        <button type="button" id="ativar-unidade" class="btn lia-btn-positivo" data-confirmacao="{{ $confirmacaoAtivar }}">{{ $estadoUnidade === 4 ? 'Tirar de manutenção' : 'Tornar visível' }}</button>
                    @endif
                </div>
                <div class="card-body">
                    <form id="form-unidade" action="{{ route('unidades.updateUnity', $unidade->id) }}" method="POST">
                        @csrf
                        @method('PUT')

                        <div class="lia-admin-item-unit-fields">
                            <div class="form-group">
                                <label for="lia_code">Código LIA</label>
                                <input type="text" id="lia_code" name="lia_code" class="form-control" value="{{ $unidade->lia_code }}">
                            </div>

                            <div class="form-group">
                                <label for="item_unity_state_id">Estado</label>
                                <select id="item_unity_state_id"
                                        name="item_unity_state_id"
                                        class="form-control"
                                        data-atual="{{ $unidade->item_unity_state_id }}"
                                        data-has-kit="{{ $unidade->kitUnity ? 'true' : 'false' }}"
                                        data-kit-name="{{ $unidade->kitUnity && $unidade->kitUnity->kit ? $unidade->kitUnity->kit->name : '' }}"
                                        data-kit-lia="{{ $unidade->kitUnity ? $unidade->kitUnity->lia_code : '' }}">
                                    <option value="1" {{ $unidade->item_unity_state_id == 1 ? 'selected' : '' }}>Ativo (Visível)</option>
                                    <option value="2" {{ $unidade->item_unity_state_id == 2 ? 'selected' : '' }}>Oculto</option>
                                    <option value="4" {{ $unidade->item_unity_state_id == 4 ? 'selected' : '' }}>Manutenção</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="ipvc_ref">Referência IPVC</label>
                                <input type="text" id="ipvc_ref" name="ipvc_ref" class="form-control" value="{{ $unidade->ipvc_ref }}" placeholder="Ex.: IPVC-XXXX">
                            </div>

                            <div class="form-group">
                                <label for="serial_number">Número de série</label>
                                <input type="text" id="serial_number" name="serial_number" class="form-control" value="{{ $unidade->serial_number }}" placeholder="Ex.: SN-XXXX">
                            </div>

                            <div class="form-group">
                                <label for="data_aquisicao">Data de aquisição</label>
                                <input type="date"
                                       id="data_aquisicao"
                                       name="data_aquisicao"
                                       class="form-control"
                                       value="{{ $unidade->data_aquisicao ? $unidade->data_aquisicao->format('Y-m-d') : '' }}"
                                       max="{{ date('Y-m-d') }}">
                            </div>
                        </div>

                        <div class="form-group lia-admin-item-observations"
                             id="bloco-observacoes"
                             style="display: {{ in_array($unidade->item_unity_state_id, [2, 4]) ? 'block' : 'none' }};">
                            <label for="observacoes">Motivo / Observações</label>
                            <textarea id="observacoes" name="observacoes" class="form-control" rows="3" placeholder="Ex.: lente riscada, a aguardar orçamento.">{{ $unidade->observacoes }}</textarea>
                        </div>

                        <p class="lia-admin-item-lifetime">
                            <strong>Tempo de vida:</strong> {{ $unidade->tempo_de_vida }}
                        </p>
                    </form>

                    <form id="form-anular-unidade"
                          action="{{ route('unidades.anular', $unidade->id) }}"
                          method="POST"
                          data-has-kit="{{ $unidade->kitUnity ? 'true' : 'false' }}"
                          data-kit-name="{{ $unidade->kitUnity && $unidade->kitUnity->kit ? $unidade->kitUnity->kit->name : '' }}"
                          data-kit-lia="{{ $unidade->kitUnity ? $unidade->kitUnity->lia_code : '' }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn lia-btn-perigo">Eliminar unidade</button>
                    </form>
                </div>
            </section>

            <section class="card lia-admin-equipment-panel">
                <div class="card-header">
                    <h2>Unidades deste equipamento</h2>
                </div>
                <div class="table-responsive">
                    <table class="table lia-admin-equipment-units-table">
                        <thead>
                            <tr>
                                <th>Código LIA</th>
                                <th>Referência IPVC</th>
                                <th>Estado e reserva</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($unidadesDoItem as $unit)
                                <tr>
                                    <td><a href="{{ route('itens.show', $unit->id) }}">{{ $unit->lia_code }}</a></td>
                                    <td>{{ $unit->ipvc_ref }}</td>
                                    <td>
                                        @if($unit->item_unity_state_id == 1)
                                            <span class="badge badge-success">Ativo</span>
                                        @elseif($unit->item_unity_state_id == 2)
                                            <span class="badge badge-secondary">Oculto</span>
                                        @elseif($unit->item_unity_state_id == 3)
                                            <span class="badge badge-danger">Anulado</span>
                                        @elseif($unit->item_unity_state_id == 4)
                                            <span class="badge badge-warning">Em manutenção</span>
                                        @endif

                                        @php $activeReservation = $unit->reservaAtiva(); @endphp
                                        @if($activeReservation)
                                            <span class="badge badge-info ml-1">
                                                Em uso (Reserva #{{ $activeReservation }})
                                            </span>
                                        @endif

                                        @if(!empty($unit->observacoes) && in_array($unit->item_unity_state_id, [2, 4]))
                                            <small class="lia-admin-equipment-unit-note">{{ $unit->observacoes }}</small>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <aside class="lia-admin-item-detail-aside">
            <section class="card lia-admin-equipment-panel">
                <div class="card-body">
                    <h2>Informações do equipamento</h2>
                    <img class="lia-admin-equipment-detail-image"
                         src="../../{{ $item->image }}"
                         alt="{{ $item->nome }}">
                    <dl class="lia-admin-equipment-information">
                        <div><dt>Modelo</dt><dd>{{ $item->model }}</dd></div>
                        <div><dt>Categoria</dt><dd>{{ $item->itemCategorie->description ?? 'Sem categoria' }}</dd></div>
                        <div><dt>Preço do equipamento</dt><dd>{{ $item->preco ? number_format($item->preco, 2, ',', '.') . ' €' : 'Não registado' }}</dd></div>
                        <div><dt>Preço por dia</dt><dd>{{ $item->price_day ? number_format($item->price_day, 2, ',', '.') . ' €' : '0,00 €' }}</dd></div>
                        <div><dt>Unidades</dt><dd>{{ $item->quantity }}</dd></div>
                        <div><dt>Acessórios</dt><dd>{{ $item->acessorio ?? 'Nenhum acessório registado' }}</dd></div>
                        <div><dt>Observações</dt><dd>{{ $item->observation ?? 'Nenhuma observação' }}</dd></div>
                    </dl>
                </div>
            </section>
        </aside>
    </div>
</div>
@endsection

@section('js')
<script>
    $(document).ready(function() {
        let liaOriginalValue = $('#lia_code').val();
        let dataOriginalValue = $('#data_aquisicao').val();
        let estadoAnterior = $('#item_unity_state_id').val();
        let obsOriginalValue = $('#observacoes').val();
        let ipvcOriginalValue = $('#ipvc_ref').val();
        let serialOriginalValue = $('#serial_number').val();

        $('#observacoes').on('blur', function() {
            if ($(this).val().trim() !== (obsOriginalValue || '').trim()) {
                $('#form-unidade').submit();
            }
        });

        $('#item_unity_state_id').on('change', function() {
            let novoEstado = $(this).val();
            let hasKit = $(this).data('has-kit') === true || $(this).data('has-kit') === 'true';

            if (novoEstado == 2 && hasKit) {
                let kitNome = $(this).data('kit-name');
                let kitLia = $(this).data('kit-lia');
                let mensagem = `Tem a certeza? O kit cujo nome é "${kitNome}" e o código LIA é "${kitLia}" irá ficar oculto.`;

                if (!confirm(mensagem)) {
                    $(this).val(estadoAnterior);
                    return false;
                }
            }

            estadoAnterior = novoEstado;
            $('#form-unidade').submit();
        });

        // Muda o Estado e deixa o campo guardar sozinho, como se fosse escolhido à mão
        $('#ativar-unidade').on('click', function() {
            if (confirm(this.dataset.confirmacao)) {
                $('#item_unity_state_id').val('1').trigger('change');
            }
        });

        $('#form-anular-unidade').on('submit', function(event) {
            let hasKit = $(this).data('has-kit') === true || $(this).data('has-kit') === 'true';
            let message;

            if (hasKit) {
                let kitNome = $(this).data('kit-name');
                let kitLia = $(this).data('kit-lia');
                message = `Tem a certeza que quer eliminar esta unidade? O kit cujo nome é "${kitNome}" e o código LIA é "${kitLia}" irá ficar oculto.`;
            } else {
                message = 'Tem a certeza que deseja anular esta unidade?';
            }

            if (!confirm(message)) {
                event.preventDefault();
                return false;
            }
        });

        $('#data_aquisicao').on('change', function() {
            if ($(this).val() !== dataOriginalValue) {
                $('#form-unidade').submit();
            }
        });

        $('#lia_code').on('blur', function() {
            if ($(this).val() !== liaOriginalValue) {
                $('#form-unidade').submit();
            }
        });

        $('#lia_code').on('keypress', function(event) {
            if (event.which == 13) {
                event.preventDefault();
                $(this).blur();
            }
        });

        $('#ipvc_ref').on('blur', function() {
            if ($(this).val() !== ipvcOriginalValue) {
                $('#form-unidade').submit();
            }
        });

        $('#ipvc_ref').on('keypress', function(event) {
            if (event.which == 13) {
                event.preventDefault();
                $(this).blur();
            }
        });

        $('#serial_number').on('blur', function() {
            if ($(this).val() !== serialOriginalValue) {
                $('#form-unidade').submit();
            }
        });

        $('#serial_number').on('keypress', function(event) {
            if (event.which == 13) {
                event.preventDefault();
                $(this).blur();
            }
        });

        @if($errors->any())
            let validationMessage = @json($errors->first());
            Swal.fire({
                icon: 'error',
                title: 'Não foi possível guardar a unidade',
                text: validationMessage
            });
        @endif
    });
</script>
@endsection
