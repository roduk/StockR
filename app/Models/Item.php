<?php

namespace App\Models;

use App\Enums\FieldType;
use App\Models\Concerns\KeepsActorName;
use App\Support\Sku;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;
use Throwable;

#[Fillable([
    'name', 'sku', 'item_type_id', 'manufacturer_id', 'description', 'tracking', 'barcode', 'thumb_label', 'low_stock_at', 'created_by', 'created_by_name',
])]
class Item extends Model
{
    use HasFactory, KeepsActorName, Searchable;

    /** The user and the name kept for them; see KeepsActorName. */
    public const ACTOR = ['created_by', 'created_by_name'];

    public function type(): BelongsTo
    {
        return $this->belongsTo(ItemType::class, 'item_type_id');
    }

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->orderBy('name');
    }

    /**
     * Replaces the item's tags. A change counts as a change to the item, so
     * it shows up for API clients following updatedAt.
     *
     * @param  list<int>  $ids
     */
    public function setTags(array $ids): void
    {
        $changes = $this->tags()->sync($ids);

        if (array_filter($changes)) {
            $this->touch();
        }

        $this->unsetRelation('tags');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ItemPhoto::class)->orderBy('position');
    }

    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(Movement::class);
    }

    public function fieldValues(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    /** True when no site holds any of it, so it can be deleted for good. */
    public function isOutEverywhere(): bool
    {
        return ! $this->stockLevels()->where('on_hand', '>', 0)->exists();
    }

    /**
     * Deletes the item with its stock rows, movement history, field values
     * and photos. Only for an item no site holds; the caller checks.
     */
    public function deleteForGood(): void
    {
        DB::transaction(function () {
            $movements = $this->movements()->pluck('id');

            FieldEntry::where('subject_type', (new Movement)->getMorphClass())->whereIn('subject_id', $movements)->delete();
            // Undo rows point at the rows they undid; let go first so either can go.
            Movement::whereIn('id', $movements)->update(['reverses_id' => null]);
            Movement::whereIn('id', $movements)->delete();
            $this->stockLevels()->delete();
            $this->reservations()->delete();
            $this->tags()->detach();
            $this->delete();
        });

        Storage::disk('public')->deleteDirectory('items/'.$this->id);
    }

    /**
     * A new item copied from this one under a new name: type, manufacturer,
     * description, tracking, low stock level, custom field values and photos.
     * It gets the next generated SKU and holds no stock. The barcode is not
     * copied, since a scan must find one item; nor are values of fields that
     * must be unique for the type.
     */
    public function duplicate(string $name, User $user): self
    {
        $copy = DB::transaction(function () use ($name, $user) {
            $copy = $this->replicate(['sku', 'barcode', 'thumb_label', 'created_by', 'created_by_name']);
            $copy->fill([
                'name' => $name,
                'sku' => Sku::next(),
                'created_by' => $user->id,
                'created_by_name' => $user->name,
            ]);
            $copy->save();

            $unique = $this->type?->placements()->filter(fn ($placement) => $placement->unique_per_type)->pluck('custom_field_id')->all() ?? [];

            foreach ($this->fieldValues()->whereNotIn('custom_field_id', $unique)->get() as $value) {
                $copy->fieldValues()->create(['custom_field_id' => $value->custom_field_id, 'value' => $value->value]);
            }

            $copy->tags()->sync($this->tags()->pluck('tags.id'));

            return $copy;
        });

        // Files are copied after the rows commit; a missing file is skipped, not fatal.
        $disk = Storage::disk('public');
        foreach ($this->photos as $photo) {
            if (! $disk->exists($photo->path)) {
                continue;
            }

            $path = 'items/'.$copy->id.'/'.Str::random(8).'-'.basename($photo->path);
            $disk->copy($photo->path, $path);
            $copy->photos()->create(['path' => $path, 'label' => $photo->label, 'position' => $photo->position]);
        }

        $copy->unsetRelation('fieldValues')->searchable();

        return $copy;
    }

    /** Narrows a query to parts matching a typed term, through the search index. */
    public function scopeMatching(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        return $term === '' ? $query : $query->whereIn('items.id', static::searchIds($term));
    }

    /**
     * Ids of parts matching a typed term, best match first. If the search
     * server cannot be reached the database is searched instead, more slowly.
     *
     * @return list<int>
     */
    public static function searchIds(string $term, int $limit = 500): array
    {
        try {
            return static::search($term)->take($limit)->keys()->map(fn ($id) => (int) $id)->values()->all();
        } catch (Throwable $e) {
            report($e);

            return static::query()->likeTerm($term)->limit($limit)->pluck('id')->all();
        }
    }

    /**
     * The few best matches for a finder box, in the search index's order.
     *
     * @param  (callable(Builder): mixed)|null  $constrain  extra conditions and eager loads
     */
    public static function topMatches(string $term, int $limit = 5, ?callable $constrain = null): Collection
    {
        $term = trim($term);

        if ($term === '') {
            return collect();
        }

        $ids = static::searchIds($term, 50);
        $query = static::query()->whereIn('items.id', $ids);

        if ($constrain) {
            $constrain($query);
        }

        $rank = array_flip($ids);

        return $query->get()->sortBy(fn (self $item) => $rank[$item->id] ?? PHP_INT_MAX)->take($limit)->values();
    }

    /** The plain database search, used when the search server is down. */
    public function scopeLikeTerm(Builder $query, string $term): Builder
    {
        return $query->where(fn ($inner) => $inner
            ->where('items.name', 'like', "%{$term}%")
            ->orWhere('items.sku', 'like', "%{$term}%")
            ->orWhere('items.barcode', 'like', '%'.str_replace(' ', '', $term).'%')
            ->orWhere('items.barcode', 'like', "%{$term}%"));
    }

    /** What the search index holds for a part: codes, names and custom field values. */
    public function toSearchableArray(): array
    {
        $this->loadMissing('type', 'manufacturer', 'fieldValues.field');

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'barcode' => (string) $this->barcode,
            'barcode_compact' => str_replace(' ', '', (string) $this->barcode),
            'name' => $this->name,
            'manufacturer' => (string) $this->manufacturer?->name,
            'type' => (string) $this->type?->name,
            'details' => $this->fieldValues
                ->reject(fn ($value) => $value->field?->type === FieldType::Checkbox)
                ->map(fn ($value) => is_array($decoded = json_decode((string) $value->value, true)) ? implode(' ', $decoded) : $value->value)
                ->filter()
                ->join(' · '),
            'description' => (string) $this->description,
        ];
    }

    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return $query->with('type', 'manufacturer', 'fieldValues.field');
    }

    /** Matches a scanned value against barcode (spaces ignored) or SKU. */
    public static function findByCode(string $code): ?self
    {
        $code = trim($code);

        return static::query()
            ->whereRaw("replace(barcode, ' ', '') = ?", [str_replace(' ', '', $code)])
            ->orWhereRaw('lower(sku) = ?', [mb_strtolower($code)])
            ->first();
    }

    /** "Transceiver · Cisco" */
    public function subtitle(): string
    {
        return collect([$this->type?->name, $this->manufacturer?->name])->filter()->join(' · ');
    }

    /** Short caption for the hatched placeholder thumbnail, two lines at most. */
    public function thumbLines(): array
    {
        // Generated SKUs all share a prefix, so those fall back to the part name.
        $label = $this->thumb_label ?: (Sku::isGenerated($this->sku)
            ? Str::of($this->name)->before(' ')->limit(6, '')->toString()
            : Str::of($this->sku)->before('-')->toString());

        return array_slice(explode('|', $label), 0, 2);
    }

    public function isSerialised(): bool
    {
        return $this->tracking === 'serial';
    }

    /** Custom field values keyed by field id, as the edit form holds them. */
    public function fieldValueMap(): array
    {
        return $this->fieldValues->mapWithKeys(fn ($value) => [$value->custom_field_id => $value->value])->all();
    }

    /**
     * The type's fields with this item's values, in field-list order, leaving
     * out fields hidden by their conditions or by "hidden if empty".
     *
     * Grouped by section: loose fields under null, group fields under their group's heading.
     *
     * @return Collection<int, array{heading: ?string, rows: Collection}>
     */
    public function presentedFields(): Collection
    {
        if (! $this->type) {
            return collect();
        }

        $values = $this->fieldValueMap();
        $decoded = collect($values)->map(fn ($value) => str_starts_with((string) $value, '[') ? json_decode($value, true) : $value)->all();

        $rows = $this->type->placements()
            ->filter(fn ($entry) => $entry->isVisible($decoded))
            ->map(fn ($entry) => [
                'heading' => $entry->section?->heading(),
                'label' => $entry->label(),
                'value' => $entry->field->present($values[$entry->custom_field_id] ?? null),
                'hide' => $entry->hidden_if_empty,
            ])
            ->reject(fn ($row) => $row['hide'] && $row['value'] === '')
            ->map(fn ($row) => [...$row, 'value' => $row['value'] === '' ? 'not set' : $row['value']]);

        return static::sections($rows);
    }

    /**
     * Splits an ordered list into consecutive runs that share a heading, so
     * loose fields and each group read as their own section.
     */
    public static function sections(Collection $rows, string $key = 'heading'): Collection
    {
        return $rows->values()->reduce(function (Collection $sections, $row) use ($key) {
            $heading = is_array($row) ? $row[$key] : $row->section?->heading();
            $last = $sections->last();

            if ($last && $last['heading'] === $heading) {
                $last['rows']->push($row);
            } else {
                $sections->push(['heading' => $heading, 'description' => is_array($row) ? null : $row->section?->description, 'rows' => collect([$row])]);
            }

            return $sections;
        }, collect());
    }
}
