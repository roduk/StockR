<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['shelf_id', 'code', 'holds', 'last_counted_at'])]
class Container extends Model
{
    protected function casts(): array
    {
        return ['last_counted_at' => 'datetime'];
    }

    public function shelf(): BelongsTo
    {
        return $this->belongsTo(Shelf::class);
    }

    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function places(): HasMany
    {
        return $this->hasMany(StockPlace::class);
    }
}
