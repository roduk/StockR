{{-- Add or edit one cable or optic line. Needs $category, $lists and $manufacturers. --}}
@php
    $cable = $category === \App\Enums\NetworkCategory::Cable;
    $noun = $cable ? 'cable line' : 'optic type';
@endphp
<x-dialog model="showPart" :title="($editing ? 'Edit ' : 'Add ').$noun" :lead="$cable ? 'One line per distinct cable: kind, length, colour and connector. Fibre cables have no colour.' : 'One type per distinct optic: form factor, speed, reach and vendor. Each optic of the type is then added by serial.'">
    <form id="part-form" wire:submit="savePart">
        <div class="field">
            <label for="part-kind">{{ $cable ? 'Cable kind' : 'Form factor' }}</label>
            <select class="input" id="part-kind" wire:model.live="partForm.kind_id" autofocus @error('partForm.kind_id') aria-invalid="true" aria-describedby="partForm-kind_id-error" @enderror>
                <option value="">Choose</option>
                @foreach ($this->kinds as $kind)
                    <option value="{{ $kind->id }}">{{ $kind->name }}@if ($kind->medium) ({{ strtolower(\App\Models\NetworkOption::MEDIUMS[$kind->medium]) }})@endif</option>
                @endforeach
            </select>
            <x-field-error for="partForm.kind_id" />
        </div>

        @if ($cable)
            <div class="field-grid network-form-gap">
                <div class="field">
                    <label for="part-length">Length (m)</label>
                    <input class="input" id="part-length" inputmode="decimal" wire:model="partForm.length_m" placeholder="Like 2 or 0.5" @error('partForm.length_m') aria-invalid="true" aria-describedby="partForm-length_m-error" @enderror>
                    <x-field-error for="partForm.length_m" />
                </div>
                <div class="field">
                    <label for="part-connector">Connector</label>
                    <select class="input" id="part-connector" wire:model="partForm.connector_id" @error('partForm.connector_id') aria-invalid="true" aria-describedby="partForm-connector_id-error" @enderror>
                        <option value="">Choose</option>
                        @foreach ($this->connectors as $connector)
                            <option value="{{ $connector->id }}">{{ $connector->name }}</option>
                        @endforeach
                    </select>
                    <x-field-error for="partForm.connector_id" />
                </div>
            </div>
            @unless ($this->chosenKind?->isFibre())
                <div class="field network-form-gap">
                    <label for="part-colour">Colour</label>
                    <select class="input" id="part-colour" wire:model="partForm.colour_id">
                        <option value="">No colour</option>
                        @foreach ($lists['colour'] as $colour)
                            <option value="{{ $colour->id }}">{{ $colour->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endunless
        @else
            <div class="field-grid network-form-gap">
                <div class="field">
                    <label for="part-speed">Speed</label>
                    <select class="input" id="part-speed" wire:model="partForm.speed_id" @error('partForm.speed_id') aria-invalid="true" aria-describedby="partForm-speed_id-error" @enderror>
                        <option value="">Choose</option>
                        @foreach ($lists['speed'] as $speed)
                            <option value="{{ $speed->id }}">{{ $speed->name }}</option>
                        @endforeach
                    </select>
                    <x-field-error for="partForm.speed_id" />
                </div>
                <div class="field">
                    <label for="part-reach">Reach</label>
                    <select class="input" id="part-reach" wire:model="partForm.reach_id" @error('partForm.reach_id') aria-invalid="true" aria-describedby="partForm-reach_id-error" @enderror>
                        <option value="">Choose</option>
                        @foreach ($lists['reach'] as $reach)
                            <option value="{{ $reach->id }}">{{ $reach->name }}</option>
                        @endforeach
                    </select>
                    <x-field-error for="partForm.reach_id" />
                </div>
            </div>
            <div class="field network-form-gap">
                <label for="part-vendor">Vendor</label>
                <select class="input" id="part-vendor" wire:model="partForm.manufacturer_id">
                    <option value="">Generic</option>
                    @foreach ($manufacturers as $maker)
                        <option value="{{ $maker->id }}">{{ $maker->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="field network-form-gap">
            <label for="part-low">Low stock at</label>
            <input class="input network-low" id="part-low" inputmode="numeric" wire:model="partForm.low_stock_at" @error('partForm.low_stock_at') aria-invalid="true" @enderror>
            <x-field-error for="partForm.low_stock_at" />
        </div>
    </form>

    @if ($editing)
        <div class="locations-danger">
            @if ($blocker = $this->partDeleteBlocker())
                <div class="locations-danger-title">Delete this {{ $noun }}</div>
                <p class="locations-danger-text">{{ $blocker }}</p>
            @else
                <div class="locations-danger-title">Delete this {{ $noun }}</div>
                <p class="locations-danger-text">None are in stock at any site. Deleting removes it and its change history.</p>
                <div><button class="button button-danger" type="button" wire:click="deletePart" data-confirm-title="Delete this {{ $noun }}?" data-confirm-action="Delete {{ $noun }}" data-confirm-tone="danger" wire:confirm="Delete this {{ $noun }} for good?">Delete {{ $noun }}</button></div>
            @endif
            <x-field-error for="partForm.delete" />
        </div>
    @endif

    <x-slot:actions>
        <button class="button button-quiet" type="button" wire:click="$set('showPart', false)">Cancel</button>
        <button class="button button-primary" type="submit" form="part-form">{{ $editing ? 'Save' : 'Add '.$noun }}</button>
    </x-slot:actions>
</x-dialog>
