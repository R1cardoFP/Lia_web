@extends('index')

@section('title', 'Kits · LIA Reservas')

@section('pagina')
@include('user.kits.faixa')
@include('user.partials.catalog-lista', ['itens' => $kits, 'kit' => true, 'category' => null, 'modo' => 'indisponivel'])
@endsection
