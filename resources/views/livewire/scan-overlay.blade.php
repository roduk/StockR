{{-- Full-screen scanner; the Scan button opens it with $dispatch('open-scan'). --}}
<div>
    <dialog class="scan-overlay" wire:ignore.self x-data="scanner" x-ref="dialog" @open-scan.window="open()" @close="stop()" @cancel.prevent="close()" aria-labelledby="scan-title">
        <header class="scan-overlay-head">
            <h2 class="scan-overlay-title" id="scan-title">Scan</h2>
            <span class="scan-overlay-site">{{ $this->site->name }}</span>
            <button class="button button-quiet button-icon scan-overlay-close" type="button" @click="close()" aria-label="Close the scanner"><x-icon name="close" /></button>
        </header>

        <div class="scanner" wire:ignore>
            <video class="scanner-feed" x-ref="video" x-show="status === 'live'" playsinline muted aria-hidden="true"></video>
            <div class="scanner-feed scanner-placeholder" x-show="status !== 'live'" aria-hidden="true">
                <span x-show="status === 'starting'">Starting the camera…</span>
            </div>
            <div class="scanner-reticle" x-show="status === 'live'" aria-hidden="true">
                <span class="reticle-top-left"></span><span class="reticle-top-right"></span><span class="reticle-bottom-left"></span><span class="reticle-bottom-right"></span><span class="reticle-beam"></span>
            </div>
            <div class="scanner-hint" role="status">
                <span x-show="status === 'live' && !target">Point at an item, shelf or container label</span>
                <span x-show="status === 'live' && target" x-text="target?.dataset.scanTarget === 'keep' ? 'Each code read goes straight onto this page' : 'The code read goes into this page'"></span>
                <span x-show="status === 'insecure'" x-cloak>The camera only works when StockR is opened over https. Type the code below.</span>
                <span x-show="status === 'denied'" x-cloak>Camera access was blocked. Allow it in the browser's site settings, or type the code below.</span>
                <span x-show="status === 'unavailable'" x-cloak>No camera could be started. Type the code below.</span>
            </div>
        </div>

        <form class="scan-overlay-manual" @submit.prevent="typed()">
            <label class="visually-hidden" for="scan-code">Barcode, SKU or shelf code</label>
            <input class="input mono" id="scan-code" x-ref="typed" wire:model="code" placeholder="Or type the code" autocomplete="off" autocapitalize="off" spellcheck="false">
            <button class="button button-primary" type="submit">Find</button>
        </form>

        {{-- On a page with its own scan box, codes go there; this says what went. --}}
        <section class="sheet" aria-live="polite" x-show="target" x-cloak>
            <div class="sheet-name" x-text="fed ? 'Sent ' + fed + ' to this page' : 'Ready'"></div>
            <div class="sheet-sub" x-text="target?.dataset.scanTarget === 'keep' ? 'Scan the next one, or close to see the list.' : 'The scanner closes once a code is read.'"></div>
        </section>

        <section class="sheet" aria-live="polite" x-show="!target">
            @if ($message)
                <x-state kind="error" title="Not found">{{ $message }}</x-state>
            @elseif ($item)
                <div class="row sheet-item">
                    <x-thumb :item="$item" :size="52" />
                    <div class="grow">
                        <div class="sheet-name">{{ $item->name }}</div>
                        <div class="sheet-sub"><span class="mono">{{ $item->sku }}</span> · <span class="place-code">{{ $level ? $level->shortPath() : 'not stocked at '.$this->site->name }}</span></div>
                    </div>
                    <div class="align-right">
                        <div class="stat-value sheet-count {{ $level?->figureClass() ?? 'in-stock-zero' }}">{{ $level?->on_hand ?? 0 }}</div>
                        <div class="text-dim sheet-unit">in stock</div>
                    </div>
                </div>
                <div class="row sheet-actions">
                    @can('move-stock')
                        <a class="button button-secondary grow" href="{{ route('stock.in', ['add' => $item->id]) }}"><x-icon name="check-in" size="small" />Check in</a>
                        @if ($level && $level->on_hand > 0)
                            <a class="button button-secondary grow" href="{{ route('stock.out', ['add' => $item->id]) }}"><x-icon name="check-out" size="small" />Check out</a>
                        @endif
                    @endcan
                    <a class="button button-primary grow" href="{{ route('items.show', $item) }}">Open item</a>
                </div>
            @elseif ($place)
                <div class="sheet-name">{{ $place instanceof \App\Models\Container ? 'Container' : 'Shelf' }} <span class="mono place-code">{{ $place->code }}</span></div>
                <div class="sheet-sub">{{ $shelf->room->label() }} · {{ $place->stock_levels_count }} {{ Str::plural('SKU', $place->stock_levels_count) }} · {{ number_format($place->units ?? 0) }} units</div>
                <div class="row sheet-actions">
                    @can('count-stock')
                        <a class="button button-primary grow" href="{{ route('stock.check', ['shelf' => $shelf->id]) }}"><x-icon name="count" size="small" />Stock check</a>
                    @endcan
                    @can('manage')
                        <a class="button button-secondary grow" href="{{ route('locations', ['room' => $shelf->room_id, 'shelf' => $shelf->id]) }}">Open in Locations</a>
                    @endcan
                </div>
            @else
                <div class="sheet-name">Nothing scanned yet</div>
                <div class="sheet-sub">Scan an item to check it in or out, or a shelf label to see what it holds.</div>
            @endif
        </section>
    </dialog>
</div>
