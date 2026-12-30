@extends('adminlte::page')

@section('title', 'Equipamentos')

@section('content')
    @include('admin.ItemUnities._listing')
@endsection

@section('js')
    @include('admin.ItemUnities._listing-script')
@endsection
