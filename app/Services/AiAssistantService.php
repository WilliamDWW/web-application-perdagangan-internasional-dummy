<?php

namespace App\Services;

use App\Models\Country;
use Illuminate\Support\Facades\DB;

class AiAssistantService
{
    public function answer(string $question): array
    {
        $q = strtolower(trim($question));

        if ($q === '') {
            return $this->insufficient('Pertanyaan kosong. Silakan ajukan pertanyaan seputar data perdagangan internasional.');
        }

        // 1. Cek pertanyaan tentang pertumbuhan ekspor tertinggi
        if (str_contains($q, 'pertumbuhan') || str_contains($q, 'growth') || str_contains($q, 'tertinggi')) {
            return $this->answerHighestExportGrowth();
        }

        // 2. Cek pertanyaan tentang perbedaan nilai antar-sumber
        if (str_contains($q, 'perbedaan') || str_contains($q, 'antar-sumber') || str_contains($q, 'antar sumber') || str_contains($q, 'sumber')) {
            return $this->answerSourceDifferences();
        }

        // 3. Cek pertanyaan tentang neraca perdagangan
        if (str_contains($q, 'neraca') || str_contains($q, 'balance')) {
            return $this->answerTradeBalance($q);
        }

        // 4. Cek pertanyaan nilai ekspor/impor spesifik (negara + tahun)
        if (str_contains($q, 'ekspor') || str_contains($q, 'export') || str_contains($q, 'impor') || str_contains($q, 'import') || str_contains($q, 'berapa')) {
            return $this->answerCountryYearTrade($q);
        }

        return $this->insufficient(
            'Pertanyaan Anda berada di luar cakupan data perdagangan internasional yang tersedia di database, atau tidak memiliki data pendukung yang cukup.'
        );
    }

    protected function answerCountryYearTrade(string $q): array
    {
        $tradeType = (str_contains($q, 'impor') || str_contains($q, 'import')) ? 'Import' : 'Export';

        preg_match('/\b(19\d{2}|20\d{2})\b/', $q, $yearMatch);
        $year = isset($yearMatch[1]) ? (int) $yearMatch[1] : null;

        // Mapping alias Indonesia -> nama negara di DB
        $aliases = [
            'jepang' => 'Japan',
            'japan' => 'Japan',
            'china' => 'China',
            'tiongkok' => 'China',
            'cina' => 'China',
            'amerika' => 'United States',
            'united states' => 'United States',
            'usa' => 'United States',
            'singapura' => 'Singapore',
            'singapore' => 'Singapore',
            'malaysia' => 'Malaysia',
            'jerman' => 'Germany',
            'germany' => 'Germany',
        ];

        $partnerName = null;
        foreach ($aliases as $alias => $canonical) {
            if (str_contains($q, $alias)) {
                $partnerName = $canonical;
                break;
            }
        }

        // Jika menyebut nama negara yang tidak ada di DB (misal Brazil, India, dll.)
        if ($partnerName === null) {
            return $this->insufficient(
                'Negara mitra yang Anda sebutkan tidak ditemukan dalam dataset perdagangan terverifikasi kami (negara tersedia: China, Japan, United States, Singapore, Malaysia, Germany).'
            );
        }

        $partner = Country::where('name', $partnerName)->first();
        if (! $partner) {
            return $this->insufficient("Data negara '{$partnerName}' tidak tersedia di database.");
        }

        $query = DB::table('trade_records as tr')
            ->join('trade_record_versions as v', 'v.id', '=', 'tr.current_approved_version_id')
            ->join('countries as rep', 'rep.id', '=', 'tr.reporter_country_id')
            ->join('countries as par', 'par.id', '=', 'tr.partner_country_id')
            ->join('products as p', 'p.id', '=', 'tr.product_id')
            ->join('data_sources as ds', 'ds.id', '=', 'tr.data_source_id')
            ->where('rep.name', 'Indonesia')
            ->where('par.id', $partner->id)
            ->where('tr.trade_type', $tradeType)
            ->whereNotNull('tr.current_approved_version_id');

        if ($year !== null) {
            $query->where('tr.year', $year);
        }

        $rows = $query->select(
            'p.hs_code',
            'p.name as product_name',
            'tr.year',
            'ds.name as source_name',
            'ds.priority',
            'v.value_usd'
        )->orderBy('tr.year')->orderBy('ds.priority')->get();

        if ($rows->isEmpty()) {
            $yearText = $year ? " pada tahun {$year}" : '';

            return $this->insufficient(
                "Tidak ada data {$tradeType} terverifikasi dari Indonesia ke {$partnerName}{$yearText} di database."
            );
        }

        // Pilih satu sumber prioritas tertinggi per (hs_code, year) agar tidak double-counting
        $deduped = $rows->groupBy(fn ($r) => $r->hs_code . '|' . $r->year)->map(fn ($g) => $g->first())->values();
        $totalUsd = $deduped->sum(fn ($r) => (float) $r->value_usd);

        $breakdown = $deduped->map(fn ($r) => "HS {$r->hs_code} ({$r->product_name}) tahun {$r->year}: USD " . number_format((float) $r->value_usd, 2) . " [sumber: {$r->source_name}]")->implode('; ');
        $yearLabel = $year ? " pada tahun {$year}" : '';

        return [
            'answerable' => true,
            'verification_status' => 'VERIFIED_AGAINST_DB',
            'answer' => "Total nilai {$tradeType} Indonesia ke {$partnerName}{$yearLabel} (berdasarkan data terpublikasi dan deduplikasi sumber prioritas) adalah USD " . number_format($totalUsd, 2) . ". Rincian: {$breakdown}.",
            'evidence' => [
                'filter' => ['reporter' => 'Indonesia', 'partner' => $partnerName, 'trade_type' => $tradeType, 'year' => $year],
                'total_usd' => round($totalUsd, 2),
                'rows' => $deduped->toArray(),
            ],
        ];
    }

    protected function answerHighestExportGrowth(): array
    {
        $rows = DB::select("
            WITH deduped AS (
                SELECT tr.product_id, tr.year, v.value_usd,
                       ROW_NUMBER() OVER (
                           PARTITION BY tr.reporter_country_id, tr.partner_country_id, tr.product_id, tr.year, tr.trade_type
                           ORDER BY ds.priority ASC, tr.id ASC
                       ) AS rn
                FROM trade_records tr
                INNER JOIN trade_record_versions v ON v.id = tr.current_approved_version_id
                INNER JOIN data_sources ds ON ds.id = tr.data_source_id
                WHERE tr.current_approved_version_id IS NOT NULL
                  AND tr.trade_type = 'Export'
                  AND tr.year IN (2023, 2024)
            )
            SELECT p.hs_code, p.name AS product_name,
                   SUM(CASE WHEN d.year = 2023 THEN d.value_usd ELSE 0 END) AS export_2023,
                   SUM(CASE WHEN d.year = 2024 THEN d.value_usd ELSE 0 END) AS export_2024,
                   (SUM(CASE WHEN d.year = 2024 THEN d.value_usd ELSE 0 END) - SUM(CASE WHEN d.year = 2023 THEN d.value_usd ELSE 0 END)) AS growth_usd,
                   ROUND(
                       ((SUM(CASE WHEN d.year = 2024 THEN d.value_usd ELSE 0 END) - SUM(CASE WHEN d.year = 2023 THEN d.value_usd ELSE 0 END))
                       / NULLIF(SUM(CASE WHEN d.year = 2023 THEN d.value_usd ELSE 0 END), 0)) * 100,
                       2
                   ) AS growth_pct
            FROM deduped d
            INNER JOIN products p ON p.id = d.product_id
            WHERE d.rn = 1
            GROUP BY p.id, p.hs_code, p.name
            HAVING export_2023 > 0 AND export_2024 > 0
            ORDER BY growth_pct DESC
            LIMIT 3
        ");

        if (empty($rows)) {
            return $this->insufficient('Tidak ditemukan data ekspor tahun 2023 dan 2024 yang lengkap untuk menghitung pertumbuhan.');
        }

        $top = $rows[0];
        $listText = collect($rows)->map(fn ($r, $i) => ($i + 1) . ". HS {$r->hs_code} ({$r->product_name}): +{$r->growth_pct}% (2023: USD " . number_format((float) $r->export_2023, 2) . ' -> 2024: USD ' . number_format((float) $r->export_2024, 2) . ')')->implode(' | ');

        return [
            'answerable' => true,
            'verification_status' => 'VERIFIED_AGAINST_DB',
            'answer' => "Produk dengan pertumbuhan ekspor tertinggi (2024 vs 2023) adalah HS {$top->hs_code} ({$top->product_name}) sebesar +{$top->growth_pct}% (naik USD " . number_format((float) $top->growth_usd, 2) . "). 3 Besar: {$listText}.",
            'evidence' => [
                'top_3_growth' => $rows,
            ],
        ];
    }

    protected function answerSourceDifferences(): array
    {
        $rows = DB::select("
            SELECT rep.name AS reporter, par.name AS partner, p.hs_code, tr.year, tr.trade_type,
                   COUNT(DISTINCT tr.data_source_id) AS source_count,
                   MIN(v.value_usd) AS min_usd,
                   MAX(v.value_usd) AS max_usd,
                   GROUP_CONCAT(CONCAT(ds.name, ': ', FORMAT(v.value_usd, 2)) ORDER BY ds.priority SEPARATOR ' | ') AS details
            FROM trade_records tr
            INNER JOIN trade_record_versions v ON v.id = tr.current_approved_version_id
            INNER JOIN countries rep ON rep.id = tr.reporter_country_id
            INNER JOIN countries par ON par.id = tr.partner_country_id
            INNER JOIN products p ON p.id = tr.product_id
            INNER JOIN data_sources ds ON ds.id = tr.data_source_id
            WHERE tr.current_approved_version_id IS NOT NULL
            GROUP BY rep.name, par.name, p.hs_code, tr.year, tr.trade_type
            HAVING COUNT(DISTINCT tr.data_source_id) > 1 AND MIN(v.value_usd) <> MAX(v.value_usd)
        ");

        if (empty($rows)) {
            return [
                'answerable' => true,
                'verification_status' => 'VERIFIED_AGAINST_DB',
                'answer' => 'Saat ini tidak ditemukan perbedaan nilai antar-sumber pada data yang sudah dipublikasikan.',
                'evidence' => ['differences' => []],
            ];
        }

        $summary = collect($rows)->map(fn ($r) => "{$r->reporter}-{$r->partner} HS {$r->hs_code} ({$r->year} {$r->trade_type}): {$r->details}")->implode('; ');

        return [
            'answerable' => true,
            'verification_status' => 'VERIFIED_AGAINST_DB',
            'answer' => 'Ya, terdapat ' . count($rows) . " data yang memiliki perbedaan nilai antar-sumber terpublikasi: {$summary}.",
            'evidence' => ['differences' => $rows],
        ];
    }

    protected function answerTradeBalance(string $q): array
    {
        $rows = DB::select("
            WITH deduped AS (
                SELECT tr.partner_country_id, tr.trade_type, v.value_usd,
                       ROW_NUMBER() OVER (
                           PARTITION BY tr.reporter_country_id, tr.partner_country_id, tr.product_id, tr.year, tr.trade_type
                           ORDER BY ds.priority ASC, tr.id ASC
                       ) AS rn
                FROM trade_records tr
                INNER JOIN trade_record_versions v ON v.id = tr.current_approved_version_id
                INNER JOIN data_sources ds ON ds.id = tr.data_source_id
                WHERE tr.current_approved_version_id IS NOT NULL
            )
            SELECT c.name AS partner,
                   SUM(CASE WHEN d.trade_type = 'Export' THEN d.value_usd ELSE 0 END) AS export_usd,
                   SUM(CASE WHEN d.trade_type = 'Import' THEN d.value_usd ELSE 0 END) AS import_usd,
                   SUM(CASE WHEN d.trade_type = 'Export' THEN d.value_usd ELSE -d.value_usd END) AS balance_usd
            FROM deduped d
            INNER JOIN countries c ON c.id = d.partner_country_id
            WHERE d.rn = 1
            GROUP BY c.id, c.name
            ORDER BY balance_usd DESC
        ");

        if (empty($rows)) {
            return $this->insufficient('Belum ada data terpublikasi untuk menghitung neraca perdagangan.');
        }

        $text = collect($rows)->map(fn ($r) => "{$r->partner}: USD " . number_format((float) $r->balance_usd, 2))->implode('; ');

        return [
            'answerable' => true,
            'verification_status' => 'VERIFIED_AGAINST_DB',
            'answer' => "Neraca perdagangan Indonesia berdasarkan negara mitra (Export - Import): {$text}.",
            'evidence' => ['balance_by_partner' => $rows],
        ];
    }

    protected function insufficient(string $message): array
    {
        return [
            'answerable' => false,
            'verification_status' => 'INSUFFICIENT_DATA',
            'answer' => $message,
            'evidence' => null,
        ];
    }
}
