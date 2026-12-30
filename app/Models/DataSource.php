<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DataSource extends Model
{
    protected $fillable = ['code', 'name', 'priority', 'is_active'];

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function tradeRecords(): HasMany
    {
        return $this->hasMany(TradeRecord::class);
    }
}
