@extends('layouts.app')

@section('title', 'AI Trade Assistant')

@section('content')
<div class="max-w-4xl mx-auto space-y-5">
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h1 class="text-xl font-bold text-slate-900">AI Trade Data Assistant</h1>
        <p class="text-sm text-slate-500 mt-1">
            Asisten berbasis query terverifikasi ke database perdagangan. Setiap angka diverifikasi langsung terhadap hasil query database (<em>zero hallucination</em>) dan menolak pertanyaan tanpa data pendukung.
        </p>

        <div class="flex flex-wrap gap-2 mt-4">
            @foreach([
                'Berapa nilai ekspor Indonesia ke Jepang pada 2024?',
                'Produk apa yang pertumbuhan ekspornya tertinggi?',
                'Apakah terdapat perbedaan nilai antar-sumber?',
                'Bagaimana neraca perdagangan Indonesia?',
                'Berapa nilai ekspor Indonesia ke Brazil pada 2025?'
            ] as $sample)
                <button type="button" onclick="askSample(@json($sample))"
                    class="text-xs px-3 py-1.5 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium">
                    {{ $sample }}
                </button>
            @endforeach
        </div>

        <form id="aiForm" class="mt-4 flex gap-2">
            <input id="questionInput" type="text" required placeholder="Tanyakan tentang data ekspor, impor, pertumbuhan, neraca, atau sumber..."
                class="flex-1 rounded-lg border border-slate-300 px-4 py-2.5 text-sm focus:border-slate-900 focus:outline-none">
            <button type="submit" class="px-5 py-2.5 rounded-lg bg-slate-900 text-white text-sm font-semibold hover:bg-slate-800">
                Tanya AI
            </button>
        </form>
    </div>

    <div id="aiResponseBox" class="hidden bg-white rounded-xl border border-slate-200 shadow-sm p-6 space-y-3">
        <div class="flex items-center justify-between">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Jawaban Sistem</span>
            <span id="verificationBadge" class="px-2.5 py-1 rounded text-xs font-semibold"></span>
        </div>
        <p id="aiAnswerText" class="text-sm text-slate-800 leading-relaxed"></p>
        <details class="text-xs text-slate-600">
            <summary class="cursor-pointer font-semibold text-slate-700">Lihat Bukti Verifikasi Database (JSON)</summary>
            <pre id="aiEvidenceJson" class="mt-2 bg-slate-900 text-emerald-300 p-3 rounded-lg overflow-x-auto"></pre>
        </details>
    </div>
</div>
@endsection

@push('scripts')
<script>
function askSample(text) {
    document.getElementById('questionInput').value = text;
    document.getElementById('aiForm').dispatchEvent(new Event('submit'));
}

document.getElementById('aiForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const question = document.getElementById('questionInput').value;
    const res = await fetch('{{ route('ai.ask') }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json'
        },
        body: JSON.stringify({ question })
    });
    const data = await res.json();
    const box = document.getElementById('aiResponseBox');
    const badge = document.getElementById('verificationBadge');
    box.classList.remove('hidden');
    document.getElementById('aiAnswerText').textContent = data.answer;
    document.getElementById('aiEvidenceJson').textContent = JSON.stringify(data.evidence, null, 2);

    if (data.answerable) {
        badge.textContent = 'VERIFIED_AGAINST_DB';
        badge.className = 'px-2.5 py-1 rounded text-xs font-semibold bg-emerald-100 text-emerald-800';
    } else {
        badge.textContent = 'INSUFFICIENT_DATA';
        badge.className = 'px-2.5 py-1 rounded text-xs font-semibold bg-amber-100 text-amber-800';
    }
});
</script>
@endpush
