@extends('layouts.app')

@section('title', 'Dashboard Perdagangan Internasional')

@section('content')
<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Dashboard Perdagangan Internasional</h1>
        <p class="text-sm text-slate-500">Agregasi data terpublikasi (Approved) dengan deduplikasi sumber prioritas. Diperbarui: {{ $metrics['generated_at'] }}</p>
    </div>
</div>

<!-- KPI Summary Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
        <div class="text-xs font-semibold uppercase text-slate-500">Total Ekspor (USD)</div>
        <div class="text-2xl font-bold text-emerald-700 mt-1">${{ number_format($metrics['summary']['total_export'], 2) }}</div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
        <div class="text-xs font-semibold uppercase text-slate-500">Total Impor (USD)</div>
        <div class="text-2xl font-bold text-rose-700 mt-1">${{ number_format($metrics['summary']['total_import'], 2) }}</div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
        <div class="text-xs font-semibold uppercase text-slate-500">Neraca Perdagangan</div>
        <div class="text-2xl font-bold {{ $metrics['summary']['trade_balance'] >= 0 ? 'text-blue-700' : 'text-amber-700' }} mt-1">
            ${{ number_format($metrics['summary']['trade_balance'], 2) }}
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
        <div class="text-xs font-semibold uppercase text-slate-500">Status Verifikasi Versi</div>
        <div class="flex items-center gap-2 mt-2 text-xs font-semibold">
            <span class="px-2 py-1 rounded bg-emerald-100 text-emerald-800">Approved: {{ $metrics['status_counts']['approved'] }}</span>
            <span class="px-2 py-1 rounded bg-amber-100 text-amber-800">Pending: {{ $metrics['status_counts']['pending'] }}</span>
            <span class="px-2 py-1 rounded bg-rose-100 text-rose-800">Rejected: {{ $metrics['status_counts']['rejected'] }}</span>
        </div>
    </div>
</div>

<!-- Charts Row -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900 mb-3">5 Negara Mitra Perdagangan Terbesar (USD)</h2>
        <canvas id="topPartnersChart" height="170"></canvas>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900 mb-3">Perbandingan Nilai Antar-Sumber (USD)</h2>
        <canvas id="sourceComparisonChart" height="170"></canvas>
    </div>
</div>

<!-- Tren Produk & Tahun -->
<div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm mb-6">
    <h2 class="text-base font-semibold text-slate-900 mb-3">Tren Perdagangan Berdasarkan Produk &amp; Tahun (USD)</h2>
    <canvas id="productTrendsChart" height="110"></canvas>
</div>
@endsection

@push('scripts')
<script>
const topPartners = @json($metrics['top_partners']);
const sourceComparison = @json($metrics['source_comparison']);
const productTrends = @json($metrics['product_trends']);

new Chart(document.getElementById('topPartnersChart'), {
    type: 'bar',
    data: {
        labels: topPartners.map(p => p.partner_name),
        datasets: [
            { label: 'Export', data: topPartners.map(p => Number(p.export_usd)), backgroundColor: '#10b981' },
            { label: 'Import', data: topPartners.map(p => Number(p.import_usd)), backgroundColor: '#f43f5e' }
        ]
    },
    options: { responsive: true, scales: { y: { beginAtZero: true } } }
});

new Chart(document.getElementById('sourceComparisonChart'), {
    type: 'bar',
    data: {
        labels: sourceComparison.map(s => s.source_name),
        datasets: [
            { label: 'Total Nilai Terpublikasi (USD)', data: sourceComparison.map(s => Number(s.total_usd)), backgroundColor: '#3b82f6' }
        ]
    },
    options: { responsive: true, scales: { y: { beginAtZero: true } } }
});

const trendLabels = [...new Set(productTrends.map(t => `${t.hs_code} (${t.year})`))];
const exportSeries = trendLabels.map(lbl => {
    const [hs, yrRaw] = lbl.split(' (');
    const yr = Number(yrRaw.replace(')', ''));
    const found = productTrends.find(t => t.hs_code === hs && Number(t.year) === yr && t.trade_type === 'Export');
    return found ? Number(found.total_usd) : 0;
});
const importSeries = trendLabels.map(lbl => {
    const [hs, yrRaw] = lbl.split(' (');
    const yr = Number(yrRaw.replace(')', ''));
    const found = productTrends.find(t => t.hs_code === hs && Number(t.year) === yr && t.trade_type === 'Import');
    return found ? Number(found.total_usd) : 0;
});

new Chart(document.getElementById('productTrendsChart'), {
    type: 'line',
    data: {
        labels: trendLabels,
        datasets: [
            { label: 'Export', data: exportSeries, borderColor: '#059669', backgroundColor: 'rgba(5,150,105,0.1)', tension: 0.25 },
            { label: 'Import', data: importSeries, borderColor: '#e11d48', backgroundColor: 'rgba(225,29,72,0.1)', tension: 0.25 }
        ]
    },
    options: { responsive: true, scales: { y: { beginAtZero: true } } }
});
</script>
@endpush
