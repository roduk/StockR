<?php

namespace App\Support;

use App\Enums\FieldType;
use App\Models\CustomField;
use App\Models\FieldEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Custom fields asked while stock moves (Ticket on check out) or recorded
 * on each optic (Firmware). Values are keyed by field id under one form key,
 * like "asked.12", and stored as field entries on what they describe.
 */
class AskedFields
{
    /** @param  Collection<int, CustomField>  $fields */
    public function __construct(public readonly Collection $fields, public readonly string $key = 'asked') {}

    public static function on(string $where, string $key = 'asked'): self
    {
        return new self(CustomField::askedOn($where), $key);
    }

    public static function forOptics(string $key = 'unitFields'): self
    {
        return new self(CustomField::forOptics(), $key);
    }

    public function isEmpty(): bool
    {
        return $this->fields->isEmpty();
    }

    /** Starting values: each field's default, shaped for the form. */
    public function defaults(): array
    {
        return $this->fields->mapWithKeys(fn (CustomField $field) => [$field->id => CustomFieldForm::formValue($field, $field->default_value)])->all();
    }

    /** Values already stored on a subject, shaped for the form. */
    public function valuesOf(Model $subject): array
    {
        $stored = FieldEntry::where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->pluck('value', 'custom_field_id');

        return $this->fields->mapWithKeys(fn (CustomField $field) => [$field->id => CustomFieldForm::formValue($field, $stored[$field->id] ?? null)])->all();
    }

    public function rules(): array
    {
        $rules = [];

        foreach ($this->fields as $field) {
            $rules["{$this->key}.{$field->id}"] = CustomFieldForm::valueRules($field, $field->required);

            if ($field->type === FieldType::Multiple) {
                $rules["{$this->key}.{$field->id}.*"] = [Rule::in($field->options ?? [])];
            }
        }

        return $rules;
    }

    /** @return array<string, string> readable names for error messages */
    public function attributes(): array
    {
        return $this->fields->mapWithKeys(fn (CustomField $field) => ["{$this->key}.{$field->id}" => $field->label])->all();
    }

    /** Entries the custom field input component can draw. */
    public function entries(): Collection
    {
        return $this->fields->map(fn (CustomField $field) => new AskedEntry($field));
    }

    /** Store the values on each subject. Blank values are not stored. */
    public function store(iterable $subjects, array $values): void
    {
        foreach ($subjects as $subject) {
            foreach ($this->fields as $field) {
                $stored = CustomFieldForm::storedValue($field, $values[$field->id] ?? null);
                $query = ['custom_field_id' => $field->id, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey()];

                if ($stored === null || ($field->type === FieldType::Checkbox && $stored === '0')) {
                    FieldEntry::where($query)->delete();
                } else {
                    FieldEntry::updateOrCreate($query, ['value' => $stored]);
                }
            }
        }
    }
}
