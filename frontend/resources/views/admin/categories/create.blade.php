@extends('adminlte::page')

@section('title', 'Nova Categoria')

@section('content')
<br>
<form action="{{ route('category.store') }}" enctype="multipart/form-data" method="post">
    @csrf
    @method('POST')

    <div class="form-group">
        <label for="description">Descrição</label>
        <input class="form-control" type="text" name="description" id="description" value="{{ old('description') }}">
        <span style="color:red">{{ $errors->first('description') }}</span>
    </div>
    <div class="form-group">
        <label for="">Imagem para categoria</label>
        <input type="file" class="form-control-file" name="image" id="image" accept=".jpg,.jpeg,.png,.webp">
        <span style="color:red">{{ $errors->first('image') }}</span>
    </div>
    <button type="submit" class="btn btn-success" style="width: 140px;">Criar categoria</button>
</form>
@endsection