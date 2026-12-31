@extends('adminlte::page')

@section('title', 'Kits')

@section('content')
    @include('admin.kitUnities._listing')
@endsection

@section('js')
    @include('admin.kitUnities._listing-script')
@endsection
