@extends('adminlte::page')

@section('title', 'Editar atribuição')

@section('content')
<div class="lia-admin-space-form-page lia-admin-space-assignment-page">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('space.index') }}">Espaço LIA</a></li>
        <li aria-current="page">Editar atribuição</li>
    </ol>
    <header class="lia-admin-equipment-heading lia-admin-space-form-heading">
        <h1>Editar atribuição do posto {{ $space->space_code }}</h1>
    </header>

    <form id="confirmForm" action="{{ route('lia_space.load', $space->space_code) }}" method="POST" class="lia-admin-space-form lia-admin-space-assignment-form">
        @csrf
        @method('PUT')

        <section class="card lia-admin-equipment-form-card">
            <div class="card-body">
                <div class="lia-admin-space-assignment-fields lia-admin-space-load-fields">
                    <div class="form-group lia-admin-space-user-field">
                        <label for="occupant_id">Email do posto</label>
                        <select class="form-control" id="occupant_id" name="occupant_id">
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" @if(old('occupant_id', $space->occupant_id) == $user->id) selected @endif>
                                    {{ $user->email }}
                                </option>
                            @endforeach
                        </select>
                        @error('occupant_id')
                            <span class="text-danger error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-group">
                        <label for="start_date">Data de início</label>
                        <input id="start_date" name="start_date" type="datetime-local" class="form-control" value="{{ old('start_date', $space->start_date) }}">
                        @error('start_date')
                            <span class="text-danger error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-group">
                        <label for="end_date">Data de fim</label>
                        <input id="end_date" name="end_date" type="datetime-local" class="form-control" value="{{ old('end_date', $space->end_date) }}">
                        @error('end_date')
                            <span class="text-danger error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-group lia-admin-space-reason-field">
                        <label for="description">Motivo da reserva</label>
                        <input id="description" name="description" type="text" class="form-control" value="{{ old('description', $space->description) }}">
                        @if($errors->has('description'))
                            <span class="text-danger">{{ $errors->first('description') }}</span>
                        @endif
                    </div>
                </div>
                <div class="lia-admin-space-form-actions">
                    <button type="button" class="btn lia-btn-principal" onclick="confirmReservation()">Guardar</button>
                </div>
            </div>
        </section>
    </form>
</div>
@endsection

@section('js')
<script>
    function confirmReservation() {
        Swal.fire({
            title: 'Guardar atribuição',
            text: 'Tem a certeza que deseja guardar as alterações?',
            showCancelButton: true,
            confirmButtonText: 'Guardar',
            cancelButtonText: 'Cancelar'
        }).then(function (result) {
            if (result.value) {
                document.getElementById('confirmForm').submit();
            }
        });
    }
</script>
@endsection
