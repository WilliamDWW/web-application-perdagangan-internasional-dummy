<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Country;
use App\Models\DataSource;
use App\Models\Product;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Services\TradeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class TradeController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $query = TradeRecord::query()
            ->with([
                'reporterCountry',
                'partnerCountry',
                'product',
                'dataSource',
                'currentApprovedVersion',
                'latestVersion.submitter',
                'latestVersion.verifier',
            ]);

        // Viewer hanya boleh melihat data yang telah dipublikasikan (Approved)
        if ($user->isViewer()) {
            $query->whereNotNull('current_approved_version_id');
        }

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('partnerCountry', fn ($c) => $c->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('reporterCountry', fn ($c) => $c->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('product', fn ($p) => $p->where('hs_code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                    ->orWhereHas('dataSource', fn ($s) => $s->where('name', 'like', "%{$search}%"));
            });
        }

        if ($year = $request->input('year')) {
            $query->where('year', (int) $year);
        }
        if ($partnerId = $request->input('partner_id')) {
            $query->where('partner_country_id', (int) $partnerId);
        }
        if ($sourceId = $request->input('source_id')) {
            $query->where('data_source_id', (int) $sourceId);
        }
        if ($tradeType = $request->input('trade_type')) {
            $query->where('trade_type', $tradeType);
        }
        if (! $user->isViewer() && ($status = $request->input('status'))) {
            $query->whereHas('latestVersion', fn ($v) => $v->where('status', $status));
        }

        $sortBy = $request->input('sort', 'id');
        $sortDir = $request->input('dir', 'desc') === 'asc' ? 'asc' : 'desc';

        if (in_array($sortBy, ['id', 'year', 'trade_type', 'created_at'], true)) {
            $query->orderBy($sortBy, $sortDir);
        } else {
            $query->orderByDesc('id');
        }

        $records = $query->paginate(10)->withQueryString();

        $countries = Country::orderBy('name')->get();
        $products = Product::orderBy('hs_code')->get();
        $sources = DataSource::where('is_active', true)->orderBy('priority')->get();
        $years = TradeRecord::select('year')->distinct()->orderByDesc('year')->pluck('year');

        return view('trades.index', compact('records', 'countries', 'products', 'sources', 'years'));
    }

    public function create(): View
    {
        $countries = Country::orderBy('name')->get();
        $products = Product::orderBy('hs_code')->get();
        $sources = DataSource::where('is_active', true)->orderBy('priority')->get();

        return view('trades.create', compact('countries', 'products', 'sources'));
    }

    public function store(Request $request, TradeService $tradeService): RedirectResponse
    {
        $validated = $request->validate([
            'reporter_country_id' => ['required', 'exists:countries,id'],
            'partner_country_id' => ['required', 'exists:countries,id', 'different:reporter_country_id'],
            'product_id' => ['required', 'exists:products,id'],
            'data_source_id' => ['required', 'exists:data_sources,id'],
            'year' => ['required', 'integer', 'min:1990', 'max:2100'],
            'trade_type' => ['required', 'in:Export,Import'],
            'value_usd' => ['required', 'numeric', 'min:0.01'],
            'submission_note' => ['nullable', 'string', 'max:500'],
        ]);

        $version = $tradeService->submitManual($request->user(), $validated, $request->ip());

        return redirect()
            ->route('trades.show', $version->trade_record_id)
            ->with('success', "Pengajuan data berhasil disimpan (v{$version->version_number}) dan menunggu verifikasi.");
    }

    public function show(Request $request, TradeRecord $trade): View
    {
        if ($request->user()->isViewer() && ! $trade->current_approved_version_id) {
            abort(403, 'Viewer hanya dapat melihat data yang sudah dipublikasikan.');
        }

        $trade->load([
            'reporterCountry',
            'partnerCountry',
            'product',
            'dataSource',
            'currentApprovedVersion',
            'versions.submitter',
            'versions.verifier',
            'versions.importBatch',
        ]);

        $versionIds = $trade->versions->pluck('id')->all();
        $auditLogs = AuditLog::with('user')
            ->where(function ($q) use ($trade, $versionIds) {
                $q->where(fn ($sub) => $sub->where('auditable_type', TradeRecord::class)->where('auditable_id', $trade->id))
                    ->orWhere(fn ($sub) => $sub->where('auditable_type', TradeRecordVersion::class)->whereIn('auditable_id', $versionIds));
            })
            ->orderByDesc('id')
            ->get();

        return view('trades.show', compact('trade', 'auditLogs'));
    }

    public function revise(Request $request, TradeRecord $trade, TradeService $tradeService): RedirectResponse
    {
        $validated = $request->validate([
            'value_usd' => ['required', 'numeric', 'min:0.01'],
            'lock_version' => ['required', 'integer', 'min:1'],
            'submission_note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $version = $tradeService->reviseRecord(
                $request->user(),
                $trade,
                (float) $validated['value_usd'],
                (int) $validated['lock_version'],
                $validated['submission_note'] ?? null,
                $request->ip()
            );

            return redirect()
                ->route('trades.show', $trade->id)
                ->with('success', "Revisi v{$version->version_number} berhasil diajukan (Pending Verification). Data terpublikasi tidak berubah sebelum disetujui.");
        } catch (RuntimeException $e) {
            return back()->withErrors(['conflict' => $e->getMessage()]);
        }
    }

    public function importForm(): View
    {
        return view('trades.import');
    }

    public function previewImport(Request $request, TradeService $tradeService): View
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:5120'],
        ]);

        $preview = $tradeService->previewImportFile($request->user(), $request->file('file'));
        $request->session()->put('trade_import_preview', $preview);

        return view('trades.import', compact('preview'));
    }

    public function commitImport(Request $request, TradeService $tradeService): RedirectResponse
    {
        $preview = $request->session()->get('trade_import_preview');
        if (! $preview) {
            return redirect()->route('trades.import')->withErrors(['file' => 'Sesi preview import tidak ditemukan. Silakan unggah ulang file.']);
        }

        $batch = $tradeService->commitImportPreview($request->user(), $preview, $request->ip());
        $request->session()->forget('trade_import_preview');

        return redirect()
            ->route('trades.index')
            ->with('success', "Batch #{$batch->id} berhasil diproses: {$batch->valid_rows} data masuk antrean verifikasi, {$batch->duplicate_rows} duplikat dilewati.");
    }
}
