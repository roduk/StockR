<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable(['name', 'description'])]
class ItemType extends Model
{
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    /** The type's field list as configured: loose fields and whole groups, in order. */
    public function fieldList(): HasMany
    {
        return $this->hasMany(ItemTypeField::class)->orderBy('position')->with('field', 'condition', 'group.fieldList');
    }

    /**
     * Every field the type asks for, in display order, with groups expanded.
     * Fields that came through a group carry it in ->section.
     *
     * @return Collection<int, ItemTypeField|FieldGroupField>
     */
    public function placements(): Collection
    {
        return $this->fieldList->flatMap(function (ItemTypeField $entry) {
            if (! $entry->isGroup()) {
                return [$entry];
            }

            return $entry->group->fieldList->map(function (FieldGroupField $placement) use ($entry) {
                $placement->section = $entry->group;

                return $placement;
            });
        })->values();
    }

    /** @return Collection<int, int> custom field ids already on this type, directly or through a group */
    public function fieldIds(): Collection
    {
        return $this->placements()->pluck('custom_field_id');
    }
}
