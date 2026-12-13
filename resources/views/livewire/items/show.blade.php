<div class="page-root">
    <x-topbar>
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('items.index') }}">Items</a>
            @if ($item->type)
                <span aria-hidden="true">/</span><a href="{{ route('items.index', ['type' => $item->item_type_id]) }}">{{ $item->type->name }}</a>
            @endif
            <span aria-hidden="true">/</span><span aria-current="page">{{ $item->sku }}</span>
        </nav>
        <div class="topbar-actions">
            <a class="button button-secondary" href="{{ route('labels', ['items' => $item->id]) }}" target="_blank" rel="noopener">Print label</a>
            @can('edit-items')
                <button class="button button-secondary" type="button" wire:click="openDuplicate"><x-icon name="copy" size="small" />Duplicate</button>
                <a class="button button-secondary" href="{{ route('items.edit', $item) }}">Edit</a>
            @endcan
        </div>
    </x-topbar>

    <main class="app-body detail-layout" id="content">

        <div class="detail-main">
            @php($onHand = $here?->on_hand ?? 0)
            <div class="detail-head">
                <div class="detail-title">
                    <h1>{{ $item->name }}</h1>
                    <div class="page-meta">{{ collect([$item->sku, $item->subtitle()])->filter()->join(' · ') }}</div>
                    @tags
                        @if ($item->tags->isNotEmpty())
                            <div class="chip-list detail-tags">
                                @foreach ($item->tags as $tag)
                                    <a class="chip-link" href="{{ route('items.index', ['tag' => $tag->id]) }}"><x-item-tag :tag="$tag" /></a>
                                @endforeach
                            </div>
                        @endif
                    @endtags
                </div>
                <div class="detail-actions">
                    <span class="tag {{ $here?->statusTag() ?? 'tag-danger' }}">{{ $here?->statusLabel() ?? 'Not stocked here' }}</span>
                    @can('move-stock')
                        <a class="button button-secondary" href="{{ route('stock.in', ['add' => $item->id]) }}"><x-icon name="check-in" size="small" />Check in</a>
                        @if ($onHand > 0)
                            <a class="button button-primary" href="{{ route('stock.out', ['add' => $item->id]) }}"><x-icon name="check-out" size="small" />Check out</a>
                        @endif
                        @if ($this->sources->isNotEmpty())
                            <button class="button button-secondary" type="button" wire:click="openMove"><x-icon name="move" size="small" />Move stock</button>
                        @endif
                    @endcan
                </div>
            </div>

            <section class="detail-section" aria-labelledby="locations-title">
                <div class="section-head">
                    <h2 class="section-title" id="locations-title">Stock locations</h2>
                </div>
                @if ($breakdown->sum('on_hand') === 0)
                    <x-state title="None in stock anywhere">Check it in and choose where it goes, and it is listed here by site and place.</x-state>
                @else
                    @php($movable = auth()->user()->can('move-stock') ? $this->sources->pluck('id') : collect())
                    <div class="table-scroll locations-table">
                        <table class="table table-fixed table-numeric table-plain table-matrix">
                            <thead>
                            <tr>
                                <th>Place</th>
                                <th class="align-right column-count">In stock</th>
                                <th class="column-checked">Last checked</th>
                                @if ($movable->isNotEmpty())<th class="column-place-move"><span class="visually-hidden">Move</span></th>@endif
                            </tr>
                            </thead>
                            @foreach ($breakdown as $level)
                                <tbody wire:key="where-{{ $level->id }}">
                                <tr class="locations-site" id="where-site-{{ $level->site_id }}" @if ($level->site_id === $this->site->id) data-current="true" @endif>
                                    @php($heldHere = $reservations->where('site_id', $level->site_id)->sum('quantity'))
                                    <th scope="colgroup">{{ $level->site->name }}@if ($heldHere > 0) <span class="reserve-count">· {{ number_format($heldHere) }} reserved, {{ number_format(max(0, $level->on_hand - $heldHere)) }} free</span>@endif</th>
                                    <td class="align-right"><span @class(['in-stock', 'in-stock-zero' => $level->on_hand <= 0, 'in-stock-low' => $level->isLow()])>{{ number_format($level->on_hand) }}</span></td>
                                    <td></td>
                                    @if ($movable->isNotEmpty())<td></td>@endif
                                </tr>
                                @forelse ($level->places->sortByDesc('on_hand') as $place)
                                    <tr wire:key="place-{{ $place->id }}">
                                        <td class="locations-place"><span class="place-code">@foreach (explode(' › ', $place->path()) as $segment)@unless ($loop->first) › @endunless<span class="locations-segment">{{ $segment }}</span>@endforeach</span></td>
                                        <td class="align-right">{{ number_format($place->on_hand) }}</td>
                                        <td class="column-checked text-dim">{{ $place->last_counted_at?->diffForHumans() ?? 'Not yet' }}</td>
                                        @if ($movable->isNotEmpty())
                                            <td class="cell-actions">
                                                @if ($movable->contains($place->id))
                                                    <button class="button button-ghost button-small" type="button" wire:click="openMove({{ $place->id }})" aria-label="Move stock from {{ $place->path() }}">Move</button>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr><td colspan="{{ $movable->isNotEmpty() ? 4 : 3 }}" class="locations-place text-dim">None here now.</td></tr>
                                @endforelse
                                </tbody>
                            @endforeach
                            @if ($breakdown->count() > 1)
                                <tbody>
                                <tr class="locations-total">
                                    <td>All sites</td>
                                    <td class="align-right">{{ number_format($breakdown->sum('on_hand')) }}</td>
                                    <td></td>
                                    @if ($movable->isNotEmpty())<td></td>@endif
                                </tr>
                                </tbody>
                            @endif
                        </table>
                    </div>
                @endif
            </section>

            <section class="detail-section" aria-labelledby="reservations-title">
                <div class="section-head">
                    <h2 class="section-title" id="reservations-title">Reservations</h2>
                    @can('move-stock')
                        @if ($this->reservable->isNotEmpty())
                            <button class="button button-secondary button-small" type="button" wire:click="openReserve">Reserve stock</button>
                        @endif
                    @endcan
                </div>
                @if ($reservations->isEmpty())
                    <x-state title="Nothing reserved">Reserve stock to hold it for a job. It stays in stock, but cannot be checked out or moved to another site until the reservation is removed.</x-state>
                @else
                    @php($canRelease = auth()->user()->can('move-stock') ? $this->moveSites->pluck('id') : collect())
                    <div class="table-scroll reserve-table">
                        <table class="table table-fixed table-numeric">
                            <thead><tr><th class="align-right column-qty">Qty</th><th class="column-site">Site</th><th data-main>Note</th><th class="column-user">By</th><th class="column-actions"><span class="visually-hidden">Remove</span></th></tr></thead>
                            <tbody>
                            @foreach ($reservations as $reservation)
                                <tr wire:key="reservation-{{ $reservation->id }}">
                                    <td class="align-right">{{ number_format($reservation->quantity) }}</td>
                                    <td class="text-muted">{{ $reservation->site->name }}</td>
                                    <td class="reserve-note">{{ $reservation->note ?? 'No note' }}</td>
                                    <td class="text-muted" title="{{ $reservation->created_at->format('j M Y H:i') }}">{{ $reservation->actorShortName() }} · {{ $reservation->created_at->format('j M') }}</td>
                                    <td class="cell-actions">
                                        @if ($canRelease->contains($reservation->site_id))
                                            <button class="button button-quiet button-small" type="button" wire:click="releaseReservation({{ $reservation->id }})" data-confirm-title="Remove this reservation?" data-confirm-action="Remove reservation" wire:confirm="Remove the reservation of {{ $reservation->quantity }} at {{ $reservation->site->name }}? The stock becomes free to check out.">Remove</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="detail-section" aria-labelledby="history-title">
            <div class="section-head">
                <h2 class="section-title" id="history-title">Recent movements</h2>
                <a href="{{ route('movements.index', ['item' => $item->id]) }}">Full history</a>
            </div>
            @if ($history->isEmpty())
                <x-state title="Nothing has moved at {{ $this->site->name }}">Every check in, check out and stock check of this item is listed here.</x-state>
            @else
                <div class="table-scroll detail-history">
                    <table class="table table-fixed table-numeric">
                        <thead><tr><th class="column-when">When</th><th class="column-move">Move</th><th class="column-place">Place</th><th class="align-right column-qty">Qty</th><th class="align-right column-after">After</th><th>Reference</th><th class="column-user">By</th></tr></thead>
                        <tbody>
                        @foreach ($history as $movement)
                            <tr wire:key="history-{{ $movement->id }}">
                                <td class="text-dim">{{ $movement->whenLabel() }}</td>
                                <td><span class="tag {{ $movement->type->tag() }}">{{ $movement->type->label() }}</span></td>
                                <td class="mono text-muted place-code" title="{{ $movement->whereLabel() }}">{{ $movement->whereLabel() }}</td>
                                <td class="align-right">{{ $movement->displayQuantity() }}</td>
                                <td class="align-right">{{ $movement->on_hand_after }}</td>
                                <td class="text-muted" title="{{ $movement->fieldEntries->map->summary()->join(' · ') }}">{{ collect([$movement->reference ?? $movement->note ?? $movement->number()])->merge($movement->fieldEntries->map(fn ($entry) => $entry->field->present($entry->value)))->filter()->join(' · ') }}</td>
                                <td class="text-muted">{{ $movement->actorShortName() }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            </section>
        </div>

        <aside class="detail-media" aria-label="Photo and details">
            <div class="thumb thumb-photo" @if ($photo) role="img" aria-label="Photo of {{ $item->name }}" @endif>
                @if ($photo)
                    <img src="{{ $photo->url() }}" alt="">
                @else
                    <span>No photo yet<br>{{ implode(' ', $item->thumbLines()) }}</span>
                @endif
            </div>
            <div class="row detail-thumbs">
                @foreach ($item->photos as $each)
                    <button class="thumb" style="--size: 48px" type="button" wire:click="$set('photoId', {{ $each->id }})" aria-pressed="{{ $photo?->is($each) ? 'true' : 'false' }}" aria-label="Show photo {{ $loop->iteration }}">
                        <img src="{{ $each->url() }}" alt="">
                    </button>
                @endforeach
            </div>

            <h2 class="eyebrow detail-spec-title">Details</h2>
            <div class="spec">
                <div class="spec-row"><span>SKU</span><span>{{ $item->sku }}</span></div>
                <div class="spec-row"><span>Type</span><span>{{ $item->type?->name ?? 'none' }}</span></div>
                <div class="spec-row"><span>Manufacturer</span><span>{{ $item->manufacturer?->name ?? 'not set' }}</span></div>
                @barcodes
                    <div class="spec-row"><span>Barcode</span><span class="mono">{{ $item->barcode ?: 'none' }}</span></div>
                @endbarcodes
                <div class="spec-row"><span>Counted</span><span>{{ $item->isSerialised() ? 'By serial' : 'By quantity' }}</span></div>
                @if ($here?->low_stock_at)
                    <div class="spec-row"><span>Low stock at</span><span class="numeric">{{ number_format($here->low_stock_at) }}</span></div>
                @endif
            </div>
            @foreach ($details as $section)
                @if ($section['heading'] || ! $loop->first)
                    <h3 class="eyebrow detail-spec-title">{{ $section['heading'] ?? 'Other details' }}</h3>
                @endif
                <div @class(['spec', 'detail-spec-more' => ! $section['heading']])>
                    @foreach ($section['rows'] as $detail)
                        <div class="spec-row"><span>{{ $detail['label'] }}</span><span>{{ $detail['value'] }}</span></div>
                    @endforeach
                </div>
            @endforeach
            @if ($item->description)
                <p class="detail-description">{{ $item->description }}</p>
            @endif
        </aside>
    </main>

    @can('move-stock')
        <x-dialog model="showMove" title="Move stock" :lead="$item->name">
            @php($source = $this->sources->firstWhere('id', (int) $moveForm['from']))
            <div class="stack move-form">
                <div class="field">
                    <label for="move-from">From</label>
                    <select class="input" id="move-from" wire:model.live="moveForm.from" @error('moveForm.from') aria-invalid="true" aria-describedby="moveForm-from-error" @enderror>
                        @foreach ($this->sources->groupBy(fn ($place) => $place->level->site->name) as $siteName => $places)
                            <optgroup label="{{ $siteName }}">
                                @foreach ($places as $place)
                                    <option value="{{ $place->id }}">{{ $place->path() }} · {{ number_format($place->on_hand) }} in stock</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <x-field-error for="moveForm.from" />
                </div>

                <div class="field">
                    <label for="move-quantity">How many</label>
                    <input class="input move-quantity" id="move-quantity" type="number" min="1" @if ($source) max="{{ $source->on_hand }}" @endif inputmode="numeric" wire:model="moveForm.quantity" aria-describedby="move-quantity-hint @error('moveForm.quantity') moveForm-quantity-error @enderror" @error('moveForm.quantity') aria-invalid="true" @enderror>
                    @if ($source)
                        <div class="field-hint" id="move-quantity-hint">Up to {{ number_format($source->on_hand) }}.</div>
                    @endif
                    <x-field-error for="moveForm.quantity" />
                </div>

                <div class="field-grid">
                    @if ($this->moveSites->count() > 1)
                        <div class="field">
                            <label for="move-site">To site</label>
                            <select class="input" id="move-site" wire:model.live="moveForm.toSite">
                                @foreach ($this->moveSites as $each)
                                    <option value="{{ $each->id }}">{{ $each->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="field">
                        <label for="move-to">To</label>
                        @php($destination = $this->destinations)
                        <select class="input" id="move-to" wire:model="moveForm.to" @error('moveForm.to') aria-invalid="true" aria-describedby="moveForm-to-error" @enderror>
                            <option value="">Choose a place</option>
                            @if ($destination['site']?->is_mobile)
                                <option value="loose">Loose at {{ $destination['site']->name }}</option>
                            @endif
                            @foreach ($destination['rooms'] as $room)
                                <optgroup label="{{ $room['name'] }}">
                                    <option value="{{ $room['token'] }}">{{ $room['name'] }}, no shelf</option>
                                    @foreach ($room['shelves'] as $shelf)
                                        <option value="{{ $shelf['token'] }}">Shelf {{ $shelf['code'] }}{{ $shelf['holds'] ? ' · '.$shelf['holds'] : '' }}</option>
                                        @foreach ($shelf['containers'] as $container)
                                            <option value="{{ $container['token'] }}">{{ $container['code'] }}{{ $container['holds'] ? ' · '.$container['holds'] : '' }}</option>
                                        @endforeach
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <x-field-error for="moveForm.to" />
                    </div>
                </div>

                <div class="field">
                    <label for="move-ticket">Ticket ID @unless (\App\Support\Settings::get('move_requires_ticket'))<span class="text-dim">(optional)</span>@endunless</label>
                    <input class="input mono" id="move-ticket" wire:model="moveForm.ticket" autocomplete="off" @error('moveForm.ticket') aria-invalid="true" aria-describedby="moveForm-ticket-error" @enderror>
                    <x-field-error for="moveForm.ticket" />
                </div>

                <div class="field">
                    <label for="move-reason">Why @unless (\App\Support\Settings::get('move_requires_reason'))<span class="text-dim">(optional)</span>@endunless</label>
                    <textarea class="input" id="move-reason" rows="2" wire:model="moveForm.reason" placeholder="For example: rack C build, or returned from site visit" @error('moveForm.reason') aria-invalid="true" aria-describedby="moveForm-reason-error" @enderror></textarea>
                    <x-field-error for="moveForm.reason" />
                </div>
            </div>
            <x-slot:actions>
                <button class="button button-secondary" type="button" wire:click="$set('showMove', false)">Cancel</button>
                <button class="button button-primary" type="button" wire:click="move" wire:loading.attr="disabled" wire:target="move">Move stock</button>
            </x-slot:actions>
        </x-dialog>
    @endcan

    @can('move-stock')
        <x-dialog model="showReserve" title="Reserve stock" :lead="$item->name.'. Reserved stock stays in stock but cannot be checked out or moved to another site.'">
            @php($chosen = $this->reservable->first(fn ($row) => (string) $row->site->id === $reserveForm['site']))
            <div class="stack reserve-form">
                <div class="field">
                    <label for="reserve-site">Site</label>
                    <select class="input" id="reserve-site" wire:model.live="reserveForm.site" @error('reserveForm.site') aria-invalid="true" aria-describedby="reserveForm-site-error" @enderror>
                        @foreach ($this->reservable as $row)
                            <option value="{{ $row->site->id }}">{{ $row->site->name }} · {{ number_format($row->free) }} free</option>
                        @endforeach
                    </select>
                    <x-field-error for="reserveForm.site" />
                </div>
                <div class="field">
                    <label for="reserve-quantity">How many</label>
                    <input class="input move-quantity" id="reserve-quantity" type="number" min="1" @if ($chosen) max="{{ $chosen->free }}" @endif inputmode="numeric" wire:model="reserveForm.quantity" aria-describedby="reserve-quantity-hint @error('reserveForm.quantity') reserveForm-quantity-error @enderror" @error('reserveForm.quantity') aria-invalid="true" @enderror>
                    @if ($chosen)
                        <div class="field-hint" id="reserve-quantity-hint">{{ number_format($chosen->free) }} free at {{ $chosen->site->name }}.</div>
                    @endif
                    <x-field-error for="reserveForm.quantity" />
                </div>
                <div class="field">
                    <label for="reserve-note">Note <span class="text-faint">optional</span></label>
                    <textarea class="input" id="reserve-note" rows="2" maxlength="500" wire:model="reserveForm.note" placeholder="Who or what it is held for" @error('reserveForm.note') aria-invalid="true" aria-describedby="reserveForm-note-error" @enderror></textarea>
                    <x-field-error for="reserveForm.note" />
                </div>
            </div>
            <x-slot:actions>
                <button class="button button-secondary" type="button" wire:click="$set('showReserve', false)">Cancel</button>
                <button class="button button-primary" type="button" data-save-shortcut wire:click="reserve" wire:loading.attr="disabled" wire:target="reserve">Reserve</button>
            </x-slot:actions>
        </x-dialog>
    @endcan

    @can('edit-items')
        <x-dialog model="showDuplicate" title="Duplicate item" lead="Copies the details, custom fields and photos. The copy gets the next SKU and starts with no stock.">
            <div class="field">
                <label for="copy-name">New name</label>
                <input class="input" id="copy-name" wire:model="copyName" autocomplete="off" @error('copyName') aria-invalid="true" aria-describedby="copyName-error" @enderror>
                <x-field-error for="copyName" />
            </div>
            @if ($item->barcode && $scanning)
                <p class="field-hint">The barcode is not copied, so a scan still finds one item.</p>
            @endif
            <x-slot:actions>
                <button class="button button-secondary" type="button" wire:click="$set('showDuplicate', false)">Cancel</button>
                <button class="button button-primary" type="button" wire:click="duplicate" wire:loading.attr="disabled" wire:target="duplicate">Duplicate</button>
            </x-slot:actions>
        </x-dialog>
    @endcan
</div>
