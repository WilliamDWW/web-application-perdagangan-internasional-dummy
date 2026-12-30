<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Country;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\Product;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use ZipArchive;

class TradeService
{
    public const DASHBOARD_CACHE_KEY = 'trade_dashboard_metrics_v1';

    public function invalidateDashboardCache(): void
    {
        Cache::forget(self::DASHBOARD_CACHE_KEY);
    }

    public function submitManual(User $user, array $data, ?string $ip = null): TradeRecordVersion
    {
        return DB::transaction(function () use ($user, $data, $ip) {
            $naturalKey = [
                'reporter_country_id' => (int) $data['reporter_country_id'],
                'partner_country_id' => (int) $data['partner_country_id'],
                'product_id' => (int) $data['product_id'],
                'data_source_id' => (int) $data['data_source_id'],
                'year' => (int) $data['year'],
                'trade_type' => $data['trade_type'],
            ];

            $existing = TradeRecord::where($naturalKey)->lockForUpdate()->first();
            $valueUsd = round((float) $data['value_usd'], 2);

            if ($existing) {
                $latest = $existing->versions()->first();
                if ($latest && (float) $latest->value_usd === $valueUsd && $latest->status !== TradeRecordVersion::STATUS_REJECTED) {
                    AuditLog::record(
                        $user->id,
                        'duplicate_blocked',
                        "Input manual ditolak karena duplikat identik dengan versi #{$latest->version_number} (status: {$latest->status}).",
                        $existing,
                        ['value_usd' => $valueUsd],
                        $ip
                    );

                    throw ValidationException::withMessages([
                        'value_usd' => 'Data identik sudah ada (potensi duplikat). Ubah nilai jika ingin mengajukan revisi.',
                    ]);
                }

                return $this->createRevisionVersion($existing, $user, $valueUsd, $data['submission_note'] ?? null, null, $ip);
            }

            $record = TradeRecord::create(array_merge($naturalKey, ['lock_version' => 1]));

            $version = TradeRecordVersion::create([
                'trade_record_id' => $record->id,
                'version_number' => 1,
                'value_usd' => $valueUsd,
                'status' => TradeRecordVersion::STATUS_PENDING,
                'change_type' => TradeRecordVersion::CHANGE_CREATE,
                'submission_note' => $data['submission_note'] ?? 'Input manual',
                'submitted_by' => $user->id,
            ]);

            AuditLog::record(
                $user->id,
                'create_submission',
                "Mengajukan data baru #{$record->id} v1 senilai USD ".number_format($valueUsd, 2),
                $version,
                ['trade_record_id' => $record->id],
                $ip
            );

            return $version;
        });
    }

    public function reviseRecord(User $user, TradeRecord $record, float $newValueUsd, int $expectedLockVersion, ?string $note = null, ?string $ip = null): TradeRecordVersion
    {
        return DB::transaction(function () use ($user, $record, $newValueUsd, $expectedLockVersion, $note, $ip) {
            $locked = TradeRecord::whereKey($record->id)->lockForUpdate()->firstOrFail();

            if ($locked->lock_version !== $expectedLockVersion) {
                AuditLog::record(
                    $user->id,
                    'conflict_blocked',
                    "Konflik pembaruan pada TradeRecord #{$locked->id}: lock_version diharapkan {$expectedLockVersion}, aktual {$locked->lock_version}.",
                    $locked,
                    ['expected' => $expectedLockVersion, 'actual' => $locked->lock_version],
                    $ip
                );

                throw new RuntimeException('Konflik pembaruan: data telah diperbarui oleh operator lain. Silakan muat ulang halaman dan periksa versi terbaru.');
            }

            $locked->increment('lock_version');

            return $this->createRevisionVersion($locked, $user, round($newValueUsd, 2), $note, null, $ip);
        });
    }

    protected function createRevisionVersion(
        TradeRecord $record,
        User $user,
        float $valueUsd,
        ?string $note,
        ?int $importBatchId,
        ?string $ip
    ): TradeRecordVersion {
        $nextVersion = ((int) $record->versions()->max('version_number')) + 1;

        $version = TradeRecordVersion::create([
            'trade_record_id' => $record->id,
            'version_number' => $nextVersion,
            'value_usd' => $valueUsd,
            'status' => TradeRecordVersion::STATUS_PENDING,
            'change_type' => TradeRecordVersion::CHANGE_REVISION,
            'submission_note' => $note ?: "Revisi versi {$nextVersion}",
            'import_batch_id' => $importBatchId,
            'submitted_by' => $user->id,
        ]);

        AuditLog::record(
            $user->id,
            'create_revision',
            "Mengajukan revisi v{$nextVersion} untuk TradeRecord #{$record->id} senilai USD ".number_format($valueUsd, 2),
            $version,
            ['trade_record_id' => $record->id, 'version_number' => $nextVersion],
            $ip
        );

        return $version;
    }

    public function previewImportFile(User $user, UploadedFile $file): array
    {
        $rawContent = file_get_contents($file->getRealPath());
        $fileHash = hash('sha256', $rawContent);

        if (ImportBatch::where('file_hash', $fileHash)->exists()) {
            AuditLog::record(
                $user->id,
                'duplicate_file_blocked',
                "Unggahan file '{$file->getClientOriginalName()}' ditolak karena file identik sudah pernah diproses sebelumnya.",
                null,
                ['file_hash' => $fileHash]
            );

            throw ValidationException::withMessages([
                'file' => 'File yang sama persis sudah pernah diunggah sebelumnya (terdeteksi melalui hash SHA-256).',
            ]);
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $rows = $extension === 'xlsx'
            ? $this->parseXlsx($file->getRealPath())
            : $this->parseCsv($file->getRealPath());

        $countries = Country::all()->keyBy(fn ($c) => strtolower($c->name));
        $products = Product::all()->keyBy(fn ($p) => strtolower($p->hs_code));
        $sources = DataSource::where('is_active', true)->get()->keyBy(fn ($s) => strtolower($s->name));

        $seenInFile = [];
        $previewRows = [];
        $summary = ['total' => 0, 'new' => 0, 'revision' => 0, 'duplicate' => 0, 'error' => 0];

        foreach ($rows as $index => $row) {
            $summary['total']++;
            $lineNum = $index + 2;

            $reporterName = trim((string) ($row['reporter'] ?? ''));
            $partnerName = trim((string) ($row['partner'] ?? ''));
            $hsCode = trim((string) ($row['hs_code'] ?? $row['hs code'] ?? ''));
            $year = (int) ($row['year'] ?? $row['tahun'] ?? 0);
            $tradeType = ucfirst(strtolower(trim((string) ($row['trade_type'] ?? $row['jenis'] ?? ''))));
            $valueRaw = str_replace([',', ' '], '', (string) ($row['value_usd'] ?? $row['nilai'] ?? ''));
            $sourceName = trim((string) ($row['source'] ?? $row['sumber'] ?? ''));

            $errors = [];
            $reporter = $countries[strtolower($reporterName)] ?? null;
            $partner = $countries[strtolower($partnerName)] ?? null;
            $product = $products[strtolower($hsCode)] ?? null;
            $source = $sources[strtolower($sourceName)] ?? null;

            if (! $reporter) {
                $errors[] = "Negara reporter '{$reporterName}' tidak ditemukan";
            }
            if (! $partner) {
                $errors[] = "Negara partner '{$partnerName}' tidak ditemukan";
            }
            if (! $product) {
                $errors[] = "HS Code '{$hsCode}' tidak terdaftar";
            }
            if (! $source) {
                $errors[] = "Sumber '{$sourceName}' tidak terdaftar/nonaktif";
            }
            if ($year < 1990 || $year > 2100) {
                $errors[] = 'Tahun tidak valid';
            }
            if (! in_array($tradeType, ['Export', 'Import'], true)) {
                $errors[] = 'Jenis harus Export/Import';
            }
            if (! is_numeric($valueRaw) || (float) $valueRaw <= 0) {
                $errors[] = 'Nilai USD harus > 0';
            }

            if ($errors) {
                $summary['error']++;
                $previewRows[] = [
                    'line' => $lineNum,
                    'status' => 'error',
                    'message' => implode('; ', $errors),
                    'raw' => compact('reporterName', 'partnerName', 'hsCode', 'year', 'tradeType', 'valueRaw', 'sourceName'),
                ];

                continue;
            }

            $valueUsd = round((float) $valueRaw, 2);
            $key = "{$reporter->id}|{$partner->id}|{$product->id}|{$source->id}|{$year}|{$tradeType}";

            if (isset($seenInFile[$key]) && $seenInFile[$key] === $valueUsd) {
                $summary['duplicate']++;
                $previewRows[] = [
                    'line' => $lineNum,
                    'status' => 'duplicate',
                    'message' => 'Duplikat identik di dalam file yang sama',
                    'raw' => compact('reporterName', 'partnerName', 'hsCode', 'year', 'tradeType', 'valueRaw', 'sourceName'),
                ];

                continue;
            }
            $seenInFile[$key] = $valueUsd;

            $existing = TradeRecord::where([
                'reporter_country_id' => $reporter->id,
                'partner_country_id' => $partner->id,
                'product_id' => $product->id,
                'data_source_id' => $source->id,
                'year' => $year,
                'trade_type' => $tradeType,
            ])->first();

            if ($existing) {
                $latest = $existing->versions()->first();
                if ($latest && (float) $latest->value_usd === $valueUsd && $latest->status !== TradeRecordVersion::STATUS_REJECTED) {
                    $summary['duplicate']++;
                    $previewRows[] = [
                        'line' => $lineNum,
                        'status' => 'duplicate',
                        'message' => "Duplikat identik dengan data di database (v{$latest->version_number}, {$latest->status})",
                        'raw' => compact('reporterName', 'partnerName', 'hsCode', 'year', 'tradeType', 'valueRaw', 'sourceName'),
                    ];

                    continue;
                }

                $summary['revision']++;
                $previewRows[] = [
                    'line' => $lineNum,
                    'status' => 'revision',
                    'message' => 'Usulan revisi atas data yang sudah ada (nilai sebelumnya: USD '.number_format((float) ($latest?->value_usd ?? 0), 2).')',
                    'payload' => [
                        'reporter_country_id' => $reporter->id,
                        'partner_country_id' => $partner->id,
                        'product_id' => $product->id,
                        'data_source_id' => $source->id,
                        'year' => $year,
                        'trade_type' => $tradeType,
                        'value_usd' => $valueUsd,
                    ],
                    'raw' => compact('reporterName', 'partnerName', 'hsCode', 'year', 'tradeType', 'valueRaw', 'sourceName'),
                ];

                continue;
            }

            $summary['new']++;
            $previewRows[] = [
                'line' => $lineNum,
                'status' => 'new',
                'message' => 'Data baru siap disimpan',
                'payload' => [
                    'reporter_country_id' => $reporter->id,
                    'partner_country_id' => $partner->id,
                    'product_id' => $product->id,
                    'data_source_id' => $source->id,
                    'year' => $year,
                    'trade_type' => $tradeType,
                    'value_usd' => $valueUsd,
                ],
                'raw' => compact('reporterName', 'partnerName', 'hsCode', 'year', 'tradeType', 'valueRaw', 'sourceName'),
            ];
        }

        return [
            'filename' => $file->getClientOriginalName(),
            'file_hash' => $fileHash,
            'summary' => $summary,
            'rows' => $previewRows,
        ];
    }

    public function commitImportPreview(User $user, array $previewData, ?string $ip = null): ImportBatch
    {
        return DB::transaction(function () use ($user, $previewData, $ip) {
            if (ImportBatch::where('file_hash', $previewData['file_hash'])->exists()) {
                throw ValidationException::withMessages([
                    'file' => 'Batch file ini sudah pernah disimpan sebelumnya.',
                ]);
            }

            $summary = $previewData['summary'];
            $batch = ImportBatch::create([
                'uploaded_by' => $user->id,
                'filename' => $previewData['filename'],
                'file_hash' => $previewData['file_hash'],
                'total_rows' => $summary['total'],
                'valid_rows' => $summary['new'] + $summary['revision'],
                'duplicate_rows' => $summary['duplicate'],
                'error_rows' => $summary['error'],
                'status' => 'committed',
            ]);

            foreach ($previewData['rows'] as $row) {
                if (! in_array($row['status'], ['new', 'revision'], true) || empty($row['payload'])) {
                    continue;
                }

                $p = $row['payload'];
                $existing = TradeRecord::where([
                    'reporter_country_id' => $p['reporter_country_id'],
                    'partner_country_id' => $p['partner_country_id'],
                    'product_id' => $p['product_id'],
                    'data_source_id' => $p['data_source_id'],
                    'year' => $p['year'],
                    'trade_type' => $p['trade_type'],
                ])->lockForUpdate()->first();

                if ($existing) {
                    $this->createRevisionVersion($existing, $user, (float) $p['value_usd'], "Import batch #{$batch->id} ({$batch->filename})", $batch->id, $ip);
                } else {
                    $record = TradeRecord::create([
                        'reporter_country_id' => $p['reporter_country_id'],
                        'partner_country_id' => $p['partner_country_id'],
                        'product_id' => $p['product_id'],
                        'data_source_id' => $p['data_source_id'],
                        'year' => $p['year'],
                        'trade_type' => $p['trade_type'],
                        'lock_version' => 1,
                    ]);

                    TradeRecordVersion::create([
                        'trade_record_id' => $record->id,
                        'version_number' => 1,
                        'value_usd' => (float) $p['value_usd'],
                        'status' => TradeRecordVersion::STATUS_PENDING,
                        'change_type' => TradeRecordVersion::CHANGE_CREATE,
                        'submission_note' => "Import batch #{$batch->id} ({$batch->filename})",
                        'import_batch_id' => $batch->id,
                        'submitted_by' => $user->id,
                    ]);
                }
            }

            AuditLog::record(
                $user->id,
                'upload_csv',
                "Menyimpan batch import '{$batch->filename}': {$batch->valid_rows} valid, {$batch->duplicate_rows} duplikat dilewati, {$batch->error_rows} error.",
                $batch,
                $summary,
                $ip
            );

            return $batch;
        });
    }

    public function approveVersion(User $verifier, TradeRecordVersion $version, ?string $ip = null): TradeRecordVersion
    {
        if (! $verifier->isVerifikator()) {
            throw new RuntimeException('Hanya Verifikator yang dapat menyetujui data.');
        }

        if ($version->submitted_by === $verifier->id) {
            throw new RuntimeException('Pengguna tidak diperbolehkan menyetujui data yang diajukannya sendiri.');
        }

        if ($version->status !== TradeRecordVersion::STATUS_PENDING) {
            throw new RuntimeException('Hanya data berstatus Pending Verification yang dapat disetujui.');
        }

        return DB::transaction(function () use ($verifier, $version, $ip) {
            $version->update([
                'status' => TradeRecordVersion::STATUS_APPROVED,
                'verified_by' => $verifier->id,
                'verified_at' => now(),
                'rejection_reason' => null,
            ]);

            $record = TradeRecord::whereKey($version->trade_record_id)->lockForUpdate()->firstOrFail();
            $record->update([
                'current_approved_version_id' => $version->id,
                'lock_version' => $record->lock_version + 1,
            ]);

            $this->invalidateDashboardCache();

            AuditLog::record(
                $verifier->id,
                'approve',
                "Menyetujui TradeRecord #{$record->id} v{$version->version_number} (USD ".number_format((float) $version->value_usd, 2).')',
                $version,
                ['trade_record_id' => $record->id, 'version_number' => $version->version_number],
                $ip
            );

            return $version;
        });
    }

    public function rejectVersion(User $verifier, TradeRecordVersion $version, string $reason, ?string $ip = null): TradeRecordVersion
    {
        if (! $verifier->isVerifikator()) {
            throw new RuntimeException('Hanya Verifikator yang dapat menolak data.');
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'Alasan penolakan wajib diisi.',
            ]);
        }

        if ($version->status !== TradeRecordVersion::STATUS_PENDING) {
            throw new RuntimeException('Hanya data berstatus Pending Verification yang dapat ditolak.');
        }

        return DB::transaction(function () use ($verifier, $version, $reason, $ip) {
            $version->update([
                'status' => TradeRecordVersion::STATUS_REJECTED,
                'rejection_reason' => trim($reason),
                'verified_by' => $verifier->id,
                'verified_at' => now(),
            ]);

            AuditLog::record(
                $verifier->id,
                'reject',
                "Menolak TradeRecord #{$version->trade_record_id} v{$version->version_number}: {$reason}",
                $version,
                ['trade_record_id' => $version->trade_record_id, 'reason' => $reason],
                $ip
            );

            return $version;
        });
    }

    protected function parseCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if (! $handle) {
            return [];
        }

        $header = null;
        $rows = [];
        while (($line = fgetcsv($handle)) !== false) {
            if ($line === [null] || count(array_filter($line, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            if ($header === null) {
                $header = array_map(fn ($h) => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', $h))), $line);

                continue;
            }
            $assoc = [];
            foreach ($header as $i => $col) {
                $assoc[$col] = $line[$i] ?? '';
            }
            $rows[] = $assoc;
        }
        fclose($handle);

        return $rows;
    }

    protected function parseXlsx(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages([
                'file' => 'Ekstensi PHP ZipArchive tidak aktif untuk membaca XLSX. Gunakan format CSV.',
            ]);
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'File XLSX tidak dapat dibuka.']);
        }

        $sharedStrings = [];
        if (($ssXml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $xml = simplexml_load_string($ssXml);
            foreach ($xml->si as $si) {
                $text = '';
                if (isset($si->t)) {
                    $text = (string) $si->t;
                } elseif (isset($si->r)) {
                    foreach ($si->r as $r) {
                        $text .= (string) $r->t;
                    }
                }
                $sharedStrings[] = $text;
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheetXml === false) {
            return [];
        }

        $xml = simplexml_load_string($sheetXml);
        $rawRows = [];
        foreach ($xml->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $type = (string) $c['t'];
                $val = (string) $c->v;
                if ($type === 's') {
                    $val = $sharedStrings[(int) $val] ?? '';
                }
                $cells[] = $val;
            }
            $rawRows[] = $cells;
        }

        if (count($rawRows) < 2) {
            return [];
        }

        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $rawRows[0]);
        $rows = [];
        for ($i = 1; $i < count($rawRows); $i++) {
            $assoc = [];
            foreach ($header as $idx => $col) {
                $assoc[$col] = $rawRows[$i][$idx] ?? '';
            }
            $rows[] = $assoc;
        }

        return $rows;
    }
}
