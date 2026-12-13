<?php

namespace App\Models;

use App\Models\Concerns\KeepsActorName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stock held back at a site: still in stock, but not free to check out or move away. */
#[Fillable(['item_id', 'site_id', 'quantity', 'note', 'user_id', 'user_name'])]
class Reservation extends Model
{
    use KeepsActorName;

    public const ACTOR = ['user_id', 'user_name'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** How many of an item are reserved at a site. */
    public static function heldAt(int $itemId, int $siteId): int
    {
        return (int) self::where(['item_id' => $itemId, 'site_id' => $siteId])->sum('quantity');
    }

    /** @return array{id: int, itemId: int, siteId: int, quantity: int, note: ?string, userName: ?string, createdAt: string} */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'itemId' => $this->item_id,
            'siteId' => $this->site_id,
            'quantity' => $this->quantity,
            'note' => $this->note,
            'userName' => $this->actorName(),
            'createdAt' => $this->created_at->toIso8601String(),
        ];
    }
}
