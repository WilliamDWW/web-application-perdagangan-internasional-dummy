@extends('layouts.app')

@section('title', 'Input Manual Data Perdagangan')

@section('content')
<div class="max-w-2xl mx-auto bg-white rounded-xl border border-slate-200 shadow-sm p-6">
    <h1 class="text-xl font-bold text-slate-900 mb-1">Input Manual Data Perdagangan</h1>
    <p class="text-sm text-slate-500 mb-5">Data baru akan masuk antrean <strong>Pending Verification</strong> sebelum dipublikasikan ke dashboard.</p>

    <form method="POST" action="{{ route('trades.store') }}" class="space-y-4">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Negara Reporter</label>
                <select name="reporter_country_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach($countries as $c)
                        <option value="{{ $c->id }}" @selected($c->name === 'Indonesia')>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Negara Partner</label>
                <select name="partner_country_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach($countries as $c)
                        <option value="{{ $c->id }}" @selected(old('partner_country_id') == $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Produk (HS Code)</label>
                <select name="product_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach($products as $p)
                        <option value="{{ $p->id }}" @selected(old('product_id') == $p->id)>{{ $p->hs_code }} - {{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Sumber Data</label>
                <select name="data_source_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach($sources as $s)
                        <option value="{{ $s->id }}" @selected(old('data_source_id') == $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Tahun</label>
                <input type="number" name="year" value="{{ old('year', 2024) }}" min="1990" max="2100" required
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Jenis Perdagangan</label>
                <select name="trade_type" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="Export" @selected(old('trade_type') === 'Export')>Export</option>
                    <option value="Import" @selected(old('trade_type') === 'Import')>Import</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Nilai (USD)</label>
                <input type="number" step="0.01" min="0.01" name="value_usd" value="{{ old('value_usd') }}" required
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Catatan Pengajuan (Opsional)</label>
            <input type="text" name="submission_note" value="{{ old('submission_note') }}" placeholder="Misal: Data laporan kuartal IV"
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div class="flex justify-end gap-2 pt-2">
            <a href="{{ route('trades.index') }}" class="px-4 py-2 rounded-lg border border-slate-300 text-sm">Batal</a>
            <button type="submit" class="px-5 py-2 rounded-lg bg-slate-900 text-white text-sm font-semibold hover:bg-slate-800">Ajukan Data</button>
        </div>
    </form>
</div>
@endsection
