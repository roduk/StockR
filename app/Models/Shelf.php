<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['room_id', 'code', 'holds', 'last_counted_at'])]
class Shelf extends Model
{
    protected function casts(): array
    {
        return ['last_counted_at' => 'datetime'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function containers(): HasMany
    {
        return $this->hasMany(Container::class)->orderBy('code');
    }

    /** Stock sitting on the shelf directly plus everything in its containers. */
    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function places(): HasMany
    {
        return $this->hasMany(StockPlace::class);
    }
}
