{{-- Scan box (when barcodes are on) and item search, shared by check in and check out. --}}
@barcodes
@php($scannedItem = $this->lastScanned ? $this->staged->get($this->lastScanned)?->item : null)

<label @class(['scan-box', 'scan-box-hit' => $scannedItem && $direction === 'out']) for="scan-input">
    <input class="visually-hidden" id="scan-input" data-scan-target="keep" wire:model="scan" wire:keydown.enter.prevent="scanned" autocomplete="off" autofocus aria-describedby="scan-hint">
    @if ($scannedItem && $direction === 'out')
        <span class="row scan-hit">
            <x-thumb :item="$scannedItem" />
            <span>
                <span class="scan-hit-name">{{ $scannedItem->name }}</span>
                <span class="scan-hit-meta text-accent">Scanned · {{ $this->staged->get($this->lastScanned)->onHand }} in stock</span>
            </span>
        </span>
        <span class="scan-box-hint" id="scan-hint">Scan the next item to add it</span>
    @else
        <x-icon name="scan" size="large" class="scan-box-icon" />
        <span class="scan-box-title">Ready to scan</span>
        <span class="scan-box-hint" id="scan-hint">Scan a barcode, or search below</span>
    @endif
</label>
<x-camera-button class="button-block scan-camera">Scan with the camera</x-camera-button>
@endbarcodes

@if ($this->scanMessage)
    <div class="field-error" role="alert">{{ $this->scanMessage }}</div>
@endif

<div class="field">
    <label for="find">Find an item</label>
    <div class="search">
        <x-icon name="search" size="small" />
        <input class="input" id="find" type="search" wire:model.live.debounce.250ms="search" wire:keydown.enter.prevent="addFirstResult" placeholder="{{ $scanning ? 'Name, SKU or barcode' : 'Name or SKU' }}" autocomplete="off" @unless ($scanning) autofocus @endunless>
    </div>
</div>

@if (trim($this->search) !== '')
    <div class="stack finder-results" wire:loading.attr="aria-busy" wire:target="search">
        @forelse ($this->results as $result)
            @php($level = $result->stockLevels->first())
            <div @class(['row', 'finder-result', 'finder-result-first' => $loop->first]) wire:key="result-{{ $result->id }}">
                <x-thumb :item="$result" :size="34" />
                <div class="grow">
                    <div class="finder-name">{{ $result->name }}</div>
                    <div class="part-sub">{{ $result->sku }} · {{ $level ? $level->on_hand.' in stock' : 'not stocked at '.$this->site->name }}</div>
                </div>
                <button class="button button-ghost button-small" type="button" wire:click="addItem({{ $result->id }})" aria-label="Add {{ $result->name }}">Add</button>
            </div>
        @empty
            <div class="text-dim text-small">No item matches "{{ $this->search }}".</div>
        @endforelse
    </div>
@endif
