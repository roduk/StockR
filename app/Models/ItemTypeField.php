<?php

namespace App\Models;

use App\Models\Concerns\HasFieldRules;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry in a type's field list: a single field, or a whole field group. */
#[Fillable([
    'item_type_id', 'custom_field_id', 'field_group_id', 'position', 'label_override', 'hint_override', 'mandatory', 'unique_per_type',
    'hidden_if_empty', 'visible_when_field_id', 'visible_when_operator', 'visible_when_value',
])]
class ItemTypeField extends Model
{
    use HasFieldRules;

    public function itemType(): BelongsTo
    {
        return $this->belongsTo(ItemType::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(FieldGroup::class, 'field_group_id');
    }

    public function isGroup(): bool
    {
        return $this->field_group_id !== null;
    }
}
