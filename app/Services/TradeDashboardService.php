<?php

namespace App\Services;

use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TradeDashboardService
{
    /**
     * Ambil seluruh metrik dashboard dari database (hanya data Approved).
     * Untuk agregasi ekspor/impor/neraca/top-partner/tren, dipilih satu sumber prioritas tertinggi
     * per kombinasi (reporter, partner, product, year, trade_type) agar tidak terjadi penghitungan ganda.
     */
    public function getMetrics(): array
    {
        return Cache::remember(TradeService::DASHBOARD_CACHE_KEY, now()->addMinutes(10), function () {
            // Subquery deduplikasi sumber: pilih sumber dengan priority terkecil (tertinggi) yang sudah punya versi approved
            $dedupedSql = '
                SELECT tr.id, tr.reporter_country_id, tr.partner_country_id, tr.product_id,
                       tr.data_source_id, tr.year, tr.trade_type, v.value_usd,
                       ROW_NUMBER() OVER (
                           PARTITION BY tr.reporter_country_id, tr.partner_country_id, tr.product_id, tr.year, tr.trade_type
                           ORDER BY ds.priority ASC, tr.id ASC
                       ) AS rn
                FROM trade_records tr
                INNER JOIN trade_record_versions v ON v.id = tr.current_approved_version_id
                INNER JOIN data_sources ds ON ds.id = tr.data_source_id
                WHERE tr.current_approved_version_id IS NOT NULL
            ';

            $totals = DB::selectOne("
                SELECT
                    COALESCE(SUM(CASE WHEN trade_type = 'Export' THEN value_usd ELSE 0 END), 0) AS total_export,
                    COALESCE(SUM(CASE WHEN trade_type = 'Import' THEN value_usd ELSE 0 END), 0) AS total_import
                FROM ({$dedupedSql}) t
                WHERE t.rn = 1
            ");

            $totalExport = (float) ($totals->total_export ?? 0);
            $totalImport = (float) ($totals->total_import ?? 0);
            $tradeBalance = $totalExport - $totalImport;

            // 5 negara mitra perdagangan terbesar (berdasarkan total Export + Import)
            $topPartners = DB::select("
                SELECT c.name AS partner_name, c.code AS partner_code,
                       SUM(CASE WHEN t.trade_type = 'Export' THEN t.value_usd ELSE 0 END) AS export_usd,
                       SUM(CASE WHEN t.trade_type = 'Import' THEN t.value_usd ELSE 0 END) AS import_usd,
                       SUM(t.value_usd) AS total_trade_usd,
                       SUM(CASE WHEN t.trade_type = 'Export' THEN t.value_usd ELSE -t.value_usd END) AS balance_usd
                FROM ({$dedupedSql}) t
                INNER JOIN countries c ON c.id = t.partner_country_id
                WHERE t.rn = 1
                GROUP BY c.id, c.name, c.code
                ORDER BY total_trade_usd DESC
                LIMIT 5
            ");

            // Tren perdagangan berdasarkan produk dan tahun
            $productTrends = DB::select("
                SELECT p.hs_code, p.name AS product_name, t.year, t.trade_type,
                       SUM(t.value_usd) AS total_usd
                FROM ({$dedupedSql}) t
                INNER JOIN products p ON p.id = t.product_id
                WHERE t.rn = 1
                GROUP BY p.hs_code, p.name, t.year, t.trade_type
                ORDER BY t.year ASC, p.hs_code ASC
            ");

            // Perbandingan nilai perdagangan dari sumber data yang berbeda (semua sumber approved)
            $sourceComparison = DB::select("
                SELECT ds.name AS source_name,
                       COUNT(tr.id) AS record_count,
                       SUM(CASE WHEN tr.trade_type = 'Export' THEN v.value_usd ELSE 0 END) AS export_usd,
                       SUM(CASE WHEN tr.trade_type = 'Import' THEN v.value_usd ELSE 0 END) AS import_usd,
                       SUM(v.value_usd) AS total_usd
                FROM trade_records tr
                INNER JOIN trade_record_versions v ON v.id = tr.current_approved_version_id
                INNER JOIN data_sources ds ON ds.id = tr.data_source_id
                WHERE tr.current_approved_version_id IS NOT NULL
                GROUP BY ds.id, ds.name, ds.priority
                ORDER BY ds.priority ASC
            ");

            // Jumlah data berdasarkan status verifikasi
            $statusCountsRaw = TradeRecordVersion::select('status', DB::raw('COUNT(*) as total'))
                ->groupBy('status')
                ->pluck('total', 'status')
                ->toArray();

            $statusCounts = [
                'approved' => (int) ($statusCountsRaw[TradeRecordVersion::STATUS_APPROVED] ?? 0),
                'pending' => (int) ($statusCountsRaw[TradeRecordVersion::STATUS_PENDING] ?? 0),
                'rejected' => (int) ($statusCountsRaw[TradeRecordVersion::STATUS_REJECTED] ?? 0),
            ];

            return [
                'summary' => [
                    'total_export' => $totalExport,
                    'total_import' => $totalImport,
                    'trade_balance' => $tradeBalance,
                    'published_records' => TradeRecord::whereNotNull('current_approved_version_id')->count(),
                ],
                'top_partners' => $topPartners,
                'product_trends' => $productTrends,
                'source_comparison' => $sourceComparison,
                'status_counts' => $statusCounts,
                'generated_at' => now()->toDateTimeString(),
            ];
        });
    }
}
