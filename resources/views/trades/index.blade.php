@extends('layouts.app')

@section('title', 'Data Perdagangan Internasional')

@section('content')
<div class="flex flex-wrap items-center justify-between gap-4 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Data Perdagangan Internasional</h1>
        <p class="text-sm text-slate-500">
            @if(auth()->user()->isViewer())
                Menampilkan data resmi yang telah dipublikasikan (Approved).
            @else
                Kelola data perdagangan, pantau status verifikasi, dan telusuri riwayat versi.
            @endif
        </p>
    </div>
    @if(auth()->user()->isOperator())
    <div class="flex gap-2">
        <a href="{{ route('trades.create') }}" class="px-4 py-2 rounded-lg bg-slate-900 text-white text-sm font-medium hover:bg-slate-800">+ Input Manual</a>
        <a href="{{ route('trades.import') }}" class="px-4 py-2 rounded-lg bg-amber-500 text-slate-900 text-sm font-medium hover:bg-amber-400">Upload CSV/XLSX</a>
    </div>
    @endif
</div>

<!-- Filter & Search -->
<form method="GET" action="{{ route('trades.index') }}" class="bg-white rounded-xl border border-slate-200 p-4 mb-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari negara / HS Code / sumber..."
        class="rounded-lg border border-slate-300 px-3 py-2 text-sm lg:col-span-2">

    <select name="year" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <option value="">Semua Tahun</option>
        @foreach($years as $y)
            <option value="{{ $y }}" @selected(request('year') == $y)>{{ $y }}</option>
        @endforeach
    </select>

    <select name="partner_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <option value="">Semua Mitra</option>
        @foreach($countries as $c)
            <option value="{{ $c->id }}" @selected(request('partner_id') == $c->id)>{{ $c->name }}</option>
        @endforeach
    </select>

    <select name="trade_type" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <option value="">Semua Jenis</option>
        <option value="Export" @selected(request('trade_type') === 'Export')>Export</option>
        <option value="Import" @selected(request('trade_type') === 'Import')>Import</option>
    </select>

    <div class="flex gap-2">
        <button type="submit" class="flex-1 rounded-lg bg-slate-900 text-white px-3 py-2 text-sm font-medium">Filter</button>
        <a href="{{ route('trades.index') }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-600">Reset</a>
    </div>
</form>

<!-- Table -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
    <table class="w-full text-sm text-left">
        <thead class="bg-slate-100 text-slate-700 text-xs uppercase">
            <tr>
                <th class="px-4 py-3"><a href="{{ route('trades.index', array_merge(request()->all(), ['sort' => 'id', 'dir' => request('dir') === 'asc' ? 'desc' : 'asc'])) }}">ID</a></th>
                <th class="px-4 py-3">Reporter</th>
                <th class="px-4 py-3">Partner</th>
                <th class="px-4 py-3">HS Code</th>
                <th class="px-4 py-3"><a href="{{ route('trades.index', array_merge(request()->all(), ['sort' => 'year', 'dir' => request('dir') === 'asc' ? 'desc' : 'asc'])) }}">Tahun</a></th>
                <th class="px-4 py-3">Jenis</th>
                <th class="px-4 py-3 text-right">Nilai Terpublikasi (USD)</th>
                <th class="px-4 py-3">Sumber</th>
                <th class="px-4 py-3">Status Versi Terbaru</th>
                <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-200">
            @forelse($records as $r)
                @php
                    $published = $r->currentApprovedVersion;
                    $latest = $r->latestVersion;
                @endphp
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3 font-mono text-xs">#{{ $r->id }}</td>
                    <td class="px-4 py-3">{{ $r->reporterCountry->name }}</td>
                    <td class="px-4 py-3 font-medium">{{ $r->partnerCountry->name }}</td>
                    <td class="px-4 py-3">{{ $r->product->hs_code }} <span class="text-xs text-slate-400">({{ \Illuminate\Support\Str::limit($r->product->name, 20) }})</span></td>
                    <td class="px-4 py-3">{{ $r->year }}</td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-0.5 rounded text-xs font-medium {{ $r->trade_type === 'Export' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                            {{ $r->trade_type }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-right font-semibold">
                        {{ $published ? '$' . number_format((float) $published->value_usd, 2) : '-' }}
                    </td>
                    <td class="px-4 py-3">{{ $r->dataSource->name }}</td>
                    <td class="px-4 py-3">
                        @if($latest)
                            <span class="px-2 py-0.5 rounded text-xs font-semibold
                                {{ $latest->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($latest->status === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') }}">
                                v{{ $latest->version_number }} &middot; {{ strtoupper($latest->status) }}
                            </span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-right">
                        <a href="{{ route('trades.show', $r->id) }}" class="text-blue-600 hover:underline font-medium">Detail &amp; Riwayat</a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="px-4 py-8 text-center text-slate-500">Tidak ada data perdagangan yang sesuai filter.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">
    {{ $records->links() }}
</div>
@endsection
