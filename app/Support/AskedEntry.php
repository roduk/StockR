<?php

namespace App\Support;

use App\Models\CustomField;

/** A movement or optic field in the shape the custom field input component draws. */
class AskedEntry
{
    public readonly int $id;

    public readonly bool $mandatory;

    public function __construct(public readonly CustomField $field)
    {
        $this->id = $field->id;
        $this->mandatory = $field->required;
    }

    public function label(): string
    {
        return $this->field->label;
    }

    public function hint(): ?string
    {
        return $this->field->hint;
    }
}
