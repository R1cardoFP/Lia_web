@extends('adminlte::page')

@section('title', 'Atribuir posto')

@section('content')
<div class="lia-admin-space-form-page lia-admin-space-assignment-page">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li><a href="{{ route('space.index') }}">Espaço LIA</a></li>
        <li aria-current="page">Atribuir posto</li>
    </ol>
    <header class="lia-admin-equipment-heading lia-admin-space-form-heading">
        <h1>Atribuir posto {{ $space->space_code }}</h1>
    </header>

    <form id="confirmForm" action="{{ route('lia.space.reserve', ['id' => $space->id]) }}" method="POST" class="lia-admin-space-form lia-admin-space-assignment-form">
        @csrf
        @method('POST')

        <section class="card lia-admin-equipment-form-card">
            <div class="card-body">
                <div class="lia-admin-space-assignment-fields">
                    <div class="form-group lia-admin-space-user-field">
                        <label for="occupant_id">Utilizador do posto</label>
                        <select class="form-control" id="occupant_id" name="occupant_id">
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" {{ old('occupant_id') == $user->id ? 'selected' : '' }}>{{ $user->email }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="start_date">Data de início</label>
                        <input id="start_date" name="start_date" type="datetime-local" class="form-control" value="{{ old('start_date', $start_date) }}">
                        @error('start_date')
                            <span class="text-danger error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-group">
                        <label for="end_date">Data de fim</label>
                        <input id="end_date" name="end_date" type="datetime-local" class="form-control" value="{{ old('end_date', $end_date) }}">
                        @error('end_date')
                            <span class="text-danger error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-group lia-admin-space-reason-field">
                        <label for="description">Motivo</label>
                        <input id="description" name="description" type="text" class="form-control" value="{{ old('description', $description) }}">
                        @error('description')
                            <span class="text-danger error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-group lia-admin-space-cost-center-field">
                        <label for="cost_center_id">Centro de custos</label>
                        <select class="form-control" id="cost_center_id" name="cost_center_id">
                            @foreach ($costCenters as $costCenter)
                                <option value="{{ $costCenter->id }}" {{ old('cost_center_id') == $costCenter->id ? 'selected' : '' }}>{{ $costCenter->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="lia-admin-space-form-actions">
                    <button type="button" class="btn lia-btn-principal" onclick="confirmReservation()">Atribuir posto</button>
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
            title: 'Concluir atribuição',
            text: 'Tem a certeza que deseja atribuir este posto?',
            showCancelButton: true,
            confirmButtonText: 'Sim, atribuir',
            cancelButtonText: 'Não'
        }).then(function (result) {
            if (result.value) {
                document.getElementById('confirmForm').submit();
            }
        });
    }
</script>
@endsection
