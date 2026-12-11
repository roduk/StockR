@php
    $kind = $this->kind;
    $columns = $this->columns;
    $lines = $this->lines;
    $allLines = $this->partsWithStock($kind->id);
    $span = $columns->count() + 5;
    $roomName = $this->site->is_mobile ? null : $this->currentRoom?->name;
@endphp
<div class="page-root">
    <x-topbar>
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('network.cables') }}" wire:navigate>Cables</a>
            <span aria-hidden="true">/</span><span aria-current="page">{{ $kind->name }}</span>
        </nav>
        <div class="topbar-actions">
            @can('count-stock')
                <a class="button button-secondary" href="{{ route('network.cables.check') }}" wire:navigate>Stock check</a>
            @endcan
        </div>
    </x-topbar>

    <main class="app-body" id="content">
        <div class="page-head">
            <div>
                <h1>{{ $kind->name }}</h1>
            </div>
            <div class="page-actions">
                @can('edit-items')
                    <button class="button button-secondary" type="button" wire:click="openPart(null, {{ $kind->id }})"><x-icon name="plus" size="small" />Add a line</button>
                @endcan
                @can('move-stock')
                    @if ($allLines->isNotEmpty())
                        <button class="button button-primary" type="button" wire:click="openMove(null, 'in')">Add or remove cables</button>
                    @endif
                @endcan
            </div>
        </div>


        @if ($allLines->isEmpty())
            <x-state title="No {{ $kind->name }} lines yet">
                Each line is one distinct cable: length, colour and connector. Add one, then add stock to a shelf.
                @can('edit-items')
                    <x-slot:action><button class="button button-primary" type="button" wire:click="openPart(null, {{ $kind->id }})">Add a line</button></x-slot:action>
                @endcan
            </x-state>
        @elseif (! $this->site->is_mobile && $this->rooms->isEmpty())
            <x-state title="{{ $this->site->name }} has no shelves yet">
                Cables are kept shelf by shelf. An admin adds rooms and shelves on Locations.
            </x-state>
        @else
            <div class="toolbar network-toolbar">
                @unless ($this->site->is_mobile)
                    <x-menu :label="'Room: '.($roomName ?? 'none')">
                        @foreach ($this->rooms as $each)
                            <button class="menu-item network-room-option" type="button" role="menuitemradio" aria-checked="{{ $each->is($this->currentRoom) ? 'true' : 'false' }}" wire:click="chooseRoom({{ $each->id }})">
                                <span>{{ $each->name }}</span><span class="text-dim">{{ number_format($each->held) }}</span>
                            </button>
                        @endforeach
                    </x-menu>
                @endunless
                <button class="button button-secondary" type="button" wire:click="$toggle('low')" aria-pressed="{{ $low ? 'true' : 'false' }}">Low stock only</button>
                <span class="loading-note" wire:loading.delay wire:target="chooseRoom, low">Updating</span>
            </div>

            @if ($lines->isEmpty())
                <x-state title="Nothing is low">Every {{ $kind->name }} line is above its low stock level at {{ $this->site->name }}.
                    <x-slot:action><button class="button button-secondary" type="button" wire:click="$set('low', false)">Show every line</button></x-slot:action>
                </x-state>
            @elseif ($columns->isEmpty())
                <x-state title="{{ $roomName }} has no shelves">Choose another room, or add shelves to this one on Locations.</x-state>
            @else
                <div class="table-scroll network-grid" style="--columns: {{ $columns->count() }}">
                    <table class="table table-numeric table-matrix network-table">
                        <thead>
                        <tr>
                            <th class="network-name network-length" scope="col">Length</th>
                            <th class="network-colour" scope="col">Colour</th>
                            <th class="network-connector" scope="col">Connector</th>
                            <th class="network-status" scope="col">Status</th>
                            <th class="align-right network-total network-total-site" scope="col"><span class="grid-total-head">{{ $this->site->name }}</span><span class="grid-total-scope">whole site</span></th>
                            @if ($roomName)
                                <th class="align-right network-total" scope="col"><span class="grid-total-head">{{ $roomName }}</span><span class="grid-total-scope">this room</span></th>
                            @endif
                            @foreach ($columns as $shelf)
                                <th class="network-shelf" scope="col" @if ($shelf?->holds) title="{{ $shelf->holds }}" @endif>
                                    <span class="network-shelf-code">{{ $shelf?->code ?? 'Loose' }}</span>
                                </th>
                            @endforeach
                            @can('move-stock')
                                <th class="network-moves" scope="col"><span class="visually-hidden">Add or remove</span></th>
                            @endcan
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($lines as $part)
                            @php
                                $roomTotal = $columns->sum(fn ($shelf) => $part->counts[$shelf?->id ?? 'loose'] ?? 0);
                                [$status, $tag] = $this->partStatus($part);
                            @endphp
                            <tr wire:key="part-{{ $part->id }}">
                                <th class="network-name network-length" scope="row">
                                    @can('edit-items')
                                        <button class="row-link network-part" type="button" wire:click="openPart({{ $part->id }})" aria-label="Edit {{ $part->label() }}">{{ $part->lengthLabel() }}</button>
                                    @else
                                        <span class="network-part">{{ $part->lengthLabel() }}</span>
                                    @endcan
                                </th>
                                <td class="network-colour">
                                    @if ($part->colour)
                                        <span class="colour-chip"><span class="colour-swatch" @if ($swatch = $part->colour->swatch()) style="--swatch: {{ $swatch }}" @endif aria-hidden="true"></span>{{ $part->colour->name }}</span>
                                    @else
                                        <span class="text-faint">None</span>
                                    @endif
                                </td>
                                <td class="network-connector text-muted">{{ $part->connector?->name }}</td>
                                <td class="network-status"><span class="tag {{ $tag }}">{{ $status }}</span></td>
                                <td class="align-right network-total network-site">{{ number_format($part->siteTotal) }}</td>
                                @if ($roomName)
                                    <td class="align-right network-total">{{ number_format($roomTotal) }}</td>
                                @endif
                                @foreach ($columns as $shelf)
                                    @php($count = $part->counts[$shelf?->id ?? 'loose'] ?? 0)
                                    <td><span class="grid-figure" @if (! $count) data-zero="true" @endif>{{ number_format($count) }}</span></td>
                                @endforeach
                                @can('move-stock')
                                    <td class="network-moves">
                                        <button class="button button-quiet button-small" type="button" wire:click="openMove({{ $part->id }}, 'in')" aria-label="Add {{ $part->label() }}">Add</button>
                                        <button class="button button-quiet button-small" type="button" wire:click="openMove({{ $part->id }}, 'out')" aria-label="Remove {{ $part->label() }}" @disabled($part->siteTotal <= 0)>Remove</button>
                                    </td>
                                @endcan
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @include('livewire.network.partials.history')
        @endif
    </main>

    @can('edit-items')
        @include('livewire.network.partials.part-dialog')
    @endcan
    @can('move-stock')
        @include('livewire.network.partials.cable-move-dialog')
    @endcan
</div>
