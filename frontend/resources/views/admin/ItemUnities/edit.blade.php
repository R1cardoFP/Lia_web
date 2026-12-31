@extends('adminlte::page')

@section('title', 'Editar unidades')

@section('content')
<div class="lia-admin-equipment lia-admin-equipment-form-page">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('itens.index') }}">Equipamentos</a></li>
        <li><a href="{{ route('itens.edit', $item->id) }}">{{ $item->nome }}</a></li>
        <li aria-current="page">Unidades</li>
    </ol>

    <header class="lia-admin-equipment-heading lia-admin-equipment-form-heading">
        <h1>Editar unidades</h1>
    </header>

    <p class="lia-admin-equipment-intro">
        Quantidade total: {{ session('dados_item_edicao.quantity') }}
    </p>

    <form action="{{ route('itens.updateUnitiesEtapa', $item->id) }}" method="POST" novalidate>
        @csrf

        <h2 class="lia-admin-unit-section-title">Unidades já registadas</h2>
        <p class="lia-admin-equipment-intro">Podes atualizar os códigos e os dados das unidades atuais.</p>

        @foreach($unidadesAtuais as $unidade)
            <section class="card lia-admin-equipment-form-card lia-admin-unit-entry">
                <div class="card-body">
                    <h3>Unidade {{ $loop->iteration }}</h3>
                    <div class="lia-admin-unit-fields">
                        <div class="form-group">
                            <label for="lia-current-{{ $unidade->id }}">Código LIA</label>
                            <input type="text"
                                   id="lia-current-{{ $unidade->id }}"
                                   name="lias_atuais[{{ $unidade->id }}]"
                                   class="form-control"
                                   value="{{ old('lias_atuais.'.$unidade->id, $unidade->lia_code) }}"
                                   required>
                            @if($errors->has("lias_atuais.".$unidade->id))
                                <span class="text-danger">{{ $errors->first("lias_atuais.".$unidade->id) }}</span>
                            @endif
                        </div>

                        <div class="form-group">
                            <label for="ipvc-current-{{ $unidade->id }}">Referência IPVC</label>
                            <input type="text"
                                   id="ipvc-current-{{ $unidade->id }}"
                                   name="ipvc_ref_atuais[{{ $unidade->id }}]"
                                   class="form-control"
                                   value="{{ old('ipvc_ref_atuais.' . $unidade->id, $unidade->ipvc_ref) }}"
                                   placeholder="Ex.: IPVC-XXXX">
                            @if($errors->has("ipvc_ref_atuais." . $unidade->id))
                                <span class="text-danger">{{ $errors->first("ipvc_ref_atuais." . $unidade->id) }}</span>
                            @endif
                        </div>

                        <div class="form-group">
                            <label for="serial-current-{{ $unidade->id }}">Número de série</label>
                            <input type="text"
                                   id="serial-current-{{ $unidade->id }}"
                                   name="serial_number_atuais[{{ $unidade->id }}]"
                                   class="form-control"
                                   value="{{ old('serial_number_atuais.' . $unidade->id, $unidade->serial_number) }}"
                                   placeholder="Ex.: SN-XXXX">
                            @if($errors->has("serial_number_atuais." . $unidade->id))
                                <span class="text-danger">{{ $errors->first("serial_number_atuais." . $unidade->id) }}</span>
                            @endif
                        </div>

                        <div class="form-group">
                            <label for="date-current-{{ $unidade->id }}">Data de aquisição</label>
                            <input type="date"
                                   id="date-current-{{ $unidade->id }}"
                                   name="data_aquisicao_atuais[{{ $unidade->id }}]"
                                   class="form-control"
                                   max="{{ date('Y-m-d') }}"
                                   value="{{ old('data_aquisicao_atuais.' . $unidade->id, $unidade->data_aquisicao ? $unidade->data_aquisicao->format('Y-m-d') : '') }}">
                            @if($errors->has("data_aquisicao_atuais.".$unidade->id))
                                <span class="text-danger">{{ $errors->first("data_aquisicao_atuais.".$unidade->id) }}</span>
                            @endif
                        </div>
                    </div>
                </div>
            </section>
        @endforeach

        @if($novasUnidadesQtd > 0)
            <h2 class="lia-admin-unit-section-title">Novas unidades (+{{ $novasUnidadesQtd }})</h2>
            <p class="lia-admin-equipment-intro">Insere os códigos e os dados das novas unidades.</p>

            @for ($i = 0; $i < $novasUnidadesQtd; $i++)
                <section class="card lia-admin-equipment-form-card lia-admin-unit-entry">
                    <div class="card-body">
                        <h3>Unidade {{ $unidadesAtuais->count() + $i + 1 }} (nova)</h3>
                        <div class="lia-admin-unit-fields">
                            <div class="form-group">
                                <label for="lia-new-{{ $i }}">Código LIA</label>
                                <input type="text"
                                       id="lia-new-{{ $i }}"
                                       name="novos_lias[]"
                                       class="form-control"
                                       value="{{ old('novos_lias.'.$i) }}"
                                       placeholder="Introduza o novo código LIA"
                                       required>
                                @if($errors->has("novos_lias.".$i))
                                    <span class="text-danger">{{ $errors->first("novos_lias.".$i) }}</span>
                                @endif
                            </div>

                            <div class="form-group">
                                <label for="ipvc-new-{{ $i }}">Referência IPVC</label>
                                <input type="text"
                                       id="ipvc-new-{{ $i }}"
                                       name="ipvc_ref_novas[]"
                                       class="form-control"
                                       value="{{ old('ipvc_ref_novas.' . $i) }}"
                                       placeholder="Introduza a referência IPVC">
                                @if($errors->has("ipvc_ref_novas." . $i))
                                    <span class="text-danger">{{ $errors->first("ipvc_ref_novas." . $i) }}</span>
                                @endif
                            </div>

                            <div class="form-group">
                                <label for="serial-new-{{ $i }}">Número de série</label>
                                <input type="text"
                                       id="serial-new-{{ $i }}"
                                       name="serial_number_novas[]"
                                       class="form-control"
                                       value="{{ old('serial_number_novas.' . $i) }}"
                                       placeholder="Introduza o número de série">
                                @if($errors->has("serial_number_novas." . $i))
                                    <span class="text-danger">{{ $errors->first("serial_number_novas." . $i) }}</span>
                                @endif
                            </div>

                            <div class="form-group">
                                <label for="date-new-{{ $i }}">Data de aquisição</label>
                                <input type="date"
                                       id="date-new-{{ $i }}"
                                       name="data_aquisicao_novas[]"
                                       class="form-control"
                                       max="{{ date('Y-m-d') }}"
                                       value="{{ old('data_aquisicao_novas.'.$i) }}">
                                @if($errors->has("data_aquisicao_novas.".$i))
                                    <span class="text-danger">{{ $errors->first("data_aquisicao_novas.".$i) }}</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </section>
            @endfor
        @endif

        <div class="lia-admin-equipment-actions">
            <button type="button" onclick="window.history.back();" class="btn lia-btn-neutro">Voltar</button>
            <button type="submit" class="btn lia-btn-principal">Finalizar e guardar</button>
        </div>
    </form>
</div>

@if($errors->any())
    <script>
        window.addEventListener('load', function() {
            setTimeout(function() {
                Swal.fire({
                    icon: 'error',
                    title: 'Erro de validação',
                    text: @json($errors->first())
                });
            }, 100);
        });
    </script>
@endif
@endsection
