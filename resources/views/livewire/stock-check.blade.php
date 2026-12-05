<div class="page-root" x-data="draft(@js($this->draftKey()), @js($this->draftFields()))">
    <x-topbar.standard />

    <main class="app-body" id="content">
        @if (! $this->current && ! $this->floor)
            <div class="page-head">
                <div>
                    <h1>Stock check</h1>
                </div>
            </div>


            <form class="row check-scan" wire:submit="open">
                <label class="visually-hidden" for="shelf-code">Shelf or container code</label>
                <input class="input input-large grow mono" id="shelf-code" data-scan-target wire:model="code" placeholder="{{ $scanning ? 'Scan or type' : 'Type' }} a shelf label, like A-04" autocomplete="off" @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                <x-camera-button class="button-large" />
                <button class="button button-primary button-large" type="submit">Open shelf</button>
            </form>
            <x-field-error for="code" />

            @forelse ($this->rooms as $room)
                <section class="check-room" aria-labelledby="room-{{ $room->id }}" wire:key="room-{{ $room->id }}">
                    <h2 class="eyebrow check-room-title" id="room-{{ $room->id }}">{{ $room->label() }}</h2>
                    @if ($room->shelves->isEmpty() && ! $room->places_count)
                        <div class="text-dim text-small">No shelves in this room.</div>
                    @else
                        <div class="check-shelves">
                            @if ($room->places_count || $room->shelves->isEmpty())
                                @php($floorCounted = $room->floor_counted_at ? \Illuminate\Support\Carbon::parse($room->floor_counted_at) : null)
                                <button class="card check-shelf" type="button" wire:click="chooseRoom({{ $room->id }})" wire:key="floor-{{ $room->id }}">
                                    <span class="check-shelf-code">No shelf</span>
                                    <span class="text-dim text-tiny">Kept in {{ $room->name }}</span>
                                    <span class="text-tiny">{{ $room->places_count }} {{ Str::plural('item', $room->places_count) }} · counted {{ $floorCounted?->diffForHumans() ?? 'never' }}</span>
                                </button>
                            @endif
                            @foreach ($room->shelves as $each)
                                <button class="card check-shelf" type="button" wire:click="choose({{ $each->id }})" wire:key="shelf-{{ $each->id }}">
                                    <span class="row row-between">
                                        <span class="check-shelf-code">{{ $each->code }}</span>
                                        @if ($this->isDue($each->last_counted_at))
                                            <span class="tag tag-warning">Due</span>
                                        @endif
                                    </span>
                                    @if ($each->holds)<span class="text-dim text-tiny">{{ $each->holds }}</span>@endif
                                    <span class="text-tiny">{{ $each->places_count }} {{ Str::plural('item', $each->places_count) }} · counted {{ $each->last_counted_at?->diffForHumans() ?? 'never' }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif
                </section>
            @empty
                <x-state title="{{ $this->site->name }} has no shelves to check">
                    @can('manage')
                        Add rooms and shelves on the Locations page first.
                        <x-slot:action><a class="button button-secondary" href="{{ route('locations') }}">Open locations</a></x-slot:action>
                    @else
                        Ask an admin to set up rooms and shelves for this site.
                    @endcan
                </x-state>
            @endforelse
        @else
            @php($shelf = $this->current)
            <div class="page-head">
                <div>
                    @if ($shelf)
                        <h1>Shelf {{ $shelf->code }}</h1>
                        <div class="page-meta">{{ $shelf->room->label() }}{{ $shelf->holds ? ' · '.$shelf->holds : '' }} · last checked {{ $shelf->last_counted_at?->format('j M') ?? 'never' }}</div>
                    @else
                        <h1>{{ $this->floor->name }}, no shelf</h1>
                        <div class="page-meta">Items kept in {{ $this->floor->label() }} but not on a shelf</div>
                    @endif
                </div>
                <div class="page-actions">
                    <button class="button button-secondary" type="button" wire:click="finishLater">Back to shelves</button>
                    <x-key-hint />
                    <button class="button button-primary" type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" data-save-shortcut>Save stock check</button>
                </div>
            </div>

            <x-draft-note what="counts" class="section-gap" />


            @if ($this->lines->isEmpty() && empty($found))
                <x-state title="{{ $shelf ? 'Nothing is recorded on this shelf' : 'Nothing is recorded here' }}" class="section-gap">If you find items here, add them below.</x-state>
            @else
                <div class="check-lines">
                    @foreach ($this->lines as $place)
                        @php($counted = $counts[$place->id] ?? '')
                        @php($difference = is_numeric($counted) ? (int) $counted - $place->on_hand : null)
                        <div class="check-line" wire:key="line-{{ $place->id }}">
                            <div class="grow">
                                <div class="check-part">{{ $place->level->item->name }}</div>
                                <div class="part-sub">{{ $place->level->item->sku }}{{ $place->container ? ' · in '.$place->container->code : '' }}</div>
                            </div>
                            <div class="check-expected">
                                <span class="check-figure-label">Expected</span>
                                <span class="numeric">{{ $place->on_hand }}</span>
                            </div>
                            <div class="check-count">
                                <label class="check-figure-label" for="count-{{ $place->id }}">Counted</label>
                                <input class="input check-input" id="count-{{ $place->id }}" type="number" min="0" inputmode="numeric" wire:model.live.debounce.300ms="counts.{{ $place->id }}" @error('counts.'.$place->id) aria-invalid="true" @enderror>
                            </div>
                            <div class="check-difference" aria-live="polite">
                                @if ($difference === null)
                                    <span class="tag tag-warning">Enter a count</span>
                                @elseif ($difference === 0)
                                    <span class="tag tag-good">Matches</span>
                                @else
                                    <span class="tag tag-danger">{{ $difference > 0 ? '+' : '−' }}{{ abs($difference) }}</span>
                                @endif
                            </div>
                        </div>
                    @endforeach

                    @foreach ($this->foundItems as $item)
                        <div class="check-line check-line-found" wire:key="found-{{ $item->id }}">
                            <div class="grow">
                                <div class="check-part">{{ $item->name }}</div>
                                <div class="part-sub">{{ $item->sku }} · found here{{ ($held = $item->stockLevels->first()?->places ?? collect())->isNotEmpty() ? ', also at '.$held->map->code()->join(', ').'. Saving adds this '.($shelf ? 'shelf' : 'room').' as another place.' : ', not stocked at this site before.' }}</div>
                            </div>
                            <div class="check-count">
                                <label class="check-figure-label" for="found-{{ $item->id }}">Counted</label>
                                <input class="input check-input" id="found-{{ $item->id }}" type="number" min="0" inputmode="numeric" wire:model="found.{{ $item->id }}" @error('found.'.$item->id) aria-invalid="true" @enderror>
                            </div>
                            <button class="button button-quiet button-small" type="button" wire:click="dropFound({{ $item->id }})">Remove</button>
                        </div>
                    @endforeach
                </div>
                @foreach ($errors->get('counts.*') + $errors->get('found.*') as $messages)
                    <div class="field-error">{{ $messages[0] }}</div>
                    @break
                @endforeach
            @endif

            <div class="check-extra">
                <div class="field">
                    <label for="found-search">Found an item that is not listed?</label>
                    <div class="search">
                        <x-icon name="search" size="small" />
                        <input class="input" id="found-search" type="search" wire:model.live.debounce.250ms="search" placeholder="{{ $scanning ? 'Name, SKU or barcode' : 'Name or SKU' }}" autocomplete="off">
                    </div>
                </div>
                @if (trim($search) !== '')
                    <div class="stack check-results">
                        @forelse ($this->results as $result)
                            <div class="row finder-result" wire:key="result-{{ $result->id }}">
                                <div class="grow">
                                    <div class="finder-name">{{ $result->name }}</div>
                                    <div class="part-sub">{{ $result->sku }}</div>
                                </div>
                                <button class="button button-ghost button-small" type="button" wire:click="addFound({{ $result->id }})">Add</button>
                            </div>
                        @empty
                            <div class="text-dim text-small">No other item matches "{{ $search }}".</div>
                        @endforelse
                    </div>
                @endif

                <div class="field check-note">
                    <label for="check-note">Note <span class="text-faint">optional</span></label>
                    <input class="input" id="check-note" wire:model="note" placeholder="For example two damaged and binned">
                </div>
            </div>

            <div class="form-actions">
                <x-key-hint />
                <button class="button button-primary button-large" type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" data-save-shortcut>Save stock check</button>
            </div>
        @endif
    </main>
</div>
