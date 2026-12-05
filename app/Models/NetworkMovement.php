<?php

namespace App\Models;

use App\Enums\MovementType;
use App\Enums\NetworkCategory;
use App\Models\Concerns\KeepsActorName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'batch', 'network_part_id', 'network_stock_id', 'optic_unit_id', 'site_id', 'user_id', 'user_name', 'type', 'quantity', 'on_hand_after',
    'shelf_label', 'serial', 'reference', 'note', 'reverses_id', 'created_at',
])]
class NetworkMovement extends Model
{
    use KeepsActorName;

    /** The user and the name kept for them; see KeepsActorName. */
    public const ACTOR = ['user_id', 'user_name'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['type' => MovementType::class, 'created_at' => 'datetime'];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(NetworkPart::class, 'network_part_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(NetworkStock::class, 'network_stock_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OpticUnit::class, 'optic_unit_id');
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

    public function reversal(): HasOne
    {
        return $this->hasOne(NetworkMovement::class, 'reverses_id');
    }

    /** "+4", "−3" */
    public function signedQuantity(): string
    {
        return ($this->quantity > 0 ? '+' : '−').abs($this->quantity);
    }

    public function before(): int
    {
        return $this->on_hand_after - $this->quantity;
    }

    public function isReversible(): bool
    {
        // An optic change is undone optic by optic; a count without a serial cannot be.
        $countedOptics = $this->optic_unit_id === null && $this->part?->category === NetworkCategory::Optic;

        return ! $countedOptics && ! in_array($this->type, [MovementType::Reversal, MovementType::Move], true) && ! $this->reversal()->exists();
    }
}
