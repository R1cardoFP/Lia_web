@extends('index')

@section('content')
<link href="{{ url('/css/custom.css') }}" rel="stylesheet">
<div class="page-title">
    <nav class="breadcrumbs">
        <div class="container d-flex justify-content-between align-items-center">
            <ol class="d-flex mb-0">
                <li><a href="{{ url('/') }}"><i class="bi bi-house"></i></a></li>
                <li><a class="current" href="#">Iniciar Reserva de Equipamentos</a></li>
            </ol>
        </div>
        <div class="container d-flex justify-content-end align-items-center">
            <a href="{{ route('download.pdf') }}">
                <button class="btn btn-info">PDF <i class="bi bi-download"></i></button>
            </a>
        </div>
    </nav>
</div>
<br>
<div class="card card-dark card-outline">
    <form action="{{ route('reserve.create') }}" method="post">
        @csrf
        @method('POST')
        <div class="card-body">
            <div class="form-group">
                <label for="startDate">Data de Início</label>
                <input name="start_date" id="start_date" type="date" class="form-control" value="{{ old('start_date') }}">
                @error('start_date')
                <span style="color:red" class="error">{{ $message }}</span>
                @enderror
            </div>
            <div class="form-group">
                <label for="endDate">Data de Fim</label>
                <input name="end_date" id="end_date" type="date" class="form-control" value="{{ old('end_date') }}">
                @error('end_date')
                <span style="color:red" class="error">{{ $message }}</span>
                @enderror
            </div>
            <div class="form-group">
                <label for="description">Motivo de Requisição</label>
                <input name="description" type="text" class="form-control" id="reason">
                @error('description')
                <span style="color:red" class="error">{{ $message }}</span>
                @enderror
            </div>
            <div class="form-group">
                <label for="ciclica_id">Reserva Cíclica</label>
                <select class="form-control" name="ciclica_id" id="ciclica">
                    @foreach ($ciclica as $ciclica)
                    <option value="{{ $ciclica->id }}">{{ $ciclica->dia_semana }}</option>
                    @endforeach
                </select>
                @error('ciclica_id')
                <span style="color:red" class="error">{{ $message }}</span>
                @enderror
            </div>
            <div class="form-group">
                <label for="cost_center_id">Centro de Custos</label>
                <select class="form-control" name="cost_center_id" id="cost_center">
                    @foreach ($costCenters as $costCenter)
                         <option value="{{ $costCenter->id }}" {{ $costCenter->id == 1 ? 'selected' : '' }}>
                            {{ $costCenter->name }}
                        </option>
                    @endforeach
                </select>
                @error('cost_center')
                <span class="error">{{ $message }}</span>
                @enderror
            </div>
        </div>
        <div class="card-footer">
            <button type="submit" class="btn btn-outline-dark mt-auto" id="start-reservation" style="width: 140px;">Iniciar Reserva</button>
        </div>
    </form>
</div>

<script>
    start_date.min = new Date().toISOString().split("T")[0];
    end_date.min = new Date().toISOString().split("T")[0];

    $(document).ready(function() {
        $('[data-toggle="popover"]').popover();
    });
</script>
@endsection