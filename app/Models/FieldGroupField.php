<?php

namespace App\Models;

use App\Models\Concerns\HasFieldRules;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'field_group_id', 'custom_field_id', 'position', 'label_override', 'hint_override', 'mandatory', 'unique_per_type',
    'hidden_if_empty', 'visible_when_field_id', 'visible_when_operator', 'visible_when_value',
])]
class FieldGroupField extends Model
{
    use HasFieldRules;

    public function fieldGroup(): BelongsTo
    {
        return $this->belongsTo(FieldGroup::class);
    }
}
