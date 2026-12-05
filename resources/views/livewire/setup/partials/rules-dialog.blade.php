{{-- Per-placement rules for one field, on an item type or inside a field group. --}}
<x-dialog model="showEntry" wide :title="$this->editedEntry ? $this->editedEntry->field->label.' in '.$ownerName : 'Field rules'" :lead="$scopeNote">
    @if ($entry = $this->editedEntry)
        <div class="stack types-form">
            <div class="field-grid">
                <div class="field">
                    <label for="entry-label">Label here <span class="text-faint">optional</span></label>
                    <input class="input" id="entry-label" wire:model="entryForm.label_override" placeholder="{{ $entry->field->label }}">
                </div>
                <div class="field">
                    <label for="entry-hint">Hint here <span class="text-faint">optional</span></label>
                    <input class="input" id="entry-hint" wire:model="entryForm.hint_override" placeholder="{{ $entry->field->hint ?: 'No hint' }}">
                </div>
            </div>

            <fieldset class="field run-fieldset">
                <legend class="field-label">Rules</legend>
                <div class="radio-list">
                    <label class="radio"><input type="checkbox" wire:model="entryForm.mandatory"><span class="radio-dot rules-box"></span>{{ $entry->field->type === \App\Enums\FieldType::Checkbox ? 'Must be ticked' : 'Required' }}</label>
                    @if ($entry->field->type !== \App\Enums\FieldType::Multiple)
                        <label class="radio"><input type="checkbox" wire:model="entryForm.unique_per_type"><span class="radio-dot rules-box"></span>Must be unique among items of the same type</label>
                    @endif
                    <label class="radio"><input type="checkbox" wire:model="entryForm.hidden_if_empty"><span class="radio-dot rules-box"></span>Hide on the item page when empty</label>
                </div>
            </fieldset>

            <fieldset class="field run-fieldset">
                <legend class="field-label">Show this field</legend>
                <div class="types-condition">
                    <select class="input" wire:model.live="entryForm.visible_when_field_id" aria-label="Condition field">
                        <option value="">Always</option>
                        @foreach ($this->conditionOptions() as $other)
                            <option value="{{ $other->custom_field_id }}">Only when {{ $other->label() }}</option>
                        @endforeach
                    </select>
                    @if (($entryForm['visible_when_field_id'] ?? '') !== '')
                        <select class="input" wire:model.live="entryForm.visible_when_operator" aria-label="Condition">
                            @foreach (\App\Enums\FieldType::OPERATORS as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @if (in_array($entryForm['visible_when_operator'], ['equals', 'not_equals'], true))
                            @if ($this->conditionField?->type->hasOptions())
                                <select class="input" wire:model="entryForm.visible_when_value" aria-label="Value">
                                    <option value="">Choose a value</option>
                                    @foreach ($this->conditionField->options as $option)
                                        <option value="{{ $option }}">{{ $option }}</option>
                                    @endforeach
                                </select>
                            @elseif ($this->conditionField?->type === \App\Enums\FieldType::Checkbox)
                                <select class="input" wire:model="entryForm.visible_when_value" aria-label="Value">
                                    <option value="">Choose</option>
                                    <option value="1">Ticked</option>
                                    <option value="0">Unticked</option>
                                </select>
                            @else
                                <input class="input" wire:model="entryForm.visible_when_value" aria-label="Value" placeholder="Value">
                            @endif
                        @endif
                    @endif
                </div>
                <x-field-error for="entryForm.visible_when_value" />
            </fieldset>
        </div>
    @endif
    <x-slot:actions>
        <button class="button button-secondary" type="button" wire:click="$set('showEntry', false)">Cancel</button>
        <button class="button button-primary" type="button" wire:click="saveEntry">Save rules</button>
    </x-slot:actions>
</x-dialog>
