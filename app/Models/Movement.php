<?php

namespace App\Models;

use App\Enums\MovementType;
use App\Models\Concerns\KeepsActorName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'batch', 'item_id', 'site_id', 'stock_level_id', 'stock_place_id', 'user_id', 'user_name', 'type', 'quantity', 'on_hand_after',
    'from_label', 'to_label', 'reference', 'note', 'reverses_id', 'created_at',
])]
class Movement extends Model
{
    use KeepsActorName;

    /** The user and the name kept for them; see KeepsActorName. */
    public const ACTOR = ['user_id', 'user_name'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'created_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function stockLevel(): BelongsTo
    {
        return $this->belongsTo(StockLevel::class);
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(StockPlace::class, 'stock_place_id');
    }

    /** Custom fields asked when this stock moved. */
    public function fieldEntries(): MorphMany
    {
        return $this->morphMany(FieldEntry::class, 'subject');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reverses(): BelongsTo
    {
        return $this->belongsTo(Movement::class, 'reverses_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(Movement::class, 'reverses_id');
    }

    public function number(): string
    {
        return 'MV-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Tables show quantity unsigned beside its tag; adjustments, reversals and
     * moves keep their sign because the tag alone does not say which way they went.
     */
    public function displayQuantity(): string
    {
        return match ($this->type) {
            MovementType::Adjust, MovementType::Reversal, MovementType::Move => ($this->quantity > 0 ? '+' : '−').abs($this->quantity),
            default => (string) abs($this->quantity),
        };
    }

    /** Where it happened: "A-04", or "A-04 → B-01" for stock moved between places. */
    public function whereLabel(): string
    {
        if ($this->type === MovementType::Move) {
            return ($this->from_label ?? '?').' → '.($this->to_label ?? '?');
        }

        return $this->to_label ?? $this->from_label ?? '';
    }

    /** "Today 14:02", "5 Aug 16:11" */
    public function whenLabel(): string
    {
        return $this->created_at->isToday()
            ? 'Today '.$this->created_at->format('H:i')
            : $this->created_at->format('j M H:i');
    }

    public function isReversible(): bool
    {
        return $this->type !== MovementType::Reversal && ! $this->reversal()->exists();
    }
}
