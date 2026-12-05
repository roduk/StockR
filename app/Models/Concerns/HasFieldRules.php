<?php

namespace App\Models\Concerns;

use App\Enums\FieldType;
use App\Models\CustomField;
use App\Models\FieldGroup;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-placement rules for a custom field, shared by a type's field list and
 * a field group's field list: label and hint overrides, required, unique,
 * hidden when empty, and show-when conditions.
 */
trait HasFieldRules
{
    /** The group this placement reached the type through, when resolved for a type. */
    public ?FieldGroup $section = null;

    public function initializeHasFieldRules(): void
    {
        $this->mergeCasts([
            'mandatory' => 'boolean',
            'unique_per_type' => 'boolean',
            'hidden_if_empty' => 'boolean',
        ]);
    }

    public function field(): BelongsTo
    {
        return $this->belongsTo(CustomField::class, 'custom_field_id');
    }

    public function condition(): BelongsTo
    {
        return $this->belongsTo(CustomField::class, 'visible_when_field_id');
    }

    public function label(): string
    {
        return $this->label_override ?: $this->field->label;
    }

    public function hint(): ?string
    {
        return $this->hint_override ?: $this->field->hint;
    }

    /**
     * Show this field only when another field's value meets the condition.
     * Values are keyed by custom field id.
     */
    public function isVisible(array $values): bool
    {
        if (! $this->visible_when_field_id) {
            return true;
        }

        $other = $values[$this->visible_when_field_id] ?? null;
        $other = match (true) {
            is_array($other) => array_map('strval', $other),
            is_bool($other) => [$other ? '1' : '0'],
            $other === null || $other === '' => [],
            default => [(string) $other],
        };

        return match ($this->visible_when_operator) {
            'equals' => in_array((string) $this->visible_when_value, $other, true),
            'not_equals' => ! in_array((string) $this->visible_when_value, $other, true),
            'filled' => $other !== [] && $other !== ['0'],
            'empty' => $other === [] || $other === ['0'],
            default => true,
        };
    }

    public function conditionSummary(): ?string
    {
        if (! $this->condition) {
            return null;
        }

        $operator = FieldType::OPERATORS[$this->visible_when_operator] ?? '';

        return 'Shown when '.$this->condition->label.' '.$operator.(in_array($this->visible_when_operator, ['equals', 'not_equals'], true) ? ' "'.$this->visible_when_value.'"' : '');
    }
}
