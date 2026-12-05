<?php

namespace App\Support;

use App\Enums\FieldType;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\FieldGroupField;
use App\Models\Item;
use App\Models\ItemType;
use App\Models\ItemTypeField;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Validates and stores an item's custom field values against its type's
 * field list. Values are keyed by custom field id; hidden fields (by their
 * visibility condition) are neither validated nor kept.
 */
class CustomFieldForm
{
    /** Starting values for a new item: each field's default. */
    public static function defaults(?ItemType $type): array
    {
        if (! $type) {
            return [];
        }

        return $type->placements()->mapWithKeys(fn ($entry) => [
            $entry->custom_field_id => static::initial($entry, $entry->field->default_value),
        ])->all();
    }

    /** Values from storage, shaped for the form (multiple selections as arrays, checkboxes as booleans). */
    public static function fromItem(Item $item): array
    {
        if (! $item->type) {
            return [];
        }

        $stored = $item->fieldValueMap();

        return $item->type->placements()->mapWithKeys(fn ($entry) => [
            $entry->custom_field_id => static::initial($entry, $stored[$entry->custom_field_id] ?? null),
        ])->all();
    }

    private static function initial(ItemTypeField|FieldGroupField $entry, ?string $value): mixed
    {
        return static::formValue($entry->field, $value);
    }

    /** A stored value shaped for a form: multiple selections as arrays, checkboxes as booleans. */
    public static function formValue(CustomField $field, ?string $value): mixed
    {
        return match ($field->type) {
            FieldType::Multiple => $value ? (json_decode($value, true) ?: array_map('trim', explode(',', $value))) : [],
            FieldType::Checkbox => $value === '1',
            default => $value ?? '',
        };
    }

    /** A form value shaped for storage. */
    public static function storedValue(CustomField $field, mixed $value): ?string
    {
        return match ($field->type) {
            FieldType::Multiple => $value ? json_encode(array_values((array) $value)) : null,
            FieldType::Checkbox => $value ? '1' : '0',
            default => ($value === '' || $value === null ? null : (string) $value),
        };
    }

    /**
     * The rules for one field's value, by its type and input type.
     *
     * @return array<int, mixed>
     */
    public static function valueRules(CustomField $field, bool $required): array
    {
        $base = [$required && $field->type !== FieldType::Checkbox ? 'required' : 'nullable'];

        return match ($field->type) {
            FieldType::Text => [...$base, 'string', static::maxCharacters($field->max_length ?: 255), ...match ($field->input_type) {
                'integer' => ['integer'],
                'decimal' => ['numeric'],
                'money' => ['numeric', 'decimal:0,2'],
                'alphanumeric' => ['alpha_num'],
                'url' => ['url'],
                default => [],
            }],
            FieldType::Memo => [...$base, 'string', 'max:5000'],
            FieldType::Single => [...$base, Rule::in($field->options ?? [])],
            FieldType::Multiple => [...$base, 'array'],
            FieldType::Date => [...$base, 'date'],
            FieldType::Time => [...$base, 'date_format:H:i'],
            FieldType::Checkbox => $required ? ['accepted'] : ['boolean'],
        };
    }

    /** @return Collection<int, ItemTypeField|FieldGroupField> */
    public static function visible(?ItemType $type, array $values): Collection
    {
        return $type ? $type->placements()->filter(fn ($entry) => $entry->isVisible($values))->values() : collect();
    }

    /** Rules for the visible fields, keyed "fields.{id}". */
    public static function rules(?ItemType $type, array $values, ?Item $ignore = null): array
    {
        $rules = [];

        foreach (static::visible($type, $values) as $entry) {
            $field = $entry->field;
            $key = "fields.{$field->id}";
            $rules[$key] = static::valueRules($field, (bool) $entry->mandatory);

            if ($field->type === FieldType::Multiple) {
                $rules["{$key}.*"] = [Rule::in($field->options ?? [])];
            }

            if ($entry->unique_per_type && $field->type !== FieldType::Multiple) {
                $rules[$key][] = function ($attribute, $value, $fail) use ($field, $type, $ignore, $entry) {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $taken = CustomFieldValue::where('custom_field_id', $field->id)
                        ->where('value', (string) $value)
                        ->whereHas('item', fn ($item) => $item->where('item_type_id', $type->id)->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id)))
                        ->exists();

                    if ($taken) {
                        $fail('Another '.$type->name.' already has this '.$entry->label().'.');
                    }
                };
            }
        }

        return $rules;
    }

    /** @return array<string, string> readable names for error messages */
    public static function attributes(?ItemType $type): array
    {
        return $type ? $type->placements()->mapWithKeys(fn ($entry) => ["fields.{$entry->custom_field_id}" => $entry->label()])->all() : [];
    }

    /** Store the visible values; values of hidden or removed fields are deleted. */
    public static function save(Item $item, array $values): void
    {
        $visible = static::visible($item->type, $values)->keyBy('custom_field_id');

        $item->fieldValues()->whereNotIn('custom_field_id', $visible->keys())->delete();

        foreach ($visible as $fieldId => $entry) {
            $stored = static::storedValue($entry->field, $values[$fieldId] ?? null);

            $item->fieldValues()->updateOrCreate(['custom_field_id' => $fieldId], ['value' => $stored]);
        }
    }

    /**
     * A length limit in characters. Laravel's max rule compares numbers once
     * a field is also integer or numeric, which would cap 3840 at 255.
     */
    private static function maxCharacters(int $limit): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($limit) {
            if (is_string($value) && mb_strlen($value) > $limit) {
                $fail("The :attribute must be {$limit} characters or fewer.");
            }
        };
    }
}
