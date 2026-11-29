@extends('errors.layout')

@section('code', '419')
@section('title', 'انتهت صلاحية الصفحة')
@section('message', 'بقيت الصفحة مفتوحة طويلاً فانتهت جلستها. حدّث الصفحة ثم أعد المحاولة — لم يُحفظ الطلب الأخير.')

@section('actions')
    <a class="btn primary" href="{{ url()->previous() }}">رجوع وتحديث</a>
    <a class="btn ghost" href="{{ url('/login') }}">تسجيل الدخول</a>
@endsection
