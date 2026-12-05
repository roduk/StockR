<?php

namespace App\Models;

use App\Models\Concerns\KeepsActorName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** One optic, by serial number. Removed optics keep their row for history. */
#[Fillable(['network_part_id', 'site_id', 'shelf_id', 'serial', 'removed_at', 'last_seen_at', 'created_by', 'created_by_name'])]
class OpticUnit extends Model
{
    use KeepsActorName;

    /** The user and the name kept for them; see KeepsActorName. */
    public const ACTOR = ['created_by', 'created_by_name'];

    /** Placeholder serials given to optics counted before serials were recorded. */
    public const PLACEHOLDER = 'NOSERIAL-';

    protected function casts(): array
    {
        return ['removed_at' => 'datetime', 'last_seen_at' => 'datetime'];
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function fieldEntries(): MorphMany
    {
        return $this->morphMany(FieldEntry::class, 'subject');
    }

    public function scopeInStock(Builder $query): void
    {
        $query->whereNull('removed_at');
    }

    public function shelfLabel(): string
    {
        return $this->shelf?->code ?? 'loose';
    }

    public function hasPlaceholderSerial(): bool
    {
        return str_starts_with($this->serial, self::PLACEHOLDER);
    }

    /** Serials compare without spaces and in capitals, the way labels print them. */
    public static function normalise(string $serial): string
    {
        return strtoupper(preg_replace('/\s+/', '', $serial));
    }
}
