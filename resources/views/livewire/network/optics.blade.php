@php
    $all = $this->allTypes;
    $ready = $this->kinds->isNotEmpty();
@endphp
<div class="page-root">
    <x-topbar.standard />

    <main class="app-body" id="content">
        <div class="page-head">
            <div>
                <h1>Optics</h1>
            </div>
            <div class="page-actions">
                @can('configure')
                    <a class="button button-secondary" href="{{ route('setup.network') }}" wire:navigate>Edit optic lists</a>
                @endcan
                @if ($all->isNotEmpty())
                    @can('count-stock')
                        <a class="button button-secondary" href="{{ route('network.optics.check') }}" wire:navigate>Stock check</a>
                    @endcan
                @endif
                @can('edit-items')
                    @if ($ready)
                        <button class="button button-secondary" type="button" wire:click="openPart"><x-icon name="plus" size="small" />Add an optic type</button>
                    @endif
                @endcan
                @can('move-stock')
                    @if ($all->isNotEmpty())
                        <button class="button button-primary" type="button" wire:click="openAdd">Add optics</button>
                    @endif
                @endcan
            </div>
        </div>


        @if (! $ready)
            <x-state title="Set up form factors first">
                @can('configure')
                    Optics are grouped by form factor, like SFP+ or QSFP28. Add the ones you stock, then add optic types here.
                    <x-slot:action><a class="button button-primary" href="{{ route('setup.network') }}">Set up optic lists</a></x-slot:action>
                @else
                    A stock manager needs to add the form factors you stock before optics can be listed here.
                @endcan
            </x-state>
        @elseif ($all->isEmpty())
            <x-state title="No optic types yet">
                A type is one distinct optic: form factor, speed, reach and vendor. Add one, then add its optics by serial.
                @can('edit-items')
                    <x-slot:action><button class="button button-primary" type="button" wire:click="openPart">Add an optic type</button></x-slot:action>
                @endcan
            </x-state>
        @else
            <div class="summary-strip">
                <div class="summary-tile"><span class="summary-value">{{ number_format($all->sum('siteTotal')) }}</span><span class="summary-label">Optics at {{ $this->site->name }}</span></div>
                <div class="summary-tile"><span class="summary-value">{{ $all->where('siteTotal', '>', 0)->count() }}</span><span class="summary-label">Types in stock</span></div>
                @php($lowCount = $all->filter(fn ($part) => $part->siteTotal > 0 && $part->siteTotal <= $part->low_stock_at)->count())
                @php($outCount = $all->filter(fn ($part) => $part->siteTotal <= 0)->count())
                <div class="summary-tile"><span @class(['summary-value', 'in-stock-low' => $lowCount])>{{ $lowCount }}</span><span class="summary-label">Types low</span></div>
                <div class="summary-tile"><span @class(['summary-value', 'in-stock-zero' => $outCount])>{{ $outCount }}</span><span class="summary-label">Types out</span></div>
            </div>

            @php($options = $this->filterOptions)
            <div class="toolbar network-filters">
                @if ($this->groups->count() > 1)
                    <fieldset class="segment">
                        <legend class="visually-hidden">Form factor</legend>
                        <label class="segment-option"><input type="radio" name="group" value="" wire:model.live="group">All</label>
                        @foreach ($this->groups as $kind)
                            <label class="segment-option"><input type="radio" name="group" value="{{ $kind->id }}" wire:model.live="group">{{ $kind->name }}</label>
                        @endforeach
                    </fieldset>
                @endif
                <label class="visually-hidden" for="filter-speed">Speed</label>
                <select class="input input-compact filter-select" id="filter-speed" wire:model.live="speed">
                    <option value="">Any speed</option>
                    @foreach ($options['speed'] as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </select>
                <label class="visually-hidden" for="filter-reach">Reach</label>
                <select class="input input-compact filter-select" id="filter-reach" wire:model.live="reach">
                    <option value="">Any reach</option>
                    @foreach ($options['reach'] as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </select>
                <label class="visually-hidden" for="filter-vendor">Vendor</label>
                <select class="input input-compact filter-select" id="filter-vendor" wire:model.live="vendor">
                    <option value="">Any vendor</option>
                    @if ($options['generic'])
                        <option value="0">Generic</option>
                    @endif
                    @foreach ($options['vendor'] as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </select>
                <button class="button button-secondary" type="button" wire:click="$toggle('low')" aria-pressed="{{ $low ? 'true' : 'false' }}">Low stock only</button>
                @if ($group || $speed || $reach || $vendor !== null || $low)
                    <button class="button button-quiet" type="button" wire:click="clearFilters">Clear filters</button>
                @endif
            </div>

            @if ($this->types->isEmpty())
                <x-state title="No optic types match">
                    Try fewer filters.
                    <x-slot:action><button class="button button-secondary" type="button" wire:click="clearFilters">Show all optics</button></x-slot:action>
                </x-state>
            @else
                <div class="table-scroll overview-table optics-table" wire:loading.attr="aria-busy" wire:target="group, speed, reach, vendor, low, clearFilters">
                    <table class="table table-fixed table-numeric">
                        <thead>
                        <tr>
                            <th>Optic</th>
                            <th class="column-vendor">Vendor</th>
                            <th class="align-right column-total">At {{ $this->site->name }}</th>
                            <th class="column-status">Status</th>
                            <th class="column-rooms">Where</th>
                            <th class="align-right column-other">Other sites</th>
                        </tr>
                        </thead>
                        @foreach ($this->types->groupBy('kind_id') as $rows)
                            @php($kind = $rows->first()->kind)
                            <tbody wire:key="group-{{ $kind->id }}">
                            <tr class="overview-group">
                                <th colspan="6" scope="colgroup">{{ $kind->name }}</th>
                            </tr>
                            @foreach ($rows as $part)
                                @php([$status, $tag] = $this->partStatus($part))
                                @php($where = $this->whereHere($part->hereStocks))
                                <tr wire:key="type-{{ $part->id }}">
                                    <td class="overview-indent"><a class="row-link overview-name" href="{{ route('network.optics.type', $part->slug()) }}" wire:navigate>{{ $part->detail() }}</a></td>
                                    <td class="text-muted">{{ $part->manufacturer?->name ?? 'Generic' }}</td>
                                    <td @class(['align-right', 'in-stock-zero' => $part->siteTotal <= 0])>{{ number_format($part->siteTotal) }}</td>
                                    <td><span class="tag {{ $tag }}">{{ $status }}</span></td>
                                    <td class="overview-rooms" title="{{ $where }}">{{ $where }}</td>
                                    <td class="align-right text-muted">{{ number_format($part->otherTotal) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        @endforeach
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
        @include('livewire.network.partials.add-optics-dialog')
    @endcan
</div>
