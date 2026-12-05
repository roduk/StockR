<div class="page-root" x-data="draft(@js($this->draftKey()), @js($this->draftFields()))">
    <x-topbar>
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('network.cables') }}" wire:navigate>Cables</a>
            <span aria-hidden="true">/</span>
            @if ($shelf)
                <a href="{{ route('network.cables.check') }}" wire:click.prevent="finishLater">Stock check</a>
                <span aria-hidden="true">/</span><span aria-current="page">{{ $this->current ? 'Shelf '.$this->current->code : 'Loose stock' }}</span>
            @else
                <span aria-current="page">Stock check</span>
            @endif
        </nav>
    </x-topbar>

    <main class="app-body" id="content">
        @if (! $shelf)
            <div class="page-head">
                <div>
                    <h1>Cable stock check</h1>
                </div>
            </div>

            @if ($this->site->is_mobile)
                <x-state title="{{ $this->site->name }} holds cables loose">
                    Count everything held at this site in one go.
                    <x-slot:action><button class="button button-primary" type="button" wire:click="choose('loose')">Count loose cables</button></x-slot:action>
                </x-state>
            @else
                <form class="row check-scan" wire:submit="open">
                    <label class="visually-hidden" for="shelf-code">Shelf code</label>
                    <input class="input input-large grow mono" id="shelf-code" data-scan-target wire:model="code" placeholder="{{ $scanning ? 'Scan or type' : 'Type' }} a shelf label, like A-01" autocomplete="off" @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                    <x-camera-button class="button-large" />
                    <button class="button button-primary button-large" type="submit">Open shelf</button>
                </form>
                <x-field-error for="code" />

                @forelse ($this->rooms as $room)
                    <section class="check-room" aria-labelledby="room-{{ $room->id }}" wire:key="room-{{ $room->id }}">
                        <h2 class="eyebrow check-room-title" id="room-{{ $room->id }}">{{ $room->label() }}</h2>
                        @if ($room->shelves->isEmpty())
                            <div class="text-dim text-small">No shelves in this room.</div>
                        @else
                            <div class="check-shelves">
                                @foreach ($room->shelves as $each)
                                    <button class="card check-shelf" type="button" wire:click="choose('{{ $each->id }}')" wire:key="shelf-{{ $each->id }}">
                                        <span class="row row-between">
                                            <span class="check-shelf-code">{{ $each->code }}</span>
                                            @if ($each->cables && $this->isDue($each->countedAt))
                                                <span class="tag tag-warning">Due</span>
                                            @endif
                                        </span>
                                        @if ($each->holds)<span class="text-dim text-tiny">{{ $each->holds }}</span>@endif
                                        <span class="text-tiny">{{ number_format($each->cables) }} {{ Str::plural('cable', $each->cables) }} · counted {{ $each->countedAt?->diffForHumans() ?? 'never' }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </section>
                @empty
                    <x-state title="{{ $this->site->name }} has no shelves to check">Ask an admin to set up rooms and shelves on Locations.</x-state>
                @endforelse
            @endif
        @else
            @php($current = $this->current)
            <div class="page-head">
                <div>
                    <h1>{{ $current ? 'Cables on shelf '.$current->code : 'Loose cables' }}</h1>
                    <div class="page-meta">{{ $current ? $current->room->label().($current->holds ? ' · '.$current->holds : '') : $this->site->name }}</div>
                </div>
                <div class="page-actions">
                    <button class="button button-secondary" type="button" wire:click="finishLater">Back to shelves</button>
                    <x-key-hint />
                    <button class="button button-primary" type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" data-save-shortcut>Save stock check</button>
                </div>
            </div>
            <x-draft-note what="counts" class="section-gap" />


            @if ($this->lines->isEmpty() && empty($found))
                <x-state title="No cables are recorded here" class="section-gap">If you find cables here, add their lines below.</x-state>
            @else
                <div class="check-lines">
                    @foreach ($this->lines as $stock)
                        @php($counted = $counts[$stock->network_part_id] ?? '')
                        @php($difference = is_numeric($counted) ? (int) $counted - $stock->on_hand : null)
                        <div class="check-line" wire:key="line-{{ $stock->id }}">
                            <div class="grow">
                                <div class="check-part">{{ $stock->part->label() }}</div>
                                <div class="part-sub">{{ \App\Models\NetworkOption::MEDIUMS[$stock->part->kind->medium] ?? 'Cable' }}</div>
                            </div>
                            <div class="check-expected">
                                <span class="check-figure-label">Expected</span>
                                <span class="numeric">{{ $stock->on_hand }}</span>
                            </div>
                            <div class="check-count">
                                <label class="check-figure-label" for="count-{{ $stock->id }}">Counted</label>
                                <input class="input check-input" id="count-{{ $stock->id }}" type="number" min="0" inputmode="numeric" wire:model.live.debounce.300ms="counts.{{ $stock->network_part_id }}" @error('counts.'.$stock->network_part_id) aria-invalid="true" @enderror>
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
                    @foreach ($found as $partId => $value)
                        @if ($part = $this->foundParts->get($partId))
                            <div class="check-line check-line-found" wire:key="found-{{ $partId }}">
                                <div class="grow">
                                    <div class="check-part">{{ $part->label() }}</div>
                                    <div class="part-sub">Found here, not recorded on this shelf before</div>
                                </div>
                                <div class="check-count">
                                    <label class="check-figure-label" for="found-{{ $partId }}">Counted</label>
                                    <input class="input check-input" id="found-{{ $partId }}" type="number" min="0" inputmode="numeric" wire:model="found.{{ $partId }}" @error('found.'.$partId) aria-invalid="true" @enderror>
                                </div>
                                <button class="button button-quiet button-small" type="button" wire:click="dropFound({{ $partId }})">Remove</button>
                            </div>
                        @endif
                    @endforeach
                </div>
                @foreach ($errors->get('counts.*') + $errors->get('found.*') as $messages)
                    <div class="field-error">{{ $messages[0] }}</div>
                    @break
                @endforeach
            @endif

            <div class="check-extra">
                <div class="field">
                    <label for="add-line">Found a cable that is not listed?</label>
                    <select class="input" id="add-line" wire:model.live="addLine">
                        <option value="">Choose a cable line</option>
                        @foreach ($this->otherLines->groupBy(fn ($part) => $part->kind->name) as $kindName => $lines)
                            <optgroup label="{{ $kindName }}">
                                @foreach ($lines as $line)
                                    <option value="{{ $line->id }}">{{ $line->label() }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="note">Note <span class="text-faint">optional</span></label>
                    <input class="input" id="note" wire:model="note" placeholder="Anything worth knowing about this count">
                </div>
            </div>
        @endif
    </main>
</div>
