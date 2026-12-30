@extends('layouts.app')

@section('title', 'Detail & Riwayat Data #' . $trade->id)

@section('content')
<div class="space-y-6">
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="text-xs text-slate-500 uppercase font-semibold">Trade Record #{{ $trade->id }}</div>
            <h1 class="text-2xl font-bold text-slate-900 mt-1">
                {{ $trade->reporterCountry->name }} &rarr; {{ $trade->partnerCountry->name }}
                ({{ $trade->year }} &middot; {{ $trade->trade_type }})
            </h1>
            <p class="text-sm text-slate-600 mt-1">
                Produk: <strong>HS {{ $trade->product->hs_code }}</strong> &mdash; {{ $trade->product->name }} |
                Sumber: <strong>{{ $trade->dataSource->name }}</strong>
            </p>
        </div>
        <div class="text-right">
            <div class="text-xs text-slate-500 uppercase">Nilai Terpublikasi Saat Ini</div>
            <div class="text-2xl font-bold text-emerald-700">
                {{ $trade->currentApprovedVersion ? '$' . number_format((float) $trade->currentApprovedVersion->value_usd, 2) : 'Belum Dipublikasikan' }}
            </div>
            @if($trade->currentApprovedVersion)
                <div class="text-xs text-slate-500">Versi Resmi: v{{ $trade->currentApprovedVersion->version_number }}</div>
            @endif
        </div>
    </div>

    @if(auth()->user()->isOperator())
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h2 class="text-base font-bold text-slate-900 mb-1">Ajukan Revisi Nilai (Tanpa Menghapus Versi Lama)</h2>
        <p class="text-xs text-slate-500 mb-4">Revisi tidak akan menggantikan data terpublikasi sebelum disetujui Verifikator. Dilindungi <em>optimistic locking</em> (lock_version = {{ $trade->lock_version }}).</p>
        <form method="POST" action="{{ route('trades.revise', $trade->id) }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            @csrf
            <input type="hidden" name="lock_version" value="{{ $trade->lock_version }}">
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Nilai Baru (USD)</label>
                <input type="number" step="0.01" min="0.01" name="value_usd" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Alasan / Catatan Revisi</label>
                <input type="text" name="submission_note" placeholder="Pembaruan laporan..." class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full rounded-lg bg-slate-900 text-white py-2 text-sm font-semibold hover:bg-slate-800">Ajukan Revisi</button>
            </div>
        </form>
    </div>
    @endif

    <!-- Riwayat Versi -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h2 class="text-base font-bold text-slate-900 mb-3">Riwayat Versi Nilai</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-100 text-xs uppercase text-slate-600">
                    <tr>
                        <th class="px-3 py-2">Versi</th>
                        <th class="px-3 py-2">Tipe</th>
                        <th class="px-3 py-2 text-right">Nilai (USD)</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Diajukan Oleh</th>
                        <th class="px-3 py-2">Diverifikasi Oleh</th>
                        <th class="px-3 py-2">Catatan / Alasan Penolakan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @foreach($trade->versions as $v)
                    <tr>
                        <td class="px-3 py-2 font-mono font-semibold">v{{ $v->version_number }}</td>
                        <td class="px-3 py-2 capitalize">{{ $v->change_type }}</td>
                        <td class="px-3 py-2 text-right font-semibold">${{ number_format((float) $v->value_usd, 2) }}</td>
                        <td class="px-3 py-2">
                            <span class="px-2 py-0.5 rounded text-xs font-semibold uppercase
                                {{ $v->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($v->status === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') }}">
                                {{ $v->status }}
                            </span>
                        </td>
                        <td class="px-3 py-2 text-xs">{{ $v->submitter?->name }}<br><span class="text-slate-400">{{ $v->created_at?->format('d M Y H:i') }}</span></td>
                        <td class="px-3 py-2 text-xs">{{ $v->verifier?->name ?? '-' }}<br><span class="text-slate-400">{{ $v->verified_at?->format('d M Y H:i') }}</span></td>
                        <td class="px-3 py-2 text-xs">
                            {{ $v->submission_note }}
                            @if($v->rejection_reason)
                                <div class="text-rose-700 font-medium mt-1">Alasan tolak: {{ $v->rejection_reason }}</div>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Audit Log -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h2 class="text-base font-bold text-slate-900 mb-3">Audit Trail Aktivitas</h2>
        <div class="space-y-2 text-xs">
            @forelse($auditLogs as $log)
                <div class="flex items-start justify-between border-b border-slate-100 pb-2">
                    <div>
                        <span class="px-2 py-0.5 rounded bg-slate-100 font-mono font-semibold mr-2">{{ $log->action }}</span>
                        <span>{{ $log->description }}</span>
                        <span class="text-slate-400 ml-1">oleh {{ $log->user?->name ?? 'Sistem' }}</span>
                    </div>
                    <span class="text-slate-400 whitespace-nowrap ml-3">{{ $log->created_at?->format('d M Y H:i:s') }}</span>
                </div>
            @empty
                <p class="text-slate-500">Belum ada log aktivitas.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
