@extends('adminlte::page')

@section('title', 'Editar horário')

@section('content')
<main class="lia-admin-schedule-form-page">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('disponibilidade.info') }}">Horários do técnico</a></li>
        <li aria-current="page">Editar</li>
    </ol>

    <header class="lia-admin-page-heading">
        <h1>Editar horário</h1>
    </header>

    <form action="{{ route('disponibilidade.update', $horario->id) }}" method="POST" class="lia-admin-schedule-form lia-admin-schedule-edit-form">
        @csrf
        @method('PUT')

        @if (!empty($horario->entredatas))
            <div class="form-group">
                <label for="schedule-date">Período</label>
                <input id="schedule-date" type="text" class="form-control"
                    value="{{ $horario->entredatas }}" readonly>
            </div>
        @else
            <div class="form-group">
                <label for="schedule-date">Data</label>
                <input id="schedule-date" type="date" class="form-control"
                    value="{{ $horario->data }}" readonly>
            </div>
        @endif

        <div class="form-group">
            <label for="descricao">Horas</label>
            <input id="descricao" type="text" name="descricao" class="form-control"
                value="{{ old('descricao', $horario->descricao) }}">
            @error('descricao')
                <span class="text-danger">{{ $message }}</span>
            @enderror
        </div>

        <div class="lia-admin-schedule-form-actions">
            <button type="submit" class="btn lia-btn-principal">Guardar</button>
            <a href="{{ route('disponibilidade.info') }}" class="btn lia-btn-neutro">Cancelar</a>
        </div>
    </form>
</main>
@endsection
