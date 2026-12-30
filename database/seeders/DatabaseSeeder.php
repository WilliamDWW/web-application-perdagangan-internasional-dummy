<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Country;
use App\Models\DataSource;
use App\Models\Product;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $operator1 = User::firstOrCreate(
            ['email' => 'operator1@kemlu.go.id'],
            ['name' => 'Operator Satu', 'role' => User::ROLE_OPERATOR, 'password' => Hash::make('password')]
        );
        $operator2 = User::firstOrCreate(
            ['email' => 'operator2@kemlu.go.id'],
            ['name' => 'Operator Dua', 'role' => User::ROLE_OPERATOR, 'password' => Hash::make('password')]
        );
        $verifikator = User::firstOrCreate(
            ['email' => 'verifikator@kemlu.go.id'],
            ['name' => 'Verifikator Kemlu', 'role' => User::ROLE_VERIFIKATOR, 'password' => Hash::make('password')]
        );
        User::firstOrCreate(
            ['email' => 'viewer@kemlu.go.id'],
            ['name' => 'Pimpinan Viewer', 'role' => User::ROLE_VIEWER, 'password' => Hash::make('password')]
        );

        $countries = collect([
            ['code' => 'IDN', 'name' => 'Indonesia'],
            ['code' => 'CHN', 'name' => 'China'],
            ['code' => 'JPN', 'name' => 'Japan'],
            ['code' => 'USA', 'name' => 'United States'],
            ['code' => 'SGP', 'name' => 'Singapore'],
            ['code' => 'MYS', 'name' => 'Malaysia'],
            ['code' => 'DEU', 'name' => 'Germany'],
        ])->mapWithKeys(fn ($c) => [$c['name'] => Country::firstOrCreate(['code' => $c['code']], ['name' => $c['name']])]);

        $products = collect([
            ['hs_code' => '1511', 'name' => 'Palm oil and its fractions'],
            ['hs_code' => '2701', 'name' => 'Coal; briquettes, ovoids and similar solid fuels'],
            ['hs_code' => '8517', 'name' => 'Telephone sets and communication apparatus'],
            ['hs_code' => '4001', 'name' => 'Natural rubber and similar natural gums'],
            ['hs_code' => '6204', 'name' => 'Women or girls suits, ensembles, and jackets'],
        ])->mapWithKeys(fn ($p) => [$p['hs_code'] => Product::firstOrCreate(['hs_code' => $p['hs_code']], ['name' => $p['name']])]);

        $sources = collect([
            ['code' => 'trade_map', 'name' => 'Trade Map', 'priority' => 1],
            ['code' => 'un_comtrade', 'name' => 'UN Comtrade', 'priority' => 2],
            ['code' => 'bps', 'name' => 'BPS', 'priority' => 3],
        ])->mapWithKeys(fn ($s) => [$s['name'] => DataSource::firstOrCreate(['code' => $s['code']], ['name' => $s['name'], 'priority' => $s['priority'], 'is_active' => true])]);

        if (TradeRecord::count() > 0) {
            return;
        }

        // Helper to insert an approved trade record (v1)
        $createApproved = function (
            string $reporter,
            string $partner,
            string $hsCode,
            int $year,
            string $type,
            float $valueUsd,
            string $sourceName
        ) use ($countries, $products, $sources, $operator1, $verifikator): TradeRecord {
            $record = TradeRecord::create([
                'reporter_country_id' => $countries[$reporter]->id,
                'partner_country_id' => $countries[$partner]->id,
                'product_id' => $products[$hsCode]->id,
                'data_source_id' => $sources[$sourceName]->id,
                'year' => $year,
                'trade_type' => $type,
                'lock_version' => 1,
            ]);

            $version = TradeRecordVersion::create([
                'trade_record_id' => $record->id,
                'version_number' => 1,
                'value_usd' => $valueUsd,
                'status' => TradeRecordVersion::STATUS_APPROVED,
                'change_type' => TradeRecordVersion::CHANGE_CREATE,
                'submission_note' => 'Data awal resmi',
                'submitted_by' => $operator1->id,
                'verified_by' => $verifikator->id,
                'verified_at' => now()->subDays(5),
            ]);

            $record->update(['current_approved_version_id' => $version->id]);

            AuditLog::record($verifikator->id, 'approve', "Menyetujui data awal {$reporter}-{$partner} HS {$hsCode} ({$year} {$type}) senilai USD " . number_format($valueUsd, 2), $version);

            return $record;
        };

        // --- 8 Data Awal dari PDF ---
        // ID 1: Indonesia, China, 1511, 2024, Export, 850.000, Trade Map
        $id1Record = $createApproved('Indonesia', 'China', '1511', 2024, 'Export', 850000, 'Trade Map');

        // ID 2: Pengiriman ulang identik (duplikat dari ID 1) -> dicatat di audit log sebagai duplikat yang dicegah
        AuditLog::record(
            $operator1->id,
            'duplicate_blocked',
            'Pengiriman ulang identik (ID 2 PDF): Indonesia-China HS 1511 2024 Export USD 850,000.00 (Trade Map) terdeteksi sebagai duplikat ID 1 dan tidak digandakan.',
            $id1Record,
            ['pdf_row_id' => 2, 'duplicate_of_record_id' => $id1Record->id]
        );

        // ID 3: Indonesia, China, 1511, 2024, Export, 870.000, UN Comtrade (sumber berbeda)
        $createApproved('Indonesia', 'China', '1511', 2024, 'Export', 870000, 'UN Comtrade');

        // ID 4: Indonesia, Japan, 2701, 2024, Export, 750.000, Trade Map
        $createApproved('Indonesia', 'Japan', '2701', 2024, 'Export', 750000, 'Trade Map');

        // ID 5: Indonesia, Japan, 2701, 2024, Import, 150.000, Trade Map
        $createApproved('Indonesia', 'Japan', '2701', 2024, 'Import', 150000, 'Trade Map');

        // ID 6: Indonesia, China, 1511, 2023, Export, 650.000, Trade Map
        $createApproved('Indonesia', 'China', '1511', 2023, 'Export', 650000, 'Trade Map');

        // ID 7: Indonesia, Japan, 2701, 2023, Export, 700.000, Trade Map
        $createApproved('Indonesia', 'Japan', '2701', 2023, 'Export', 700000, 'Trade Map');

        // ID 8: Usulan revisi data ID 1 -> 880.000 (Pending Verification, tidak menimpa 850.000 sampai disetujui)
        $v2Revision = TradeRecordVersion::create([
            'trade_record_id' => $id1Record->id,
            'version_number' => 2,
            'value_usd' => 880000,
            'status' => TradeRecordVersion::STATUS_PENDING,
            'change_type' => TradeRecordVersion::CHANGE_REVISION,
            'submission_note' => 'Usulan revisi data ID 1 (ID 8 PDF) berdasarkan pembaruan laporan Trade Map',
            'submitted_by' => $operator2->id,
        ]);
        AuditLog::record($operator2->id, 'create_revision', 'Mengajukan revisi v2 untuk Indonesia-China HS 1511 2024 Export menjadi USD 880,000.00', $v2Revision);

        // --- Data Dummy Tambahan (untuk Top 5 Mitra, Top 3 Pertumbuhan Ekspor, Neraca, & Perbandingan Sumber) ---
        $createApproved('Indonesia', 'United States', '8517', 2023, 'Export', 420000, 'Trade Map');
        $createApproved('Indonesia', 'United States', '8517', 2024, 'Export', 610000, 'Trade Map');
        $createApproved('Indonesia', 'United States', '8517', 2024, 'Import', 320000, 'Trade Map');
        $createApproved('Indonesia', 'United States', '8517', 2024, 'Export', 595000, 'UN Comtrade');

        $createApproved('Indonesia', 'Singapore', '4001', 2023, 'Export', 310000, 'Trade Map');
        $createApproved('Indonesia', 'Singapore', '4001', 2024, 'Export', 390000, 'Trade Map');
        $createApproved('Indonesia', 'Singapore', '4001', 2024, 'Import', 410000, 'Trade Map');

        $createApproved('Indonesia', 'Malaysia', '6204', 2023, 'Export', 200000, 'Trade Map');
        $createApproved('Indonesia', 'Malaysia', '6204', 2024, 'Export', 290000, 'Trade Map');
        $createApproved('Indonesia', 'Malaysia', '6204', 2024, 'Import', 120000, 'Trade Map');

        $createApproved('Indonesia', 'Germany', '4001', 2024, 'Export', 240000, 'Trade Map');
        $createApproved('Indonesia', 'Germany', '8517', 2024, 'Import', 280000, 'Trade Map');
        $createApproved('Indonesia', 'China', '8517', 2024, 'Import', 540000, 'Trade Map');

        // Contoh data berstatus Rejected
        $rejectedRecord = TradeRecord::create([
            'reporter_country_id' => $countries['Indonesia']->id,
            'partner_country_id' => $countries['Germany']->id,
            'product_id' => $products['1511']->id,
            'data_source_id' => $sources['BPS']->id,
            'year' => 2024,
            'trade_type' => 'Export',
            'lock_version' => 1,
        ]);
        $rejectedVersion = TradeRecordVersion::create([
            'trade_record_id' => $rejectedRecord->id,
            'version_number' => 1,
            'value_usd' => 9900000,
            'status' => TradeRecordVersion::STATUS_REJECTED,
            'change_type' => TradeRecordVersion::CHANGE_CREATE,
            'submission_note' => 'Input awal BPS',
            'rejection_reason' => 'Nilai ekspor tidak wajar, mohon periksa satuan (USD vs ribu USD).',
            'submitted_by' => $operator1->id,
            'verified_by' => $verifikator->id,
            'verified_at' => now()->subDay(),
        ]);
        AuditLog::record($verifikator->id, 'reject', 'Menolak data Indonesia-Germany HS 1511 (BPS): Nilai ekspor tidak wajar.', $rejectedVersion);
    }
}
