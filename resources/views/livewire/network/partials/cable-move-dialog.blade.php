{{-- Add or remove cables: one line, one shelf, how many, and the fields asked for cables. --}}
@php
    $going = $moveForm['direction'] === 'in';
    $chosen = $this->cableLines->firstWhere('id', (int) $moveForm['part']);
    $source = $this->moveSources->first(fn ($stock) => (string) ($stock->shelf_id ?? 'loose') === (string) $moveForm['shelf']);
    $there = $source?->on_hand ?? 0;
    $count = max(0, (int) $moveForm['quantity']);
    $siteTotal = (int) $this->moveSources->sum('on_hand');
@endphp
<x-dialog model="showMove" wide :title="$going ? 'Add cables' : 'Remove cables'" :lead="$this->site->name">
    <form id="move-form" wire:submit="saveMove">
        <fieldset class="segment network-form-gap">
            <legend class="visually-hidden">Add or remove</legend>
            <label class="segment-option"><input type="radio" name="move-direction" value="in" wire:model.live="moveForm.direction">Add</label>
            <label class="segment-option"><input type="radio" name="move-direction" value="out" wire:model.live="moveForm.direction">Remove</label>
        </fieldset>

        @php($choices = $this->cableChoices)
        <div class="cable-steps network-form-gap">
            @foreach (['kind' => 'Kind', 'length' => 'Length', 'colour' => 'Colour', 'connector' => 'Connector'] as $step => $stepLabel)
                <div class="field">
                    <label for="move-{{ $step }}">{{ $stepLabel }}</label>
                    <select class="input" id="move-{{ $step }}" wire:model.live="moveForm.{{ $step }}" @disabled($step !== 'kind' && $choices[$step]->isEmpty()) @error('moveForm.part') aria-invalid="true" @enderror>
                        <option value="">Choose</option>
                        @foreach ($choices[$step] as $choice)
                            <option value="{{ $choice['value'] }}">{{ $choice['label'] }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
        </div>
        <x-field-error for="moveForm.part" />

        <div class="quantity-row network-form-gap">
            <div class="field grow">
                <label for="move-shelf">{{ $going ? 'Put them on' : 'Take them from' }}</label>
                @if ($this->site->is_mobile)
                    <input class="input" id="move-shelf" value="Loose at {{ $this->site->name }}" readonly>
                @elseif ($going)
                    <select class="input" id="move-shelf" wire:model.live="moveForm.shelf" @error('moveForm.shelf') aria-invalid="true" aria-describedby="moveForm-shelf-error" @enderror>
                        <option value="">Choose a shelf</option>
                        @foreach ($this->shelfRooms as $room)
                            <optgroup label="{{ $room->name }}">
                                @foreach ($room->shelves as $shelf)
                                    @php($held = $this->moveSources->firstWhere('shelf_id', $shelf->id)?->on_hand)
                                    <option value="{{ $shelf->id }}">{{ $shelf->code }}{{ $shelf->holds ? ' · '.$shelf->holds : '' }}{{ $held ? ' · '.$held.' there' : '' }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                @else
                    <select class="input" id="move-shelf" wire:model.live="moveForm.shelf" @error('moveForm.shelf') aria-invalid="true" aria-describedby="moveForm-shelf-error" @enderror>
                        <option value="">{{ $this->moveSources->isEmpty() ? 'None at this site' : 'Choose a shelf' }}</option>
                        @foreach ($this->moveSources as $stock)
                            <option value="{{ $stock->shelf_id ?? 'loose' }}">{{ $stock->shelf ? $stock->shelf->room->name.' › '.$stock->shelf->code : 'Loose' }} · {{ $stock->on_hand }} there</option>
                        @endforeach
                    </select>
                @endif
                <x-field-error for="moveForm.shelf" />
            </div>
            <div class="field">
                <label for="move-quantity">How many</label>
                <input class="input network-low" id="move-quantity" type="number" min="1" inputmode="numeric" wire:model.live.debounce.300ms="moveForm.quantity" @error('moveForm.quantity') aria-invalid="true" aria-describedby="moveForm-quantity-error" @enderror>
            </div>
        </div>
        <x-field-error for="moveForm.quantity" />
        @if ($chosen && ($moveForm['shelf'] !== '' || $this->site->is_mobile) && $count > 0)
            <div class="field-hint" role="status">
                {{ $source?->shelf?->code ?? ($moveForm['shelf'] === 'loose' ? 'Loose' : 'That shelf') }} goes from {{ $there }} to {{ $going ? $there + $count : $there - $count }}.
                {{ $this->site->name }} goes from {{ $siteTotal }} to {{ $going ? $siteTotal + $count : $siteTotal - $count }}.
            </div>
        @endif

        <div class="dialog-section">
            <h3 class="dialog-section-title">{{ $going ? 'Where they came from' : 'Where they are going' }}</h3>
            <div class="field">
                <label for="move-reference">Reference <span class="text-faint">optional</span></label>
                <input class="input" id="move-reference" wire:model="moveForm.reference" placeholder="{{ $going ? 'Supplier or delivery note' : 'Job or person' }}">
            </div>
            @foreach ($this->cableFields()->entries() as $entry)
                <x-custom-field :entry="$entry" prefix="asked" />
            @endforeach
            <div class="field">
                <label for="move-note">Note <span class="text-faint">optional</span></label>
                <textarea class="input textarea-short" id="move-note" wire:model="moveForm.note"></textarea>
            </div>
        </div>
    </form>
    <x-slot:actions>
        <button class="button button-secondary" type="button" wire:click="$set('showMove', false)">Cancel</button>
        <button class="button button-primary" type="submit" form="move-form" wire:loading.attr="disabled" wire:target="saveMove">{{ ($going ? 'Add ' : 'Remove ').($count ?: '') }}</button>
    </x-slot:actions>
</x-dialog>
