<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Some of a site's stock of one part, on one shelf, in one container, or
 * straight in a room (room_id, no shelf). A place with neither is loose
 * stock on a site without rooms.
 */
#[Fillable(['stock_level_id', 'room_id', 'shelf_id', 'container_id', 'on_hand', 'last_counted_at'])]
class StockPlace extends Model
{
    protected function casts(): array
    {
        return ['last_counted_at' => 'datetime'];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(StockLevel::class, 'stock_level_id');
    }

    /** Set only for stock straight in a room; a shelf place finds its room through the shelf. */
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

    /** "A-04-1", the shelf code when there is no container, the room name with no shelf, "loose" without a room. */
    public function code(): string
    {
        return $this->container?->code ?? $this->shelf?->code ?? $this->room?->name ?? 'loose';
    }

    /** "Hall A › A-04 › A-04-1" */
    public function path(): string
    {
        if (! $this->shelf) {
            return $this->room?->name ?? 'Loose';
        }

        return collect([$this->shelf->room?->name, $this->shelf->code, $this->container?->code])->filter()->join(' › ');
    }

    /** The key a check-in line uses for this place: "shelf-4", "container-9", "room-2", "loose". */
    public function token(): string
    {
        return match (true) {
            $this->container_id !== null => 'container-'.$this->container_id,
            $this->shelf_id !== null => 'shelf-'.$this->shelf_id,
            $this->room_id !== null => 'room-'.$this->room_id,
            default => 'loose',
        };
    }
}
