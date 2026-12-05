<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

#[Fillable(['site_id', 'name', 'purpose'])]
class Room extends Model
{
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function shelves(): HasMany
    {
        return $this->hasMany(Shelf::class)->orderBy('code');
    }

    public function containers(): HasManyThrough
    {
        return $this->hasManyThrough(Container::class, Shelf::class);
    }

    /** Stock kept straight in this room, on no shelf. */
    public function places(): HasMany
    {
        return $this->hasMany(StockPlace::class);
    }

    /** "Hall A · network" */
    public function label(): string
    {
        return $this->purpose ? $this->name.' · '.$this->purpose : $this->name;
    }

    /** The oldest shelf count in the room; a room is only as counted as its least recent shelf. */
    public function lastCountedAt(): ?Carbon
    {
        $shelves = $this->relationLoaded('shelves') ? $this->shelves : $this->shelves()->get();

        if ($shelves->isEmpty() || $shelves->contains(fn ($shelf) => $shelf->last_counted_at === null)) {
            return null;
        }

        return $shelves->min('last_counted_at');
    }
}
