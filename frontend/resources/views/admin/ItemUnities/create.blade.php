@extends('adminlte::page')

@section('title', 'Unidades do equipamento')

@section('content')
<div class="lia-admin-equipment lia-admin-equipment-form-page">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('itens.index') }}">Equipamentos</a></li>
        <li><a href="{{ route('itens.create') }}">Criar equipamento</a></li>
        <li aria-current="page">Unidades</li>
    </ol>

    <header class="lia-admin-equipment-heading lia-admin-equipment-form-heading">
        <h1>Unidades do equipamento</h1>
        <p>Passo 2 de 2</p>
    </header>

    <p class="lia-admin-equipment-intro">
        Códigos LIA para as {{ $quantity }} unidades de "{{ $item_nome }}"
    </p>

    <form action="{{ route('itens.storeUnities') }}" method="POST">
        @csrf

        @if($errors->has('inventory'))
            <div class="alert alert-danger">{{ $errors->first('inventory') }}</div>
        @endif
        @if($errors->has('lia_codes'))
            <div class="alert alert-danger">{{ $errors->first('lia_codes') }}</div>
        @endif

        @for ($i = 1; $i <= $quantity; $i++)
            <section class="card lia-admin-equipment-form-card lia-admin-unit-entry">
                <div class="card-body">
                    <h2>Unidade {{ $i }}</h2>
                    <div class="lia-admin-unit-fields">
                        <div class="form-group">
                            <label for="lia-code-{{ $i }}">Código LIA</label>
                            <input type="text" id="lia-code-{{ $i }}" name="lia_codes[]" class="form-control" value="{{ old('lia_codes.'.($i-1)) }}">
                            @if($errors->has("lia_codes.".($i-1)))
                                <span class="text-danger">{{ $errors->first("lia_codes.".($i-1)) }}</span>
                            @endif
                        </div>

                        <div class="form-group">
                            <label for="ipvc-ref-{{ $i }}">Referência IPVC</label>
                            <input type="text" id="ipvc-ref-{{ $i }}" name="ipvc_ref[]" class="form-control" value="{{ old('ipvc_ref.'.($i-1)) }}">
                            @if($errors->has("ipvc_ref.".($i-1)))
                                <span class="text-danger">{{ $errors->first("ipvc_ref.".($i-1)) }}</span>
                            @endif
                        </div>

                        <div class="form-group">
                            <label for="serial-number-{{ $i }}">Número de série</label>
                            <input type="text" id="serial-number-{{ $i }}" name="serial_number[]" class="form-control" value="{{ old('serial_number.'.($i-1)) }}">
                            @if($errors->has("serial_number.".($i-1)))
                                <span class="text-danger">{{ $errors->first("serial_number.".($i-1)) }}</span>
                            @endif
                        </div>

                        <div class="form-group">
                            <label for="acquisition-date-{{ $i }}">Data de aquisição</label>
                            <input type="date"
                                   id="acquisition-date-{{ $i }}"
                                   name="data_aquisicao[]"
                                   class="form-control"
                                   value="{{ old('data_aquisicao.'.($i-1)) }}"
                                   max="{{ date('Y-m-d') }}">
                            @if($errors->has("data_aquisicao.".($i-1)))
                                <span class="text-danger">{{ $errors->first("data_aquisicao.".($i-1)) }}</span>
                            @endif
                        </div>
                    </div>
                </div>
            </section>
        @endfor

        <div class="lia-admin-equipment-actions">
            <button type="button" onclick="window.history.back();" class="btn lia-btn-neutro">Voltar</button>
            <button type="submit" class="btn lia-btn-principal">Criar equipamento</button>
        </div>
    </form>
</div>
@endsection
