<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A tag on items, from the list kept in Setup. */
#[Fillable(['name', 'colour', 'icon'])]
class Tag extends Model
{
    /** Colours a tag can have; each has a light and a dark pair in app.scss. */
    public const COLOURS = [
        'grey' => 'Grey',
        'blue' => 'Blue',
        'teal' => 'Teal',
        'green' => 'Green',
        'amber' => 'Amber',
        'orange' => 'Orange',
        'red' => 'Red',
        'purple' => 'Purple',
    ];

    /** Icons a tag can show before its name, by x-icon name. */
    public const ICONS = [
        'star' => 'Star',
        'flag' => 'Flag',
        'bolt' => 'Bolt',
        'shield' => 'Shield',
        'wrench' => 'Wrench',
        'low-stock' => 'Warning',
        'check' => 'Tick',
        'locations' => 'Pin',
    ];

    public function items(): BelongsToMany
    {
        return $this->belongsToMany(Item::class);
    }

    /** Marks the items carrying this tag as changed, after the tag itself changes or goes. */
    public function touchItems(): void
    {
        Item::whereIn('id', $this->items()->pluck('items.id'))->update(['updated_at' => now()]);
    }

    /** @return array{id: int, name: string, colour: string, icon: ?string} */
    public function present(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'colour' => $this->colour, 'icon' => $this->icon];
    }
}
