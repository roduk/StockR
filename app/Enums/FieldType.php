<?php

namespace App\Enums;

/** Custom field types, after HaloPSA's "Type of Field". Fixed once a field exists. */
enum FieldType: string
{
    case Text = 'text';
    case Memo = 'memo';
    case Single = 'single';
    case Multiple = 'multiple';
    case Date = 'date';
    case Time = 'time';
    case Checkbox = 'checkbox';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Text',
            self::Memo => 'Memo (several lines)',
            self::Single => 'Single selection',
            self::Multiple => 'Multiple selection',
            self::Date => 'Date',
            self::Time => 'Time',
            self::Checkbox => 'Checkbox',
        };
    }

    public function hasOptions(): bool
    {
        return in_array($this, [self::Single, self::Multiple], true);
    }

    /** Text fields narrow what they accept with an input type. */
    public const INPUT_TYPES = [
        'anything' => 'Anything',
        'integer' => 'Whole number',
        'decimal' => 'Decimal number',
        'money' => 'Money (2 decimal places)',
        'alphanumeric' => 'Letters and numbers only',
        'url' => 'Web address',
    ];

    public const HINT_DISPLAYS = [
        'placeholder' => 'Inside the field',
        'below' => 'Under the label',
        'hover' => 'On a ? icon by the label',
    ];

    public const OPERATORS = [
        'equals' => 'equals',
        'not_equals' => 'is not',
        'filled' => 'is not empty',
        'empty' => 'is empty',
    ];
}
