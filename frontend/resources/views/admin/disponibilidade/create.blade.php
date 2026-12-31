@extends('adminlte::page')

@section('title', 'Criar horário')

@section('content')
<main class="lia-admin-schedule-form-page">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('disponibilidade.info') }}">Horários do técnico</a></li>
        <li aria-current="page">Criar horário</li>
    </ol>

    <header class="lia-admin-page-heading">
        <h1>Criar horário</h1>
    </header>

    <form action="{{ route('disponibilidade.store') }}" method="POST" class="lia-admin-schedule-form">
        @csrf
        @method('POST')

        <fieldset class="lia-admin-schedule-types">
            <legend>Tipo de horário</legend>
            <label>
                <input type="radio" name="tipo" value="unico" {{ old('tipo', 'unico') === 'unico' ? 'checked' : '' }}>
                <span>Data única</span>
            </label>
            <label>
                <input type="radio" name="tipo" value="recorrente" {{ old('tipo') === 'recorrente' ? 'checked' : '' }}>
                <span>Repetir todas as semanas</span>
            </label>
            <label>
                <input type="radio" name="tipo" value="entredatas" {{ old('tipo') === 'entredatas' ? 'checked' : '' }}>
                <span>Entre duas datas</span>
            </label>
            @error('tipo')
                <span class="text-danger">{{ $message }}</span>
            @enderror
        </fieldset>

        <div id="unico" class="lia-admin-schedule-type-fields">
            <div class="form-group">
                <label for="data">Data</label>
                <input id="data" type="date" name="data" class="form-control" value="{{ old('data') }}">
                @error('data')
                    <span class="text-danger">{{ $message }}</span>
                @enderror
            </div>
        </div>

        <div id="recorrente" class="lia-admin-schedule-type-fields" hidden>
            <div class="form-group">
                <label for="dia_semana">Dia da semana</label>
                <select id="dia_semana" name="dia_semana" class="form-control">
                    <option value="1" {{ old('dia_semana') === '1' ? 'selected' : '' }}>Segunda-feira</option>
                    <option value="2" {{ old('dia_semana') === '2' ? 'selected' : '' }}>Terça-feira</option>
                    <option value="3" {{ old('dia_semana') === '3' ? 'selected' : '' }}>Quarta-feira</option>
                    <option value="4" {{ old('dia_semana') === '4' ? 'selected' : '' }}>Quinta-feira</option>
                    <option value="5" {{ old('dia_semana') === '5' ? 'selected' : '' }}>Sexta-feira</option>
                    <option value="6" {{ old('dia_semana') === '6' ? 'selected' : '' }}>Sábado</option>
                    <option value="0" {{ old('dia_semana') === '0' ? 'selected' : '' }}>Domingo</option>
                </select>
                @error('dia_semana')
                    <span class="text-danger">{{ $message }}</span>
                @enderror
            </div>
            <div class="form-group">
                <label for="semanas">Número de semanas</label>
                <input id="semanas" type="number" name="semanas" class="form-control" value="{{ old('semanas') }}">
                @error('semanas')
                    <span class="text-danger">{{ $message }}</span>
                @enderror
            </div>
        </div>

        <div id="entredatas" class="lia-admin-schedule-type-fields" hidden>
            <div class="form-group">
                <label for="data_inicio">Data de início</label>
                <input id="data_inicio" type="date" name="data_inicio" class="form-control" value="{{ old('data_inicio') }}">
                @error('data_inicio')
                    <span class="text-danger">{{ $message }}</span>
                @enderror
            </div>
            <div class="form-group">
                <label for="data_fim">Data de fim</label>
                <input id="data_fim" type="date" name="data_fim" class="form-control" value="{{ old('data_fim') }}">
                @error('data_fim')
                    <span class="text-danger">{{ $message }}</span>
                @enderror
            </div>
        </div>

        <div class="form-group">
            <label for="descricao">Horas</label>
            <input id="descricao" type="text" name="descricao" class="form-control" value="{{ old('descricao') }}">
            @error('descricao')
                <span class="text-danger">{{ $message }}</span>
            @enderror
        </div>

        <div class="lia-admin-schedule-form-actions">
            <button type="submit" class="btn lia-btn-principal">Criar horário</button>
            <a href="{{ route('disponibilidade.info') }}" class="btn lia-btn-neutro">Cancelar</a>
        </div>
    </form>
</main>
@endsection

@section('js')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var typeInputs = Array.prototype.slice.call(document.querySelectorAll('input[name="tipo"]'));
        var typeFields = {
            unico: document.getElementById('unico'),
            recorrente: document.getElementById('recorrente'),
            entredatas: document.getElementById('entredatas')
        };

        function updateTypeFields() {
            var selected = typeInputs.find(function (input) { return input.checked; });
            Object.keys(typeFields).forEach(function (type) {
                typeFields[type].hidden = !selected || selected.value !== type;
            });
        }

        typeInputs.forEach(function (input) {
            input.addEventListener('change', updateTypeFields);
        });
        updateTypeFields();
    });
</script>
@endsection
