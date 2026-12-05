<div class="page-root" x-data="draft(@js($this->draftKey()), @js($this->draftFields()))">
    <x-topbar>
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('network.optics') }}" wire:navigate>Optics</a>
            <span aria-hidden="true">/</span>
            @if ($shelf)
                <a href="{{ route('network.optics.check') }}" wire:click.prevent="finishLater">Stock check</a>
                <span aria-hidden="true">/</span><span aria-current="page">{{ $this->current ? 'Shelf '.$this->current->code : 'Loose optics' }}</span>
            @else
                <span aria-current="page">Stock check</span>
            @endif
        </nav>
    </x-topbar>

    <main class="app-body" id="content">
        @if (! $shelf)
            <div class="page-head">
                <div>
                    <h1>Optics stock check</h1>
                </div>
            </div>

            @if ($this->site->is_mobile)
                <x-state title="{{ $this->site->name }} holds optics loose">
                    {{ $scanning ? 'Scan' : 'Type' }} every optic held at this site in one go.
                    <x-slot:action><button class="button button-primary" type="button" wire:click="choose('loose')">Check loose optics</button></x-slot:action>
                </x-state>
            @else
                <form class="row check-scan" wire:submit="open">
                    <label class="visually-hidden" for="shelf-code">Shelf code</label>
                    <input class="input input-large grow mono" id="shelf-code" data-scan-target wire:model="code" placeholder="{{ $scanning ? 'Scan or type' : 'Type' }} a shelf label, like A-04" autocomplete="off" @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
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
                                            @if ($each->optics && $this->isDue($each->countedAt))
                                                <span class="tag tag-warning">Due</span>
                                            @endif
                                        </span>
                                        @if ($each->holds)<span class="text-dim text-tiny">{{ $each->holds }}</span>@endif
                                        <span class="text-tiny">{{ number_format($each->optics) }} {{ Str::plural('optic', $each->optics) }} · checked {{ $each->countedAt?->diffForHumans() ?? 'never' }}</span>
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
            @php
                $current = $this->current;
                $results = $this->results;
                $missing = $this->expected->reject(fn ($unit) => in_array($unit->serial, $scanned, true));
                $foundCount = $results->where('state', 'found')->count();
            @endphp
            <div class="page-head">
                <div>
                    <h1>{{ $current ? 'Optics on shelf '.$current->code : 'Loose optics' }}</h1>
                    <div class="page-meta">{{ $current ? $current->room->label().($current->holds ? ' · '.$current->holds : '') : $this->site->name }}</div>
                </div>
                <div class="page-actions">
                    <button class="button button-secondary" type="button" wire:click="finishLater">Back to shelves</button>
                    <x-key-hint />
                    <button class="button button-primary" type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" data-save-shortcut
                            @if ($missing->isNotEmpty()) data-confirm-title="Save the stock check?" data-confirm-action="Save stock check" wire:confirm="{{ $missing->count() }} {{ Str::plural('optic', $missing->count()) }} expected here {{ $missing->count() === 1 ? 'was' : 'were' }} not scanned and will be marked missing. Save?" @endif>Save stock check</button>
                </div>
            </div>
            <x-draft-note what="scans" class="section-gap" />

            <label class="visually-hidden" for="scan-serial">{{ $scanning ? 'Scan the next serial' : 'Type the next serial' }}</label>
            <div class="row check-scan">
                <input class="input input-large grow mono" id="scan-serial" data-scan-target="keep" wire:model="serial" wire:keydown.enter.prevent="scan" placeholder="{{ $scanning ? 'Scan the next serial' : 'Type the next serial' }}" autocomplete="off" autofocus>
                <x-camera-button class="button-large" />
            </div>

            <div class="summary-strip scan-tally">
                <div class="summary-tile"><span @class(['summary-value', 'in-stock' => $foundCount === $this->expected->count()])>{{ $foundCount }} of {{ $this->expected->count() }}</span><span class="summary-label">Expected optics scanned</span></div>
                <div class="summary-tile"><span @class(['summary-value', 'in-stock-zero' => $missing->isNotEmpty()])>{{ $missing->count() }}</span><span class="summary-label">Not scanned yet</span></div>
                <div class="summary-tile"><span @class(['summary-value', 'in-stock-low' => $results->whereIn('state', ['elsewhere', 'returned'])->isNotEmpty()])>{{ $results->whereIn('state', ['elsewhere', 'returned'])->count() }}</span><span class="summary-label">Recorded elsewhere or missing</span></div>
                <div class="summary-tile"><span @class(['summary-value', 'in-stock-low' => $results->where('state', 'unknown')->isNotEmpty()])>{{ $results->where('state', 'unknown')->count() }}</span><span class="summary-label">Not in StockR</span></div>
            </div>

            <div class="check-columns">
                <section aria-labelledby="missing-title">
                    <div class="section-head"><h2 class="section-title" id="missing-title">Not scanned yet</h2></div>
                    @if ($missing->isEmpty())
                        <p class="text-dim">Every optic expected here has been scanned.</p>
                    @else
                        <ul class="scan-list">
                            @foreach ($missing as $unit)
                                <li class="scan-result" data-state="missing" wire:key="missing-{{ $unit->id }}"><span class="serial-text grow">{{ $unit->serial }}</span><span class="text-dim text-small">{{ $unit->part->label() }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </section>
                <section aria-labelledby="scanned-title">
                    <div class="section-head"><h2 class="section-title" id="scanned-title">Scanned</h2></div>
                    @if ($results->isEmpty())
                        <p class="text-dim">Nothing scanned yet.</p>
                    @else
                        <ul class="scan-list" aria-live="polite">
                            @foreach ($results as $result)
                                <li class="scan-result" data-state="{{ $result->state }}" wire:key="scanned-{{ $result->serial }}">
                                    <span class="serial-text grow">{{ $result->serial }}</span>
                                    <span class="text-small">
                                        @switch($result->state)
                                            @case('found') <span class="text-dim">{{ $result->unit->part->label() }}</span> @break
                                            @case('elsewhere') Recorded {{ $result->unit->site_id === $this->site->id ? 'on '.$result->unit->shelfLabel() : 'at '.$result->unit->site->name }}. Saving moves it here. @break
                                            @case('returned') Marked out of stock. Saving puts it back here. @break
                                            @default Not in StockR.
                                        @endswitch
                                    </span>
                                    @if ($result->state === 'unknown')
                                        @can('move-stock')
                                            <button class="button button-secondary button-small" type="button" wire:click="addUnknown(@js($result->serial))">Add it</button>
                                        @endcan
                                    @endif
                                    <button class="remove-line" type="button" wire:click="unscan(@js($result->serial))" aria-label="Take {{ $result->serial }} off the scans"><x-icon name="close" size="small" /></button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>

            <div class="check-extra">
                <div class="field">
                    <label for="note">Note <span class="text-faint">optional</span></label>
                    <input class="input" id="note" wire:model="note" placeholder="Anything worth knowing about this check">
                </div>
            </div>
        @endif
    </main>

    @can('move-stock')
        @include('livewire.network.partials.add-optics-dialog')
    @endcan
</div>
