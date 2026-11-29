@extends('errors.layout')

@section('code', '503')
@section('title', 'نحدّث المنصة الآن')
@section('message', 'دقيقة أو اثنتان ونعود. أعمالك محفوظة كما هي.')

@section('actions')
    <a class="btn primary" href="{{ url()->current() }}">أعد المحاولة</a>
@endsection
