@extends('layouts.guest')

@section('title', 'نسيت كلمة السر')
@section('heading', 'اكتب بريدك ونرسل لك رابط تعيين كلمة سر جديدة')

@section('switch')
    <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 text-lg font-semibold text-primary-ink hover:underline underline-offset-4">
        <x-public.icon name="login" class="h-5 w-5" />
        تذكرتها؟ سجّل دخولك
    </a>
@endsection

@section('content')
@php
    $input = 'block h-12 w-full rounded-xl border bg-gray-50 px-4 text-[15px] text-gray-900 placeholder:text-gray-400 transition focus:bg-white focus:outline-none focus:ring-4 focus:ring-primary/10 focus:ring-offset-0';
    $ok = 'border-gray-200 focus:border-primary';
    $bad = 'border-red-400 focus:border-red-500';
    $label = 'mb-2 flex items-center gap-2 text-sm font-medium text-gray-700';
@endphp

@if (session('status'))
    <p class="mb-5 rounded-xl bg-green-50 px-4 py-3 text-sm leading-relaxed text-green-800 ring-1 ring-green-200" role="status">{{ session('status') }}</p>
@endif

<form method="POST" action="{{ route('password.email') }}" class="space-y-5">
    @csrf

    <div>
        <label for="email" class="{{ $label }}"><x-public.icon name="mail" class="h-4 w-4 text-gray-400" /> البريد الإلكتروني</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="example@email.com" dir="ltr"
               class="{{ $input }} text-left @error('email') {{ $bad }} @else {{ $ok }} @enderror"
               autocomplete="email" inputmode="email" required autofocus
               @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
        @error('email') <p id="email-error" class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
    </div>

    <button type="submit"
            class="w-full rounded-xl bg-primary py-3.5 text-[1.1875rem] font-bold text-white shadow-sm transition-colors hover:bg-primary-hover">
        أرسل رابط التعيين
    </button>
</form>
@endsection
