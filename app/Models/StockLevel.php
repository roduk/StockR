<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['item_id', 'site_id', 'room_id', 'shelf_id', 'container_id', 'on_hand', 'low_stock_at', 'last_counted_at'])]
class StockLevel extends Model
{
    protected function casts(): array
    {
        return ['last_counted_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** Set when the place holding the most is straight in a room, with no shelf. */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function shelf(): BelongsTo
    {
        return $this->belongsTo(Shelf::class);
    }

    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class);
    }

    /** Where this site's stock sits. The level's own shelf and container name the place holding the most. */
    public function places(): HasMany
    {
        return $this->hasMany(StockPlace::class);
    }

    /** "A-04-1", the shelf code when there is no container, the room name with no shelf, "loose" on a mobile site. */
    public function code(): string
    {
        return $this->container?->code ?? $this->shelf?->code ?? $this->room?->name ?? 'loose';
    }

    /** "Hall A · A-04 · A-04-1" */
    public function path(): string
    {
        if (! $this->shelf) {
            return $this->room ? $this->room->name.' · no shelf' : 'no rooms · loose';
        }

        return collect([$this->shelf->room?->name, $this->shelf->code, $this->container?->code])->filter()->join(' · ');
    }

    /** "Hall A · A-04-1", the shortest path a person can walk to. */
    public function shortPath(): string
    {
        if (! $this->shelf) {
            return $this->room?->name ?? 'loose';
        }

        return collect([$this->shelf->room?->name, $this->code()])->filter()->join(' · ');
    }

    public function isZero(): bool
    {
        return $this->on_hand <= 0;
    }

    public function isLow(): bool
    {
        return $this->on_hand <= $this->low_stock_at;
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isZero() => 'Out of stock',
            $this->isLow() => 'Low stock',
            default => 'In stock',
        };
    }

    public function figureClass(): string
    {
        return match (true) {
            $this->isZero() => 'in-stock in-stock-zero',
            $this->isLow() => 'in-stock in-stock-low',
            default => 'in-stock',
        };
    }

    /** Status colour: In stock reads as good, low and empty as warnings. */
    public function statusTag(): string
    {
        return match (true) {
            $this->isZero() => 'tag-danger',
            $this->isLow() => 'tag-warning',
            default => 'tag-good',
        };
    }
}
