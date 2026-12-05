<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['network_part_id', 'site_id', 'shelf_id', 'on_hand', 'last_counted_at'])]
class NetworkStock extends Model
{
    protected function casts(): array
    {
        return ['last_counted_at' => 'datetime'];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(NetworkPart::class, 'network_part_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function shelf(): BelongsTo
    {
        return $this->belongsTo(Shelf::class);
    }

    public function shelfLabel(): string
    {
        return $this->shelf?->code ?? 'loose';
    }
}
