@extends('index')

@section('title', $category->description . ' · LIA Reservas')

@section('pagina')
@include('user.itens.faixa')
@include('user.partials.catalog-lista', ['kit' => false, 'modo' => 'indisponivel'])
@endsection
