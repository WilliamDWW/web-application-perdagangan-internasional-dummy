<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = ['hs_code', 'name'];

    public function tradeRecords(): HasMany
    {
        return $this->hasMany(TradeRecord::class);
    }
}
