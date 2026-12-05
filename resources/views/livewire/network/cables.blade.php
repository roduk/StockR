@php
    $rows = $this->kindRows;
    $ready = $this->kinds->isNotEmpty();
@endphp
<div class="page-root">
    <x-topbar.standard />

    <main class="app-body" id="content">
        <div class="page-head">
            <div>
                <h1>Cables</h1>
            </div>
            <div class="page-actions">
                @can('configure')
                    <a class="button button-secondary" href="{{ route('setup.network') }}" wire:navigate>Edit cable lists</a>
                @endcan
                @if ($this->parts->isNotEmpty())
                    @can('count-stock')
                        <a class="button button-secondary" href="{{ route('network.cables.check') }}" wire:navigate>Stock check</a>
                    @endcan
                @endif
                @can('edit-items')
                    @if ($ready)
                        <button class="button button-secondary" type="button" wire:click="openPart"><x-icon name="plus" size="small" />Add a cable line</button>
                    @endif
                @endcan
                @can('move-stock')
                    @if ($this->parts->isNotEmpty())
                        <button class="button button-primary" type="button" wire:click="openMove(null, 'in')">Add or remove cables</button>
                    @endif
                @endcan
            </div>
        </div>


        @if (! $ready)
            <x-state title="Set up cable kinds first">
                @can('configure')
                    Cables are listed by kind, like Cat6a or SM fibre OS2. Add the kinds you stock, then add cable lines here.
                    <x-slot:action><a class="button button-primary" href="{{ route('setup.network') }}">Set up cable lists</a></x-slot:action>
                @else
                    A stock manager needs to add the cable kinds you stock before cables can be listed here.
                @endcan
            </x-state>
        @elseif ($rows->isEmpty())
            <x-state title="No cable lines yet">
                Each line is one distinct cable: kind, length, colour and connector. Add one, then add stock to a shelf.
                @can('edit-items')
                    <x-slot:action><button class="button button-primary" type="button" wire:click="openPart">Add a cable line</button></x-slot:action>
                @endcan
            </x-state>
        @else
            <div class="summary-strip">
                <div class="summary-tile"><span class="summary-value">{{ number_format($this->parts->sum('siteTotal')) }}</span><span class="summary-label">Cables at {{ $this->site->name }}</span></div>
                <div class="summary-tile"><span class="summary-value">{{ $this->parts->where('siteTotal', '>', 0)->count() }}</span><span class="summary-label">Lines in stock</span></div>
                <div class="summary-tile"><span @class(['summary-value', 'in-stock-low' => $rows->sum('low')])>{{ $rows->sum('low') }}</span><span class="summary-label">Lines low</span></div>
                <div class="summary-tile"><span @class(['summary-value', 'in-stock-zero' => $rows->sum('out')])>{{ $rows->sum('out') }}</span><span class="summary-label">Lines out</span></div>
            </div>

            <div class="table-scroll overview-table">
                <table class="table table-fixed table-numeric">
                    <thead>
                    <tr>
                        <th>Cable kind</th>
                        <th class="column-medium">Medium</th>
                        <th class="align-right column-lines">Lines</th>
                        <th class="align-right column-total">At {{ $this->site->name }}</th>
                        <th class="column-status">Needs attention</th>
                        <th class="column-rooms">Where</th>
                        <th class="align-right column-other">Other sites</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($rows as $row)
                        <tr wire:key="kind-{{ $row->kind->id }}">
                            <td><a class="row-link overview-name" href="{{ route('network.cables.kind', $row->slug) }}" wire:navigate>{{ $row->kind->name }}</a></td>
                            <td class="text-muted">{{ \App\Models\NetworkOption::MEDIUMS[$row->kind->medium] ?? '' }}</td>
                            <td class="align-right">{{ $row->lines }}</td>
                            <td @class(['align-right', 'in-stock-zero' => $row->here <= 0])>{{ number_format($row->here) }}</td>
                            <td>
                                @if ($row->out)
                                    <span class="tag tag-danger">{{ $row->out }} {{ Str::plural('line', $row->out) }} out</span>
                                @elseif ($row->low)
                                    <span class="tag tag-warning">{{ $row->low }} {{ Str::plural('line', $row->low) }} low</span>
                                @else
                                    <span class="tag tag-good">All in stock</span>
                                @endif
                            </td>
                            <td class="overview-rooms" title="{{ $row->where }}">{{ $row->where }}</td>
                            <td class="align-right text-muted">{{ number_format($row->other) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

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
