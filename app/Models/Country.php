<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Country extends Model
{
    protected $fillable = ['code', 'name'];

    public function reportedTrades(): HasMany
    {
        return $this->hasMany(TradeRecord::class, 'reporter_country_id');
    }

    public function partnerTrades(): HasMany
    {
        return $this->hasMany(TradeRecord::class, 'partner_country_id');
    }
}
