<div class="page-root" x-data="draft(@js($this->draftKey()), @js($this->draftFields()))">
    <x-topbar>
        <div>
            <h1 class="topbar-title">Check out</h1>
            <div class="topbar-sub">Taking stock from {{ $this->site->name }}</div>
        </div>
        <div class="topbar-actions">
            @if ($this->staged->isNotEmpty())
                <button class="button button-secondary" type="button" wire:click="discard">Clear list</button>
            @endif
            <button class="button button-primary" type="button" wire:click="commitRun" data-save-shortcut wire:loading.attr="disabled" wire:target="commitRun" @disabled($this->committable->isEmpty())>
                {{ $this->committable->isEmpty() ? 'Check out' : 'Check out '.number_format($this->units).' '.Str::plural('unit', $this->units) }}
            </button>
        </div>
    </x-topbar>

    <div class="app-split" id="content">
        <aside class="app-aside" aria-label="Add items">
            <x-draft-note what="list" />
            @include('livewire.stock.finder', ['direction' => 'out'])

            <hr class="fade-rule run-rule">
            <div class="field">
                <label for="ref">What it is for @unless ($this->referenceRequired())<span class="text-faint">optional</span>@endunless</label>
                <input class="input" id="ref" wire:model="reference" placeholder="Ticket, job or person">
                <x-field-error for="reference" />
            </div>
            <div class="field">
                <label for="note">Note <span class="text-faint">optional</span></label>
                <textarea class="input textarea-short" id="note" wire:model="note"></textarea>
            </div>
            @foreach ($this->askedFields()->entries() as $entry)
                <x-custom-field :entry="$entry" prefix="asked" />
            @endforeach
        </aside>

        <section class="app-pane" aria-label="Items to check out">
            @include('livewire.stock.staged', ['direction' => 'out'])

            @foreach ($this->shortfalls as $line)
                <div class="callout callout-warn run-shortfall" role="alert" wire:key="short-{{ $line->item->id }}">
                    <x-icon name="low-stock" />
                    @php($canTake = min($line->onHand, $line->free))
                    <div class="grow">
                        @if ($line->quantity > $line->free && $line->reserved > 0)
                            <div class="callout-title"><b>{{ $line->reserved }}</b> of <b>{{ $line->item->name }}</b> reserved, so <b>{{ $line->free }}</b> free to take.</div>
                            <div class="callout-text">You asked for {{ $line->quantity }}. Remove a reservation on the <a href="{{ route('items.show', $line->item) }}">item page</a> to take more.</div>
                        @else
                            <div class="callout-title">Currently <b>{{ $line->onHand }}</b> of <b>{{ $line->item->name }}</b> are in stock.</div>
                            <div class="callout-text">You asked for {{ $line->quantity }}.</div>
                        @endif
                    </div>
                    @if ($canTake > 0)
                        <button class="button button-secondary" type="button" wire:click="reduce({{ $line->item->id }})">Take {{ $canTake }}</button>
                    @endif
                </div>
            @endforeach
        </section>
    </div>
</div>
