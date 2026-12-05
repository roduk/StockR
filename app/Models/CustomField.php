<?php

namespace App\Models;

use App\Enums\FieldType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

#[Fillable(['name', 'label', 'type', 'describes', 'asked_on', 'required', 'input_type', 'options', 'display', 'summary', 'hint', 'hint_display', 'default_value', 'max_length'])]
class CustomField extends Model
{
    /** What a field's value belongs to. Item fields go on item types; the others are asked as stock moves. */
    public const DESCRIBES = ['part' => 'The item', 'optic' => 'Each optic', 'movement' => 'The movement'];

    /** Stock a movement field can be asked for, and the two directions. */
    public const STOCK = ['items' => 'Items', 'cables' => 'Cables', 'optics' => 'Optics'];

    public const DIRECTIONS = ['in' => 'Going in', 'out' => 'Going out'];

    protected function casts(): array
    {
        return [
            'type' => FieldType::class,
            'options' => 'array',
            'asked_on' => 'array',
            'required' => 'boolean',
        ];
    }

    /**
     * Movement fields asked at one point, like "items.in" or "optics.out", in label order.
     *
     * @return Collection<int, self>
     */
    public static function askedOn(string $where): Collection
    {
        return self::where('describes', 'movement')->orderBy('label')->get()
            ->filter(fn (self $field) => in_array($where, $field->asked_on ?? [], true))
            ->values();
    }

    /** @return Collection<int, self> fields recorded on each optic */
    public static function forOptics(): Collection
    {
        return self::where('describes', 'optic')->orderBy('label')->get();
    }

    public function isAskedOn(string $where): bool
    {
        return in_array($where, $this->asked_on ?? [], true);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(FieldEntry::class);
    }

    /** "Asked on check out · removing cables and optics" */
    public function askedSummary(): string
    {
        if ($this->describes === 'optic') {
            return 'Each optic, asked when adding optics';
        }

        $asked = collect($this->asked_on ?? []);
        $phrase = fn (string $direction) => collect([
            $asked->contains("items.{$direction}") ? ($direction === 'in' ? 'check in' : 'check out') : null,
            $asked->contains("cables.{$direction}") ? ($direction === 'in' ? 'adding cables' : 'removing cables') : null,
            $asked->contains("optics.{$direction}") ? ($direction === 'in' ? 'adding optics' : 'removing optics') : null,
        ])->filter()->join(', ', ' and ');

        $text = collect([$phrase('in'), $phrase('out')])->filter()->join(' · ');

        return $text === '' ? 'Not asked anywhere yet' : 'Asked on '.$text.($this->required ? ' · required' : '');
    }

    public function placements(): HasMany
    {
        return $this->hasMany(ItemTypeField::class);
    }

    public function groupPlacements(): HasMany
    {
        return $this->hasMany(FieldGroupField::class);
    }

    public function values(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    /** "Text · Whole number", "Single selection · 3 options" */
    public function typeSummary(): string
    {
        return match (true) {
            $this->type === FieldType::Text => 'Text · '.(FieldType::INPUT_TYPES[$this->input_type ?? 'anything'] ?? 'Anything'),
            $this->type->hasOptions() => $this->type->label().' · '.count($this->options ?? []).' '.str('option')->plural(count($this->options ?? [])),
            default => $this->type->label(),
        };
    }

    /** Turns a stored value into the text people read. */
    public function present(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($this->type) {
            FieldType::Checkbox => $value === '1' ? 'Yes' : 'No',
            FieldType::Multiple => implode(', ', json_decode($value, true) ?: []),
            FieldType::Date => Carbon::parse($value)->format('j M Y'),
            default => $this->input_type === 'money' ? '£'.number_format((float) $value, 2) : $value,
        };
    }
}
