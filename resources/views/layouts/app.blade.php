<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Sistem Data Perdagangan Internasional')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col">
    @auth
    <nav class="bg-slate-900 text-white shadow-md">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <div class="flex items-center gap-6">
                    <a href="{{ route('dashboard') }}" class="font-bold text-lg tracking-tight text-amber-400">
                        TradeGov ID
                    </a>
                    <div class="hidden md:flex items-center gap-2 text-sm">
                        <a href="{{ route('dashboard') }}" class="px-3 py-2 rounded-md {{ request()->routeIs('dashboard') ? 'bg-slate-800 text-white' : 'text-slate-300 hover:bg-slate-800' }}">
                            Dashboard
                        </a>
                        <a href="{{ route('trades.index') }}" class="px-3 py-2 rounded-md {{ request()->routeIs('trades.index', 'trades.show') ? 'bg-slate-800 text-white' : 'text-slate-300 hover:bg-slate-800' }}">
                            Data Perdagangan
                        </a>
                        @if(auth()->user()->isOperator())
                        <a href="{{ route('trades.create') }}" class="px-3 py-2 rounded-md {{ request()->routeIs('trades.create') ? 'bg-slate-800 text-white' : 'text-slate-300 hover:bg-slate-800' }}">
                            + Input Manual
                        </a>
                        <a href="{{ route('trades.import') }}" class="px-3 py-2 rounded-md {{ request()->routeIs('trades.import*') ? 'bg-slate-800 text-white' : 'text-slate-300 hover:bg-slate-800' }}">
                            Upload CSV/XLSX
                        </a>
                        @endif
                        @if(auth()->user()->isVerifikator())
                        <a href="{{ route('verifications.index') }}" class="px-3 py-2 rounded-md {{ request()->routeIs('verifications.*') ? 'bg-slate-800 text-white' : 'text-slate-300 hover:bg-slate-800' }}">
                            Verifikasi Data
                        </a>
                        @endif
                        <a href="{{ route('ai.index') }}" class="px-3 py-2 rounded-md {{ request()->routeIs('ai.*') ? 'bg-slate-800 text-white' : 'text-slate-300 hover:bg-slate-800' }}">
                            AI Assistant
                        </a>
                        <a href="{{ url('/api/trades') }}" target="_blank" class="px-3 py-2 rounded-md text-slate-300 hover:bg-slate-800">
                            REST API
                        </a>
                    </div>
                </div>
                <div class="flex items-center gap-3 text-sm">
                    <div class="text-right">
                        <div class="font-medium">{{ auth()->user()->name }}</div>
                        <div class="text-xs uppercase tracking-wider text-amber-400">{{ auth()->user()->role }}</div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="px-3 py-1.5 rounded bg-slate-700 hover:bg-slate-600 text-xs font-medium">
                            Keluar
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </nav>
    @endauth

    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6">
        @if(session('success'))
            <div class="mb-4 rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-emerald-800 text-sm">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div class="mb-4 rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-rose-800 text-sm">
                <ul class="list-disc list-inside space-y-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="border-t border-slate-200 bg-white py-3 text-center text-xs text-slate-500">
        Sistem Informasi Pengelolaan Data Perdagangan Internasional &mdash; Prototipe Fullstack Developer
    </footer>

    @stack('scripts')
</body>
</html>
