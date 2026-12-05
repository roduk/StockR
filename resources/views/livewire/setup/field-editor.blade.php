<div>
    <x-dialog model="showField" wide :title="$editing ? 'Edit field' : 'New custom field'" :lead="$typeName ? 'It will be added to '.$typeName.' when you save.' : 'Fields live in one library. Item fields go on item types; optic and movement fields are asked as stock moves.'">
        <div class="field-editor">
            <div class="field-grid">
                <div class="field">
                    <label for="field-label">Label</label>
                    <input class="input" id="field-label" autofocus wire:model.live.debounce.300ms="form.label" placeholder="What people see, for example Speed" @error('form.label') aria-invalid="true" aria-describedby="form-label-error" @enderror>
                    <x-field-error for="form.label" />
                </div>
                <div class="field">
                    <label for="field-name">Name</label>
                    @if ($editing)
                        <input class="input mono" id="field-name" value="{{ $form['name'] }}" readonly aria-describedby="field-name-hint">
                        <div class="field-hint" id="field-name-hint">Fixed once created.</div>
                    @else
                        <input class="input mono" id="field-name" wire:model.blur="form.name" aria-describedby="field-name-hint" @error('form.name') aria-invalid="true" @enderror>
                        <div class="field-hint" id="field-name-hint">Used in exports and imports. Lowercase letters and numbers, no spaces. Cannot be changed later.</div>
                        <x-field-error for="form.name" />
                    @endif
                </div>
            </div>

            @unless ($forType || $forGroup)
                <fieldset class="field run-fieldset field-describes">
                    <legend class="field-label">Describes</legend>
                    @if ($editing)
                        <div>{{ \App\Models\CustomField::DESCRIBES[$form['describes']] }} <span class="text-dim text-small">· fixed once created</span></div>
                    @else
                        <div class="segment">
                            @foreach (\App\Models\CustomField::DESCRIBES as $value => $label)
                                <label class="segment-option"><input type="radio" name="field-describes" value="{{ $value }}" wire:model.live="form.describes">{{ $label }}</label>
                            @endforeach
                        </div>
                    @endif
                    <div class="field-hint">
                        {{ match ($form['describes']) {
                            'optic' => 'Kept on each optic, like firmware. Asked when optics are added, and shown on the optic type page.',
                            'movement' => 'Filled in each time stock moves, like a ticket. Saved on the movement and shown in history.',
                            default => 'A detail of the item, like capacity. Add it to the item types that need it.',
                        } }}
                    </div>
                </fieldset>

                @if ($form['describes'] === 'movement')
                    <div class="field">
                        <span class="field-label" id="asked-on-label">Ask for it when</span>
                        <div class="asked-grid" role="group" aria-labelledby="asked-on-label">
                            <span class="asked-head">Stock</span>
                            @foreach (\App\Models\CustomField::DIRECTIONS as $label)
                                <span class="asked-head">{{ $label }}</span>
                            @endforeach
                            @foreach (\App\Models\CustomField::STOCK as $stock => $stockLabel)
                                <span class="asked-stock">{{ $stockLabel }}</span>
                                @foreach (\App\Models\CustomField::DIRECTIONS as $direction => $label)
                                    <label class="asked-cell"><input class="asked-box" type="checkbox" value="{{ $stock }}.{{ $direction }}" wire:model="form.asked_on" aria-label="{{ $stockLabel }}, {{ Str::lower($label) }}"></label>
                                @endforeach
                            @endforeach
                        </div>
                        <x-field-error for="form.asked_on" />
                    </div>
                @endif

                @if ($form['describes'] !== 'part')
                    <label class="radio field-required"><input type="checkbox" wire:model="form.required"><span class="radio-dot rules-box"></span>Required whenever it is asked</label>
                @endif
            @endunless

            <div class="field-grid">
                <div class="field">
                    <label for="field-type">Type</label>
                    @if ($editing)
                        <input class="input" id="field-type" value="{{ $type->label() }}" readonly>
                        <div class="field-hint">Fixed once created.</div>
                    @else
                        <select class="input" id="field-type" wire:model.live="form.type">
                            @foreach (\App\Enums\FieldType::cases() as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>
                @if ($type === \App\Enums\FieldType::Text)
                    <div class="field">
                        <label for="field-input">Accepts</label>
                        <select class="input" id="field-input" wire:model="form.input_type">
                            @foreach (\App\Enums\FieldType::INPUT_TYPES as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif ($type === \App\Enums\FieldType::Single)
                    <div class="field">
                        <span class="field-label" id="field-display-label">Show options as</span>
                        <div class="segment" role="radiogroup" aria-labelledby="field-display-label">
                            <label class="segment-option"><input type="radio" value="dropdown" wire:model="form.display">Dropdown</label>
                            <label class="segment-option"><input type="radio" value="radio" wire:model="form.display">Radio buttons</label>
                        </div>
                    </div>
                @endif
            </div>

            @if ($type->hasOptions())
                <div class="field">
                    <label for="field-options">Options</label>
                    <textarea class="input" id="field-options" wire:model="form.options" placeholder="One option per line" @error('form.options') aria-invalid="true" aria-describedby="form-options-error" @enderror></textarea>
                    <x-field-error for="form.options" />
                    @if ($editing)
                        <div class="field-hint">Renaming an option does not change values already saved on items.</div>
                    @endif
                </div>
            @endif

            <div class="field-grid">
                <div class="field">
                    <label for="field-hint">Hint <span class="text-faint">optional</span></label>
                    <input class="input" id="field-hint" wire:model="form.hint" placeholder="Guidance shown while filling it in">
                </div>
                <div class="field">
                    <label for="field-hint-display">Show the hint</label>
                    <select class="input" id="field-hint-display" wire:model="form.hint_display">
                        @foreach (\App\Enums\FieldType::HINT_DISPLAYS as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="field-grid">
                @if ($type !== \App\Enums\FieldType::Multiple)
                    <div class="field">
                        <label for="field-default">Default value <span class="text-faint">optional</span></label>
                        @if ($type === \App\Enums\FieldType::Single)
                            <select class="input" id="field-default" wire:model="form.default_value">
                                <option value="">No default</option>
                                @foreach (array_filter(array_map('trim', explode("\n", $form['options']))) as $option)
                                    <option value="{{ $option }}">{{ $option }}</option>
                                @endforeach
                            </select>
                        @elseif ($type === \App\Enums\FieldType::Checkbox)
                            <select class="input" id="field-default" wire:model="form.default_value">
                                <option value="">Unticked</option>
                                <option value="1">Ticked</option>
                            </select>
                        @else
                            <input class="input" id="field-default" wire:model="form.default_value" @if ($type === \App\Enums\FieldType::Date) type="date" @elseif ($type === \App\Enums\FieldType::Time) type="time" @endif>
                        @endif
                    </div>
                @endif
                @if ($type === \App\Enums\FieldType::Text)
                    <div class="field">
                        <label for="field-length">Character limit <span class="text-faint">optional</span></label>
                        <input class="input" id="field-length" type="number" min="1" max="1000" wire:model="form.max_length" placeholder="255">
                        <x-field-error for="form.max_length" />
                    </div>
                @endif
            </div>

            <div class="field">
                <label for="field-summary">Summary <span class="text-faint">optional</span></label>
                <input class="input" id="field-summary" wire:model="form.summary" placeholder="What the field records, shown in the field library">
            </div>

            @if (! $editing && ! $forType && ! $forGroup)
                <label class="radio"><input type="checkbox" wire:model="addToAllTypes"><span class="radio-dot rules-box"></span>Add to every item type</label>
            @endif
        </div>
        <x-slot:actions>
            <button class="button button-secondary" type="button" wire:click="$set('showField', false)">Cancel</button>
            <button class="button button-primary" type="button" wire:click="save">{{ $editing ? 'Save field' : 'Create field' }}</button>
        </x-slot:actions>
    </x-dialog>
</div>
