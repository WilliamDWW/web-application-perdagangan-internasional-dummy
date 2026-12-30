<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TradeRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TradeApiController extends Controller
{
    /**
     * GET /api/trades
     * Mengembalikan data perdagangan internasional yang telah dipublikasikan (Approved).
     * Mendukung filter: reporter, partner, tahun/year, hs_code, trade_type, per_page.
     */
    public function index(Request $request): JsonResponse
    {
        $query = TradeRecord::query()
            ->with([
                'reporterCountry:id,code,name',
                'partnerCountry:id,code,name',
                'product:id,hs_code,name',
                'dataSource:id,code,name',
                'currentApprovedVersion:id,trade_record_id,version_number,value_usd,verified_at',
            ])
            ->whereNotNull('current_approved_version_id');

        if ($reporter = trim((string) $request->input('reporter'))) {
            $query->whereHas('reporterCountry', fn ($q) => $q->where('name', 'like', "%{$reporter}%")->orWhere('code', $reporter));
        }

        if ($partner = trim((string) $request->input('partner'))) {
            $query->whereHas('partnerCountry', fn ($q) => $q->where('name', 'like', "%{$partner}%")->orWhere('code', $partner));
        }

        $year = $request->input('tahun', $request->input('year'));
        if ($year) {
            $query->where('year', (int) $year);
        }

        if ($hsCode = trim((string) $request->input('hs_code'))) {
            $query->whereHas('product', fn ($q) => $q->where('hs_code', $hsCode));
        }

        if ($tradeType = trim((string) $request->input('trade_type'))) {
            $query->where('trade_type', ucfirst(strtolower($tradeType)));
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);
        $paginator = $query->orderBy('id')->paginate($perPage);

        $data = $paginator->getCollection()->map(fn (TradeRecord $r) => [
            'id' => $r->id,
            'reporter' => $r->reporterCountry->name,
            'partner' => $r->partnerCountry->name,
            'hs_code' => $r->product->hs_code,
            'product_name' => $r->product->name,
            'year' => $r->year,
            'trade_type' => $r->trade_type,
            'value_usd' => (float) $r->currentApprovedVersion->value_usd,
            'source' => $r->dataSource->name,
            'published_version' => $r->currentApprovedVersion->version_number,
            'verified_at' => $r->currentApprovedVersion->verified_at?->toIso8601String(),
        ]);

        return response()->json([
            'status' => 'success',
            'filters' => [
                'reporter' => $reporter ?: null,
                'partner' => $partner ?: null,
                'year' => $year ? (int) $year : null,
                'hs_code' => $hsCode ?: null,
                'trade_type' => $tradeType ?: null,
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'data' => $data,
        ]);
    }
}
