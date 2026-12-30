<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\DataSource;
use App\Models\Product;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;
use App\Services\TradeDashboardService;
use App\Services\TradeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TradeSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_viewer_cannot_access_operator_routes_or_mutate_via_api(): void
    {
        $viewer = User::where('email', 'viewer@kemlu.go.id')->firstOrFail();

        $this->actingAs($viewer)
            ->get('/trades/create')
            ->assertStatus(403);

        // Simulasi Problem #3: Viewer mencoba mengakses API untuk mengubah data
        $this->actingAs($viewer)
            ->postJson('/api/trades', [
                'reporter_country_id' => 1,
                'partner_country_id' => 2,
                'product_id' => 1,
                'data_source_id' => 1,
                'year' => 2024,
                'trade_type' => 'Export',
                'value_usd' => 999999,
            ])
            ->assertStatus(403);
    }

    public function test_duplicate_file_upload_is_blocked_by_hash(): void
    {
        // Simulasi Problem #1: Operator mengunggah file yang sama dua kali
        $operator = User::where('email', 'operator1@kemlu.go.id')->firstOrFail();
        $csvContent = "reporter,partner,hs_code,year,trade_type,value_usd,source\nIndonesia,Singapore,1511,2024,Export,475000,Trade Map\n";

        $file1 = UploadedFile::fake()->createWithContent('batch1.csv', $csvContent);
        $this->actingAs($operator)
            ->post('/trades/import/preview', ['file' => $file1])
            ->assertStatus(200);

        $this->actingAs($operator)
            ->post('/trades/import/commit')
            ->assertRedirect('/trades');

        $file2 = UploadedFile::fake()->createWithContent('batch1_copy.csv', $csvContent);
        $this->actingAs($operator)
            ->post('/trades/import/preview', ['file' => $file2])
            ->assertSessionHasErrors('file');
    }

    public function test_concurrent_update_by_two_operators_is_blocked_by_optimistic_locking(): void
    {
        // Simulasi Problem #2: Dua operator memperbarui data yang sama dalam waktu hampir bersamaan
        $op1 = User::where('email', 'operator1@kemlu.go.id')->firstOrFail();
        $op2 = User::where('email', 'operator2@kemlu.go.id')->firstOrFail();
        $record = TradeRecord::firstOrFail();
        $initialLockVersion = $record->lock_version;

        // Operator 1 berhasil menyimpan revisi (lock_version naik)
        $this->actingAs($op1)
            ->post("/trades/{$record->id}/revise", [
                'value_usd' => 900000,
                'lock_version' => $initialLockVersion,
                'submission_note' => 'Revisi Operator 1',
            ])
            ->assertRedirect("/trades/{$record->id}");

        // Operator 2 mengirim revisi dengan lock_version lama -> ditolak dengan error conflict
        $this->actingAs($op2)
            ->post("/trades/{$record->id}/revise", [
                'value_usd' => 910000,
                'lock_version' => $initialLockVersion,
                'submission_note' => 'Revisi Operator 2',
            ])
            ->assertSessionHasErrors('conflict');
    }

    public function test_revision_does_not_overwrite_published_data_until_approved_and_invalidates_dashboard_cache(): void
    {
        // Simulasi Problem #5: Dashboard cache ter-update otomatis setelah approval
        $op1 = User::where('email', 'operator1@kemlu.go.id')->firstOrFail();
        $verifikator = User::where('email', 'verifikator@kemlu.go.id')->firstOrFail();
        $dashboardService = app(TradeDashboardService::class);

        $beforeMetrics = $dashboardService->getMetrics();
        $beforeExport = $beforeMetrics['summary']['total_export'];

        $indonesia = Country::where('name', 'Indonesia')->firstOrFail();
        $germany = Country::where('name', 'Germany')->firstOrFail();
        $product = Product::where('hs_code', '2701')->firstOrFail();
        $source = DataSource::where('name', 'Trade Map')->firstOrFail();

        $this->actingAs($op1)->post('/trades', [
            'reporter_country_id' => $indonesia->id,
            'partner_country_id' => $germany->id,
            'product_id' => $product->id,
            'data_source_id' => $source->id,
            'year' => 2024,
            'trade_type' => 'Export',
            'value_usd' => 100000,
        ]);

        $pendingVersion = TradeRecordVersion::where('status', TradeRecordVersion::STATUS_PENDING)
            ->orderByDesc('id')
            ->firstOrFail();

        // Sebelum disetujui, dashboard belum berubah
        $midMetrics = $dashboardService->getMetrics();
        $this->assertEquals($beforeExport, $midMetrics['summary']['total_export']);

        // Setelah disetujui, cache di-invalidate dan total ekspor bertambah 100.000
        $this->actingAs($verifikator)
            ->post("/verifications/{$pendingVersion->id}/approve")
            ->assertSessionHasNoErrors();

        $afterMetrics = $dashboardService->getMetrics();
        $this->assertEquals($beforeExport + 100000, $afterMetrics['summary']['total_export']);
    }

    public function test_rest_api_filters_published_data(): void
    {
        $response = $this->getJson('/api/trades?reporter=Indonesia&partner=Japan&tahun=2024&hs_code=2701');
        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(2, 'data');
    }

    public function test_ai_assistant_distinguishes_answerable_and_unanswerable_questions(): void
    {
        $viewer = User::where('email', 'viewer@kemlu.go.id')->firstOrFail();

        $this->actingAs($viewer)
            ->postJson('/ai-assistant/ask', ['question' => 'Berapa nilai ekspor Indonesia ke Jepang pada 2024?'])
            ->assertStatus(200)
            ->assertJsonPath('answerable', true)
            ->assertJsonPath('verification_status', 'VERIFIED_AGAINST_DB')
            ->assertJsonPath('evidence.total_usd', 750000);

        $this->actingAs($viewer)
            ->postJson('/ai-assistant/ask', ['question' => 'Berapa nilai ekspor Indonesia ke Brazil pada 2025?'])
            ->assertStatus(200)
            ->assertJsonPath('answerable', false)
            ->assertJsonPath('verification_status', 'INSUFFICIENT_DATA');
    }
}
