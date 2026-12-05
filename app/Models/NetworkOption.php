<?php

namespace App\Models;

use App\Enums\NetworkList;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['list', 'name', 'medium'])]
class NetworkOption extends Model
{
    public const MEDIUMS = ['copper' => 'Copper', 'fibre' => 'Fibre'];

    protected function casts(): array
    {
        return ['list' => NetworkList::class];
    }

    /** One list in natural order, so 10G sorts after 1G and Cat6a after Cat6. */
    public static function ofList(NetworkList $list): Collection
    {
        return self::where('list', $list)->get()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    public function scopeInList(Builder $query, NetworkList $list): void
    {
        $query->where('list', $list);
    }

    /** Cable colours people name, drawn as a small swatch beside the name. */
    private const SWATCHES = [
        'grey' => '#9a9da8', 'gray' => '#9a9da8', 'blue' => '#4f7fe0', 'red' => '#e0524f', 'green' => '#45b36b',
        'yellow' => '#e6c84a', 'orange' => '#e88a3c', 'purple' => '#9b6ad8', 'black' => '#1d1e24', 'white' => '#f2f2f4',
        'pink' => '#e57fb4', 'brown' => '#94643f', 'aqua' => '#43c3c9',
    ];

    /** A display colour for a cable colour by its name, or null for names it does not know. */
    public function swatch(): ?string
    {
        return self::SWATCHES[strtolower(trim($this->name))] ?? null;
    }

    public function isFibre(): bool
    {
        return $this->medium === 'fibre';
    }

    /** How many parts use this option. */
    public function usage(): int
    {
        return NetworkPart::where($this->list->column(), $this->id)->count();
    }
}
