@extends('layouts.app')

@section('title', 'Upload CSV / Excel')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h1 class="text-xl font-bold text-slate-900 mb-1">Upload File CSV / Excel (.xlsx)</h1>
        <p class="text-sm text-slate-500 mb-4">
            Sistem melakukan validasi struktur, deteksi duplikat (baik antar-baris maupun hash file SHA-256), dan menampilkan preview sebelum disimpan ke antrean verifikasi.
            Kolom wajib: <code class="bg-slate-100 px-1 rounded">reporter, partner, hs_code, year, trade_type, value_usd, source</code>.
        </p>

        <form method="POST" action="{{ route('trades.import.preview') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
            @csrf
            <input type="file" name="file" accept=".csv,.txt,.xlsx" required
                class="text-sm file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-slate-900 file:text-white hover:file:bg-slate-800">
            <button type="submit" class="px-5 py-2 rounded-lg bg-amber-500 text-slate-900 text-sm font-semibold hover:bg-amber-400">
                Validasi &amp; Preview File
            </button>
        </form>
    </div>

    @isset($preview)
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-4">
            <div>
                <h2 class="text-lg font-bold text-slate-900">Hasil Validasi: {{ $preview['filename'] }}</h2>
                <div class="flex flex-wrap gap-2 mt-2 text-xs font-semibold">
                    <span class="px-2.5 py-1 rounded bg-slate-100 text-slate-700">Total: {{ $preview['summary']['total'] }}</span>
                    <span class="px-2.5 py-1 rounded bg-emerald-100 text-emerald-800">Baru: {{ $preview['summary']['new'] }}</span>
                    <span class="px-2.5 py-1 rounded bg-blue-100 text-blue-800">Revisi: {{ $preview['summary']['revision'] }}</span>
                    <span class="px-2.5 py-1 rounded bg-amber-100 text-amber-800">Duplikat (Dilewati): {{ $preview['summary']['duplicate'] }}</span>
                    <span class="px-2.5 py-1 rounded bg-rose-100 text-rose-800">Error (Dilewati): {{ $preview['summary']['error'] }}</span>
                </div>
            </div>
            @if(($preview['summary']['new'] + $preview['summary']['revision']) > 0)
            <form method="POST" action="{{ route('trades.import.commit') }}">
                @csrf
                <button type="submit" class="px-5 py-2.5 rounded-lg bg-emerald-600 text-white text-sm font-semibold hover:bg-emerald-500">
                    Simpan Data Valid ke Antrean Verifikasi
                </button>
            </form>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-100 uppercase text-slate-600">
                    <tr>
                        <th class="px-3 py-2">Baris</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Data</th>
                        <th class="px-3 py-2">Keterangan Validasi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @foreach($preview['rows'] as $row)
                    <tr>
                        <td class="px-3 py-2">{{ $row['line'] }}</td>
                        <td class="px-3 py-2">
                            <span class="px-2 py-0.5 rounded font-semibold uppercase
                                {{ $row['status'] === 'new' ? 'bg-emerald-100 text-emerald-800' : ($row['status'] === 'revision' ? 'bg-blue-100 text-blue-800' : ($row['status'] === 'duplicate' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800')) }}">
                                {{ $row['status'] }}
                            </span>
                        </td>
                        <td class="px-3 py-2 font-mono">
                            {{ $row['raw']['reporterName'] }} &rarr; {{ $row['raw']['partnerName'] }} | HS {{ $row['raw']['hsCode'] }} | {{ $row['raw']['year'] }} {{ $row['raw']['tradeType'] }} | ${{ $row['raw']['valueRaw'] }} ({{ $row['raw']['sourceName'] }})
                        </td>
                        <td class="px-3 py-2">{{ $row['message'] }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endisset
</div>
@endsection
