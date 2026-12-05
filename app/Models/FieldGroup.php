<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A named, reusable set of fields that several item types can share. */
#[Fillable(['name', 'header', 'description'])]
class FieldGroup extends Model
{
    public function fieldList(): HasMany
    {
        return $this->hasMany(FieldGroupField::class)->orderBy('position')->with('field', 'condition');
    }

    public function itemTypes(): BelongsToMany
    {
        return $this->belongsToMany(ItemType::class, 'item_type_fields');
    }

    /** The heading shown above the group's fields on the item form. */
    public function heading(): string
    {
        return $this->header ?: $this->name;
    }
}
