@extends('layouts.app')

@section('title', 'Masuk - Sistem Data Perdagangan Internasional')

@section('content')
<div class="max-w-md mx-auto mt-10 bg-white rounded-xl shadow-sm border border-slate-200 p-6">
    <div class="mb-6 text-center">
        <h1 class="text-xl font-bold text-slate-900">TradeGov ID</h1>
        <p class="text-sm text-slate-500 mt-1">Sistem Informasi Data Perdagangan Internasional</p>
    </div>

    <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="block text-sm font-medium text-slate-700 mb-1">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>
        <div>
            <label for="password" class="block text-sm font-medium text-slate-700 mb-1">Password</label>
            <input id="password" name="password" type="password" required
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>
        <button type="submit" class="w-full rounded-lg bg-slate-900 hover:bg-slate-800 text-white py-2.5 text-sm font-semibold">
            Masuk
        </button>
    </form>

    <div class="mt-6 pt-5 border-t border-slate-200">
        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Akun Simulasi (Password: password)</p>
        <div class="grid grid-cols-1 gap-2">
            @foreach($demoUsers as $u)
                <button type="button"
                    onclick="document.getElementById('email').value='{{ $u->email }}'; document.getElementById('password').value='password';"
                    class="flex items-center justify-between text-left px-3 py-2 rounded-lg border border-slate-200 hover:bg-slate-50 text-xs">
                    <span class="font-medium text-slate-800">{{ $u->name }} ({{ $u->email }})</span>
                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 uppercase font-semibold">{{ $u->role }}</span>
                </button>
            @endforeach
        </div>
    </div>
</div>
@endsection
