@extends('layouts.app')

@section('title', 'Antrean Verifikasi Data')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Antrean Verifikasi Data (Pending Verification)</h1>
        <p class="text-sm text-slate-500">Verifikator memeriksa pengajuan data baru atau usulan revisi. Penolakan wajib disertai alasan.</p>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-100 text-xs uppercase text-slate-700">
                <tr>
                    <th class="px-4 py-3">Data &amp; Sumber</th>
                    <th class="px-4 py-3">Versi &amp; Tipe</th>
                    <th class="px-4 py-3 text-right">Nilai Lama</th>
                    <th class="px-4 py-3 text-right">Nilai Diajukan</th>
                    <th class="px-4 py-3">Pengaju</th>
                    <th class="px-4 py-3">Aksi Verifikasi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @forelse($pendingVersions as $v)
                @php $r = $v->tradeRecord; @endphp
                <tr>
                    <td class="px-4 py-3">
                        <div class="font-semibold">{{ $r->reporterCountry->name }} &rarr; {{ $r->partnerCountry->name }}</div>
                        <div class="text-xs text-slate-500">HS {{ $r->product->hs_code }} &middot; {{ $r->year }} &middot; {{ $r->trade_type }} &middot; {{ $r->dataSource->name }}</div>
                        @if($v->submission_note)
                            <div class="text-xs text-slate-600 mt-1">Catatan: {{ $v->submission_note }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-xs font-semibold">v{{ $v->version_number }} ({{ $v->change_type }})</span>
                    </td>
                    <td class="px-4 py-3 text-right text-slate-500">
                        {{ $r->currentApprovedVersion ? '$' . number_format((float) $r->currentApprovedVersion->value_usd, 2) : '-' }}
                    </td>
                    <td class="px-4 py-3 text-right font-bold text-slate-900">
                        ${{ number_format((float) $v->value_usd, 2) }}
                    </td>
                    <td class="px-4 py-3 text-xs">
                        {{ $v->submitter?->name }}<br>
                        <span class="text-slate-400">{{ $v->created_at?->format('d M Y H:i') }}</span>
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex flex-col gap-2">
                            <form method="POST" action="{{ route('verifications.approve', $v->id) }}">
                                @csrf
                                <button type="submit" class="w-full px-3 py-1.5 rounded bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold">
                                    Setujui &amp; Publikasikan
                                </button>
                            </form>
                            <form method="POST" action="{{ route('verifications.reject', $v->id) }}" class="flex gap-1">
                                @csrf
                                <input type="text" name="rejection_reason" required placeholder="Alasan penolakan..." class="rounded border border-slate-300 px-2 py-1 text-xs flex-1">
                                <button type="submit" class="px-3 py-1 rounded bg-rose-600 hover:bg-rose-500 text-white text-xs font-semibold">
                                    Tolak
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-4 py-8 text-center text-slate-500">Tidak ada data yang menunggu verifikasi.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $pendingVersions->links() }}</div>
</div>
@endsection
