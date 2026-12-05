<div class="page-root" x-data="draft(@js($this->draftKey()), @js($this->draftFields()))">
    <x-topbar>
        <div>
            <h1 class="topbar-title">Check in</h1>
            <div class="topbar-sub">Adding stock at {{ $this->site->name }}</div>
        </div>
        <div class="topbar-actions">
            @if ($this->staged->isNotEmpty())
                <button class="button button-secondary" type="button" wire:click="discard">Clear list</button>
            @endif
            <x-key-hint />
            <button class="button button-primary" type="button" wire:click="commitRun" data-save-shortcut wire:loading.attr="disabled" wire:target="commitRun" @disabled($this->committable->isEmpty())>
                {{ $this->committable->isEmpty() ? 'Check in' : 'Check in '.number_format($this->units).' '.Str::plural('unit', $this->units) }}
            </button>
        </div>
    </x-topbar>

    <div class="app-split" id="content">
        <aside class="app-aside" aria-label="Add items">
            <x-draft-note what="list" />
            @include('livewire.stock.finder', ['direction' => 'in'])

            <hr class="fade-rule run-rule">
            <div class="field">
                <label for="ref">Where it came from @unless ($this->referenceRequired())<span class="text-faint">optional</span>@endunless</label>
                <input class="input" id="ref" wire:model="reference" placeholder="Supplier or delivery note">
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

        <section class="app-pane" aria-label="Items to check in">
            @include('livewire.stock.staged', ['direction' => 'in'])
        </section>
    </div>
</div>
