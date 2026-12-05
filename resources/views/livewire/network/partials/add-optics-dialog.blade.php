{{-- Add optics by serial: type, shelf, serials, each optic's fields and the fields asked for optics coming in. --}}
@php
    $unitEntries = \App\Support\AskedFields::forOptics('unitFields')->entries();
    $askedEntries = $this->addFields()->entries();
    $taken = $this->takenSerials;
    $ready = count($serials) - $taken->count();
@endphp
<x-dialog model="showAdd" wide title="Add optics" :lead="($scanning ? 'Scan' : 'Type').' each optic\'s serial. They are added to '.$this->site->name.' when you press Add.'">
    <form id="add-form" wire:submit="saveAdd">
        <div class="field-grid">
            <div class="field">
                <label for="add-part">Optic type</label>
                <select class="input" id="add-part" wire:model.live="addForm.part" @error('addForm.part') aria-invalid="true" aria-describedby="addForm-part-error" @enderror>
                    <option value="">Choose</option>
                    @foreach ($this->opticTypes->groupBy(fn ($part) => $part->kind->name) as $formFactor => $types)
                        <optgroup label="{{ $formFactor }}">
                            @foreach ($types as $type)
                                <option value="{{ $type->id }}">{{ $type->label() }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <x-field-error for="addForm.part" />
            </div>
            <div class="field">
                <label for="add-shelf">Put them on</label>
                @if ($this->site->is_mobile)
                    <input class="input" id="add-shelf" value="Loose at {{ $this->site->name }}" readonly>
                @else
                    <select class="input" id="add-shelf" wire:model="addForm.shelf" @error('addForm.shelf') aria-invalid="true" aria-describedby="addForm-shelf-error" @enderror>
                        <option value="">Choose a shelf</option>
                        @foreach ($this->shelfRooms as $room)
                            <optgroup label="{{ $room->name }}">
                                @foreach ($room->shelves as $shelf)
                                    <option value="{{ $shelf->id }}">{{ $shelf->code }}{{ $shelf->holds ? ' · '.$shelf->holds : '' }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                @endif
                <x-field-error for="addForm.shelf" />
            </div>
        </div>

        <div class="field network-form-gap">
            <label for="add-serial">Serial numbers</label>
            <textarea class="input mono serial-entry" id="add-serial" rows="1" wire:model="addForm.serial" placeholder="{{ $scanning ? 'Scan or type a serial' : 'Type a serial' }}"
                      @keydown.enter.prevent="$wire.addSerial()" @paste="setTimeout(() => $wire.addSerial(), 0)"></textarea>
            <x-field-error for="serials" />
        </div>
        @if ($serials)
            <ul class="serial-list" aria-label="Serials to add">
                @foreach ($serials as $serial)
                    <li class="serial-row" wire:key="serial-{{ $serial }}" @if ($taken->has($serial)) data-state="duplicate" @endif>
                        <span class="serial-text grow">{{ $serial }}</span>
                        @if ($unit = $taken->get($serial))
                            <span class="field-error serial-problem">Already in stock at {{ $unit->site->name }} on {{ $unit->shelfLabel() }}</span>
                        @endif
                        <button class="remove-line" type="button" wire:click="dropSerial(@js($serial))" aria-label="Take {{ $serial }} off the list"><x-icon name="close" size="small" /></button>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($unitEntries->isNotEmpty())
            <div class="dialog-section">
                <h3 class="dialog-section-title">Each optic</h3>
                <div class="field-grid">
                    @foreach ($unitEntries as $entry)
                        <x-custom-field :entry="$entry" prefix="unitFields" />
                    @endforeach
                </div>
            </div>
        @endif

        <div class="dialog-section">
            <h3 class="dialog-section-title">Where they came from</h3>
            <div class="field-grid">
                <div class="field">
                    <label for="add-reference">Reference <span class="text-faint">optional</span></label>
                    <input class="input" id="add-reference" wire:model="addForm.reference" placeholder="Supplier or delivery note">
                </div>
                @foreach ($askedEntries as $entry)
                    <x-custom-field :entry="$entry" prefix="addAsked" />
                @endforeach
            </div>
            <div class="field">
                <label for="add-note">Note <span class="text-faint">optional</span></label>
                <textarea class="input textarea-short" id="add-note" wire:model="addForm.note"></textarea>
            </div>
        </div>
    </form>
    <x-slot:actions>
        <button class="button button-secondary" type="button" wire:click="$set('showAdd', false)">Cancel</button>
        <button class="button button-primary" type="submit" form="add-form" wire:loading.attr="disabled" wire:target="saveAdd" @disabled($ready < 1 || $taken->isNotEmpty())>{{ $ready > 0 ? 'Add '.$ready.' '.Str::plural('optic', $ready) : 'Add optics' }}</button>
    </x-slot:actions>
</x-dialog>
