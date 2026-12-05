<?php

namespace App\Livewire\Setup;

use App\Enums\FieldType;
use App\Livewire\Concerns\ReportsFailures;
use App\Models\CustomField;
use App\Models\FieldGroup;
use App\Models\ItemType;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Create and edit one library field. Opened from the custom fields screen or
 * from an item type's field list; name and type are fixed after creation.
 */
class FieldEditor extends Component
{
    use ReportsFailures;

    public bool $showField = false;

    public ?int $editing = null;

    public array $form = [];

    /** When the dialog was opened from an item type or a field group, the new field joins it. */
    public ?int $forType = null;

    public ?int $forGroup = null;

    public bool $addToAllTypes = false;

    public bool $nameTouched = false;

    public static function blank(): array
    {
        return [
            'label' => '', 'name' => '', 'type' => 'text', 'input_type' => 'anything', 'options' => '',
            'display' => 'dropdown', 'summary' => '', 'hint' => '', 'hint_display' => 'placeholder',
            'default_value' => '', 'max_length' => '',
            'describes' => 'part', 'asked_on' => [], 'required' => false,
        ];
    }

    public function mount(): void
    {
        $this->form = static::blank();
    }

    #[On('open-field-editor')]
    public function open(?int $id = null, ?int $forType = null, ?int $forGroup = null): void
    {
        $this->authorize('configure');
        $this->resetValidation();
        $this->forType = $forType;
        $this->forGroup = $forGroup;
        $this->addToAllTypes = false;
        $this->nameTouched = false;
        $this->showField = true;

        if (! $id) {
            $this->editing = null;
            $this->form = static::blank();

            return;
        }

        $field = CustomField::findOrFail($id);
        $this->editing = $field->id;
        $this->form = [
            'label' => $field->label,
            'name' => $field->name,
            'type' => $field->type->value,
            'input_type' => $field->input_type ?? 'anything',
            'options' => implode("\n", $field->options ?? []),
            'display' => $field->display,
            'summary' => (string) $field->summary,
            'hint' => (string) $field->hint,
            'hint_display' => $field->hint_display,
            'default_value' => (string) $field->default_value,
            'max_length' => (string) $field->max_length,
            'describes' => $field->describes,
            'asked_on' => $field->asked_on ?? [],
            'required' => $field->required,
        ];
    }

    /** The name follows the label until someone types their own. */
    public function updatedForm($value, string $key): void
    {
        if ($key === 'name') {
            $this->nameTouched = true;
        }

        if ($key === 'label' && ! $this->editing && ! $this->nameTouched) {
            $this->form['name'] = $this->suggestName((string) $value);
        }
    }

    private function suggestName(string $label): string
    {
        return Str::of($label)->lower()->replaceMatches('/[^a-z0-9]/', '')->limit(40, '')->toString();
    }

    public function save(): void
    {
        $this->authorize('configure');
        $creating = $this->editing === null;
        $type = FieldType::tryFrom($this->form['type']) ?? FieldType::Text;
        $options = collect(preg_split('/\r\n|\n/', (string) $this->form['options']))->map(fn ($option) => trim($option))->filter()->unique()->values()->all();

        // A field opened from an item type or group is a part field.
        if ($creating && ($this->forType || $this->forGroup)) {
            $this->form['describes'] = 'part';
        }

        $askable = collect(CustomField::STOCK)->keys()->crossJoin(array_keys(CustomField::DIRECTIONS))->map(fn ($pair) => implode('.', $pair))->all();

        $this->validate([
            'form.describes' => $creating ? ['required', Rule::in(array_keys(CustomField::DESCRIBES))] : [],
            'form.asked_on' => 'array',
            'form.asked_on.*' => [Rule::in($askable)],
            'form.required' => 'boolean',
            'form.label' => 'required|string|max:80',
            'form.name' => $creating ? ['required', 'regex:/^[a-z][a-z0-9]*$/', 'max:40', Rule::unique('custom_fields', 'name')] : [],
            'form.type' => $creating ? ['required', Rule::enum(FieldType::class)] : [],
            'form.input_type' => $type === FieldType::Text ? ['required', Rule::in(array_keys(FieldType::INPUT_TYPES))] : [],
            'form.display' => 'in:dropdown,radio',
            'form.summary' => 'nullable|string|max:200',
            'form.hint' => 'nullable|string|max:200',
            'form.hint_display' => ['required', Rule::in(array_keys(FieldType::HINT_DISPLAYS))],
            'form.default_value' => 'nullable|string|max:500',
            'form.max_length' => 'nullable|integer|min:1|max:1000',
        ], [
            'form.name.regex' => 'Use lowercase letters and numbers only, starting with a letter. No spaces.',
            'form.name.unique' => 'Another field already uses this name.',
        ]);

        if ($type->hasOptions() && count($options) < 2) {
            $this->addError('form.options', 'Add at least two options, one per line.');

            return;
        }

        $attributes = [
            'label' => trim($this->form['label']),
            'input_type' => $type === FieldType::Text ? $this->form['input_type'] : null,
            'options' => $type->hasOptions() ? $options : null,
            'display' => $type === FieldType::Single ? $this->form['display'] : 'dropdown',
            'summary' => $this->form['summary'] ?: null,
            'hint' => $this->form['hint'] ?: null,
            'hint_display' => $this->form['hint_display'],
            'default_value' => $this->form['default_value'] !== '' ? $this->form['default_value'] : null,
            'max_length' => $type === FieldType::Text && $this->form['max_length'] !== '' ? (int) $this->form['max_length'] : null,
        ];

        $describes = $creating ? $this->form['describes'] : CustomField::findOrFail($this->editing)->describes;
        $attributes['asked_on'] = $describes === 'movement' ? array_values(array_intersect($askable, (array) $this->form['asked_on'])) : null;
        $attributes['required'] = $describes !== 'part' && (bool) $this->form['required'];

        if ($creating) {
            $field = CustomField::create(['name' => $this->form['name'], 'type' => $type, 'describes' => $describes, ...$attributes]);
            $owners = $describes !== 'part' ? collect() : match (true) {
                (bool) $this->forGroup => FieldGroup::whereKey($this->forGroup)->get(),
                $this->addToAllTypes => ItemType::all(),
                default => ItemType::whereKey($this->forType)->get(),
            };

            foreach ($owners as $owner) {
                $owner->fieldList()->firstOrCreate(['custom_field_id' => $field->id], ['position' => (int) $owner->fieldList()->max('position') + 1]);
            }

        } else {
            $field = CustomField::findOrFail($this->editing);
            $field->update($attributes);
        }

        $this->showField = false;
        $this->forType = null;
        $this->forGroup = null;
        $this->dispatch('field-saved', message: ($creating ? 'Field added: ' : 'Saved: ').$field->label.'.');
    }

    public function render()
    {
        return view('livewire.setup.field-editor', [
            'type' => FieldType::tryFrom($this->form['type'] ?? 'text') ?? FieldType::Text,
            'typeName' => $this->forGroup ? 'the '.FieldGroup::find($this->forGroup)?->name.' group' : ($this->forType ? ItemType::find($this->forType)?->name : null),
        ]);
    }
}
