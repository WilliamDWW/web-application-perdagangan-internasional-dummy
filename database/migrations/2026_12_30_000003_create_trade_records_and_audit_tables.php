<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_country_id')->constrained('countries')->restrictOnDelete();
            $table->foreignId('partner_country_id')->constrained('countries')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('data_source_id')->constrained('data_sources')->restrictOnDelete();
            $table->unsignedSmallInteger('year')->index();
            $table->string('trade_type', 10)->index(); // Export | Import
            $table->unsignedBigInteger('current_approved_version_id')->nullable()->index();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();

            $table->unique(
                ['reporter_country_id', 'partner_country_id', 'product_id', 'data_source_id', 'year', 'trade_type'],
                'trade_records_natural_key_unique'
            );
            $table->index(['year', 'trade_type'], 'trade_records_year_type_idx');
            $table->index(['reporter_country_id', 'partner_country_id', 'year'], 'trade_records_countries_year_idx');
        });

        Schema::create('trade_record_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_record_id')->constrained('trade_records')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->decimal('value_usd', 18, 2);
            $table->string('status', 20)->default('pending')->index(); // pending | approved | rejected
            $table->string('change_type', 20)->default('create'); // create | revision
            $table->text('submission_note')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('import_batch_id')->nullable()->constrained('import_batches')->nullOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['trade_record_id', 'version_number'], 'trade_record_versions_unique');
            $table->index(['status', 'created_at'], 'trade_record_versions_status_created_idx');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 60)->index();
            $table->string('auditable_type', 120)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->text('description');
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['auditable_type', 'auditable_id'], 'audit_logs_auditable_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('trade_record_versions');
        Schema::dropIfExists('trade_records');
    }
};
