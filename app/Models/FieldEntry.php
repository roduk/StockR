<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A custom field value held by something other than an item: one optic, or one movement. */
#[Fillable(['custom_field_id', 'subject_type', 'subject_id', 'value'])]
class FieldEntry extends Model
{
    public function field(): BelongsTo
    {
        return $this->belongsTo(CustomField::class, 'custom_field_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** "Ticket: INC-48211" */
    public function summary(): string
    {
        return $this->field->label.': '.$this->field->present($this->value);
    }
}
