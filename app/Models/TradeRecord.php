<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TradeRecord extends Model
{
    public const TYPE_EXPORT = 'Export';

    public const TYPE_IMPORT = 'Import';

    protected $fillable = [
        'reporter_country_id',
        'partner_country_id',
        'product_id',
        'data_source_id',
        'year',
        'trade_type',
        'current_approved_version_id',
        'lock_version',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'lock_version' => 'integer',
        ];
    }

    public function reporterCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'reporter_country_id');
    }

    public function partnerCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'partner_country_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }

    public function currentApprovedVersion(): BelongsTo
    {
        return $this->belongsTo(TradeRecordVersion::class, 'current_approved_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(TradeRecordVersion::class)->orderByDesc('version_number');
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(TradeRecordVersion::class)->latestOfMany('version_number');
    }
}
