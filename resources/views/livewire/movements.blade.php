<div class="page-root">
    <x-topbar.standard />

    <main class="app-body" id="content">
        <div class="page-head">
            <div>
                <h1>Movement Log</h1>
                <div class="page-meta">{{ number_format($monthCount) }} {{ Str::plural('movement', $monthCount) }} in the last 30 days · {{ $this->site->name }}</div>
            </div>
            @can('export')
                <div class="page-actions">
                    <a class="button button-secondary" href="{{ route('exports.movements', array_filter(['kind' => $kind, 'range' => $range, 'by' => $by, 'item' => $item])) }}">Export CSV</a>
                </div>
            @endcan
        </div>


        <div class="toolbar movements-toolbar">
            <fieldset class="segment">
                <legend class="visually-hidden">Movement type</legend>
                @foreach (\App\Livewire\Movements::KINDS as $value => $label)
                    <label class="segment-option"><input type="radio" name="kind" value="{{ $value }}" wire:model.live="kind">{{ $label }}</label>
                @endforeach
            </fieldset>

            <x-menu :label="\App\Livewire\Movements::RANGES[$range]['label'] ?? 'Last 7 days'">
                @foreach (\App\Livewire\Movements::RANGES as $value => $option)
                    <button class="menu-item" type="button" role="menuitemradio" aria-checked="{{ $range === (string) $value ? 'true' : 'false' }}" wire:click="$set('range', '{{ $value }}')">{{ $option['label'] }}</button>
                @endforeach
            </x-menu>

            <x-menu :label="'User: '.($by ? \App\Models\User::shorten($by) : 'anyone')">
                <button class="menu-item" type="button" role="menuitemradio" aria-checked="{{ $by ? 'false' : 'true' }}" wire:click="$set('by', null)">Anyone</button>
                @foreach ($this->people as $person)
                    <button class="menu-item" type="button" role="menuitemradio" aria-checked="{{ $by === $person ? 'true' : 'false' }}" wire:click="$set('by', @js($person))">{{ $person }}</button>
                @endforeach
            </x-menu>

            <x-menu :label="'Item: '.(Str::limit($this->parts->firstWhere('id', $item)?->name, 24) ?: 'any')">
                <button class="menu-item" type="button" role="menuitemradio" aria-checked="{{ $item ? 'false' : 'true' }}" wire:click="$set('item', null)">Any item</button>
                @foreach ($this->parts as $part)
                    <button class="menu-item" type="button" role="menuitemradio" aria-checked="{{ $item === $part->id ? 'true' : 'false' }}" wire:click="$set('item', {{ $part->id }})">{{ $part->name }}</button>
                @endforeach
            </x-menu>

            <span class="loading-note" wire:loading.delay wire:target="kind, range, user, item, gotoPage, nextPage, previousPage">Updating</span>
        </div>

        @if ($movements->isEmpty())
            <x-state title="{{ $filtered ? 'No movements match these filters' : 'Nothing has moved at '.$this->site->name.' in the last 7 days' }}">
                {{ $filtered ? 'Widen the date range or clear a filter.' : 'Check stock in or out and each movement is logged here with who did it and when.' }}
                @if ($filtered)
                    <x-slot:action><button class="button button-secondary" type="button" wire:click="$set('kind', ''); $set('by', null); $set('item', null); $set('range', '30')">Show the last 30 days</button></x-slot:action>
                @endif
            </x-state>
        @else
            <div class="table-scroll movements-table" wire:loading.attr="aria-busy" wire:target="kind, range, user, item, gotoPage, nextPage, previousPage">
                <table class="table table-fixed table-numeric">
                    <thead>
                    <tr>
                        <th class="column-when">When</th>
                        <th class="column-thumb"><span class="visually-hidden">Photo</span></th>
                        <th>Item</th>
                        <th class="column-move">Move</th>
                        <th class="align-right column-qty">Qty</th>
                        <th class="align-right column-after">In stock after</th>
                        <th>Reference</th>
                        <th class="column-user">User</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($movements as $movement)
                        <tr wire:key="movement-{{ $movement->id }}" @if ($movement->type === \App\Enums\MovementType::Reversal) data-kind="reversal" @endif>
                            <td class="text-dim"><button class="row-link movement-open" type="button" wire:click="open({{ $movement->id }})" aria-label="Open {{ $movement->number() }}">{{ $movement->created_at->format('j M H:i') }}</button></td>
                            <td><x-thumb :item="$movement->item" :size="32" /></td>
                            <td><a class="part-name row-link" href="{{ route('items.show', $movement->item) }}">{{ $movement->item->name }}</a></td>
                            <td><span class="tag {{ $movement->type->tag() }}">{{ $movement->type->label() }}</span></td>
                            <td class="align-right">{{ $movement->displayQuantity() }}</td>
                            <td class="align-right">{{ $movement->on_hand_after }}</td>
                            <td class="text-muted">{{ $movement->reference ?? $movement->note }}</td>
                            <td>{{ $movement->actorShortName() }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="movements-foot">{{ $movements->links('partials.pagination') }}</div>
        @endif
    </main>

    <x-dialog model="showMovement" :title="$this->opened ? $this->opened->number() : 'Movement'" :lead="$this->opened ? $this->opened->item->name : null">
        @if ($movement = $this->opened)
            <div class="summary movement-summary">
                <div class="summary-row"><span>Move</span><span><span class="tag {{ $movement->type->tag() }}">{{ $movement->type->label() }}</span></span></div>
                <div class="summary-row"><span>Quantity</span><span>{{ $movement->quantity > 0 ? '+' : '−' }}{{ abs($movement->quantity) }}</span></div>
                <div class="summary-row"><span>In stock after</span><span>{{ $movement->on_hand_after }}</span></div>
                <div class="summary-row"><span>Where</span><span class="place-code">{{ $movement->whereLabel() ?: 'not recorded' }}</span></div>
                <div class="summary-row"><span>{{ $movement->type === \App\Enums\MovementType::Move ? 'Ticket' : 'Reference' }}</span><span>{{ $movement->reference ?? 'none' }}</span></div>
                @if ($movement->note)
                    <div class="summary-row"><span>{{ $movement->type === \App\Enums\MovementType::Move ? 'Why' : 'Note' }}</span><span>{{ $movement->note }}</span></div>
                @endif
                <div class="summary-row"><span>By</span><span>{{ $movement->actorName() }} · {{ $movement->created_at->format('j M Y H:i') }}</span></div>
                @if ($movement->reversal)
                    <div class="summary-row"><span>Undone by</span><span>{{ $movement->reversal->number() }}</span></div>
                @endif
            </div>
            <x-field-error for="movement" />
        @endif
        <x-slot:actions>
            @if ($this->opened)
                <a class="button button-secondary" href="{{ route('items.show', $this->opened->item) }}">Open item</a>
                @can('undo')
                    @if ($this->opened->isReversible())
                        <button class="button button-primary" type="button" wire:click="reverse" data-confirm-title="Undo {{ $this->opened->number() }}?" data-confirm-action="Undo movement" wire:confirm="Put back what {{ $this->opened->number() }} changed? The undo is logged too; nothing is deleted.">Undo movement</button>
                    @endif
                @endcan
            @endif
        </x-slot:actions>
    </x-dialog>
</div>
