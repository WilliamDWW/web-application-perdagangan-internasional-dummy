<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TradeRecordVersion extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const CHANGE_CREATE = 'create';

    public const CHANGE_REVISION = 'revision';

    protected $fillable = [
        'trade_record_id',
        'version_number',
        'value_usd',
        'status',
        'change_type',
        'submission_note',
        'rejection_reason',
        'import_batch_id',
        'submitted_by',
        'verified_by',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'value_usd' => 'decimal:2',
            'verified_at' => 'datetime',
        ];
    }

    public function tradeRecord(): BelongsTo
    {
        return $this->belongsTo(TradeRecord::class);
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
