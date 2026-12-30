<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\TradeRecordVersion;
use App\Services\TradeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class VerificationController extends Controller
{
    public function index(): View
    {
        $pendingVersions = TradeRecordVersion::with([
            'tradeRecord.reporterCountry',
            'tradeRecord.partnerCountry',
            'tradeRecord.product',
            'tradeRecord.dataSource',
            'tradeRecord.currentApprovedVersion',
            'submitter',
        ])
            ->where('status', TradeRecordVersion::STATUS_PENDING)
            ->orderByDesc('created_at')
            ->paginate(15);

        $recentLogs = AuditLog::with('user')->orderByDesc('id')->limit(15)->get();

        return view('verifications.index', compact('pendingVersions', 'recentLogs'));
    }

    public function approve(Request $request, TradeRecordVersion $version, TradeService $tradeService): RedirectResponse
    {
        try {
            $tradeService->approveVersion($request->user(), $version, $request->ip());

            return back()->with('success', "Data v{$version->version_number} disetujui dan resmi dipublikasikan ke dashboard.");
        } catch (RuntimeException $e) {
            return back()->withErrors(['verification' => $e->getMessage()]);
        }
    }

    public function reject(Request $request, TradeRecordVersion $version, TradeService $tradeService): RedirectResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        try {
            $tradeService->rejectVersion($request->user(), $version, $validated['rejection_reason'], $request->ip());

            return back()->with('success', "Data v{$version->version_number} ditolak dengan alasan tercatat.");
        } catch (RuntimeException $e) {
            return back()->withErrors(['verification' => $e->getMessage()]);
        }
    }
}
