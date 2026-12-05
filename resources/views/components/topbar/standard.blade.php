@props(['search' => ''])
<x-topbar>
    @if ($attributes->whereStartsWith('wire:')->isNotEmpty())
        {{-- On Items the box filters the list itself, so it needs no dropdown. --}}
        <form class="search topbar-search" action="{{ route('items.index') }}" method="get" role="search">
            <x-icon name="search" size="small" />
            <label class="visually-hidden" for="topbar-search">{{ $scanning ? 'Search items, SKUs, barcodes' : 'Search items and SKUs' }}</label>
            <input class="input" id="topbar-search" type="search" name="search" value="{{ $search }}" placeholder="{{ $scanning ? 'Search items, SKUs, barcodes' : 'Search items and SKUs' }}" {{ $attributes->whereStartsWith('wire:') }}>
        </form>
    @else
        <livewire:quick-search />
    @endif
    <div class="topbar-actions">
        <livewire:site-switcher />
        @barcodes
            <button class="button button-primary" type="button" x-data @click="$dispatch('open-scan')"><x-icon name="scan" size="small" />Scan</button>
        @endbarcodes
    </div>
</x-topbar>
