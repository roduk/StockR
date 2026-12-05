<div class="page-root">
    <x-topbar.standard />

    <main class="app-body" id="content">
        <div class="page-head">
            <div>
                <h1>Low stock</h1>
                <div class="page-meta">{{ $outCount }} out of stock · {{ $levels->count() - $outCount }} low at {{ $this->site->name }}</div>
            </div>
            @can('manage')
                <div class="page-actions">
                    <button class="button button-secondary" type="button" wire:click="openRules">Alert rules</button>
                </div>
            @endcan
        </div>


        @if ($levels->isEmpty())
            <x-state title="Nothing at {{ $this->site->name }} is low">Items appear here when they drop to their low stock level or run out.</x-state>
        @else
            <div class="table-scroll low-table">
                <table class="table table-fixed table-numeric">
                    <thead>
                    <tr>
                        <th class="column-thumb"><span class="visually-hidden">Photo</span></th>
                        <th>Item</th>
                        <th class="column-location">Where</th>
                        <th class="align-right column-number">In stock</th>
                        <th class="align-right column-number">Low at</th>
                        <th class="column-status">Status</th>
                        <th class="align-right column-action"><span class="visually-hidden">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($levels as $level)
                        <tr wire:key="low-{{ $level->id }}">
                            <td><x-thumb :item="$level->item" /></td>
                            <td>
                                <a class="part-name row-link" href="{{ route('items.show', $level->item) }}">{{ $level->item->name }}</a>
                                <div class="part-sub">{{ $level->item->sku }}</div>
                            </td>
                            <td class="text-muted place-code" title="{{ $level->code() }}">{{ $level->code() }}</td>
                            <td class="align-right"><span class="{{ $level->figureClass() }}">{{ $level->on_hand }}</span></td>
                            <td class="align-right text-dim">{{ $level->low_stock_at }}</td>
                            <td><span class="tag {{ $level->statusTag() }}">{{ $level->statusLabel() }}</span></td>
                            <td class="cell-actions">
                                @can('move-stock')
                                    <a class="button button-ghost button-small" href="{{ route('stock.in', ['add' => $level->item_id]) }}" aria-label="Check in {{ $level->item->name }}">Check in</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="callout callout-centred low-callout">
            <x-icon name="mail" />
            <div class="grow text-muted low-callout-text">
                @if ($this->site->digest_enabled)
                    A summary is emailed each morning at {{ $this->site->digest_time }}{{ $this->site->zero_alert_enabled ? ', and straight away when an item runs out' : '' }}.
                @elseif ($this->site->zero_alert_enabled)
                    An email goes out when an item runs out. The daily summary is off.
                @else
                    Alert emails are off for {{ $this->site->name }}.
                @endif
            </div>
            @can('manage')
                <button class="button button-secondary" type="button" wire:click="openRules">Edit rules</button>
            @endcan
        </div>
    </main>

    @can('manage')
        <x-dialog model="showRules" title="Alert rules · {{ $this->site->name }}" lead="Who gets email and when. Each person can opt out on their account page.">
            <div class="stack rules-stack">
                <label class="radio"><input type="checkbox" wire:model.live="rules.digest_enabled"><span class="radio-dot rules-box"></span>Send a daily summary</label>
                <div class="field rules-indent">
                    <label for="digest-time">Summary time</label>
                    <input class="input rules-time" id="digest-time" type="time" wire:model="rules.digest_time" @disabled(! $rules['digest_enabled']) @error('rules.digest_time') aria-invalid="true" @enderror>
                    <x-field-error for="rules.digest_time" />
                </div>
                <label class="radio"><input type="checkbox" wire:model="rules.zero_alert_enabled"><span class="radio-dot rules-box"></span>Email straight away when an item runs out</label>
                <div class="field">
                    <label for="count-interval">Shelves are due a stock check after (days)</label>
                    <input class="input rules-time" id="count-interval" type="number" min="1" max="365" wire:model="rules.count_interval_days" @error('rules.count_interval_days') aria-invalid="true" @enderror>
                    <x-field-error for="rules.count_interval_days" />
                </div>
            </div>
            <x-slot:actions>
                <button class="button button-secondary" type="button" wire:click="$set('showRules', false)">Cancel</button>
                <button class="button button-primary" type="button" wire:click="saveRules">Save rules</button>
            </x-slot:actions>
        </x-dialog>
    @endcan
</div>
