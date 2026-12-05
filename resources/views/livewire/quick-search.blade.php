<form class="search topbar-search quick-search" action="{{ route('items.index') }}" method="get" role="search"
      x-data="quickSearch" @click.outside="open = false" @keydown.escape="close()">
    <x-icon name="search" size="small" />
    <label class="visually-hidden" for="topbar-search">{{ $scanning ? 'Search items, SKUs, barcodes' : 'Search items and SKUs' }}</label>
    <input class="input" id="topbar-search" type="search" name="search" autocomplete="off" placeholder="{{ $scanning ? 'Search items, SKUs, barcodes' : 'Search items and SKUs' }}"
           wire:model.live.debounce.150ms="term" @input="open = true; active = -1" @focus="open = $el.value.trim() !== ''"
           @keydown.down.prevent="step(1)" @keydown.up.prevent="step(-1)" @keydown.enter="choose($event)"
           role="combobox" aria-autocomplete="list" aria-controls="quick-results" :aria-expanded="open ? 'true' : 'false'"
           :aria-activedescendant="active >= 0 ? 'quick-result-' + active : null">
    <kbd class="quick-key" aria-hidden="true">/</kbd>

    <div class="quick-panel" id="quick-results" x-show="open && $wire.term.trim() !== ''" x-cloak>
        <div class="quick-loading" wire:loading.delay wire:target="term">Searching</div>
        @if (trim($term) !== '')
            @if ($this->results->isEmpty())
                <p class="quick-empty">No items match "{{ $term }}". Try fewer letters, or a SKU{{ $scanning ? ' or barcode' : '' }}.</p>
            @else
                <ul class="quick-list" role="listbox" aria-label="Items">
                    @foreach ($this->results as $index => $item)
                        @php $level = $item->stockLevels->first(); @endphp
                        <li role="option" id="quick-result-{{ $index }}" wire:key="quick-{{ $item->id }}" :aria-selected="active === {{ $index }} ? 'true' : 'false'">
                            <a class="quick-result" href="{{ route('items.show', $item) }}" wire:navigate @mouseenter="active = {{ $index }}">
                                <x-thumb :item="$item" :size="32" />
                                <span class="quick-text">
                                    <span class="quick-name">{{ $item->name }}</span>
                                    <span class="quick-sub">{{ $item->sku }}@if ($level?->shelf) · {{ $level->code() }}@endif</span>
                                </span>
                                <span class="quick-stock"><span class="{{ $level?->figureClass() ?? 'in-stock in-stock-zero' }}">{{ number_format($level?->on_hand ?? 0) }}</span> <span class="quick-site">at {{ $this->site->name }}</span></span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
            <button class="quick-all" type="submit">See every item matching "{{ $term }}"</button>
        @endif
    </div>
</form>
