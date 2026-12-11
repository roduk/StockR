@php
    $part = $this->part;
    $siteTotal = (int) $here->sum('on_hand');
    $allTotal = (int) $this->stocks->sum('on_hand');
    [$status, $tag] = match (true) {
        $siteTotal <= 0 => ['Out of stock', 'tag-danger'],
        $siteTotal <= $part->low_stock_at => ['Low stock', 'tag-warning'],
        default => ['In stock', 'tag-good'],
    };
    $units = $this->units;
    $fields = $this->opticFields;
    $tickedHere = count($ticked);
@endphp
<div class="page-root">
    <x-topbar>
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('network.optics') }}" wire:navigate>Optics</a>
            <span aria-hidden="true">/</span><a href="{{ route('network.optics', ['group' => $part->kind_id]) }}" wire:navigate>{{ $part->kind->name }}</a>
            <span aria-hidden="true">/</span><span aria-current="page">{{ $part->detail() }} {{ $part->vendorName() }}</span>
        </nav>
        <div class="topbar-actions">
            @can('edit-items')
                <button class="button button-secondary" type="button" wire:click="openPart({{ $part->id }})">Edit type</button>
            @endcan
        </div>
    </x-topbar>

    <main class="app-body" id="content">
        <div class="detail-head">
            <div class="detail-title">
                <h1>{{ $part->label() }}</h1>
                <div class="page-meta">Low stock at <span class="numeric">{{ number_format($part->low_stock_at) }}</span></div>
            </div>
            <div class="detail-actions">
                <span class="tag {{ $tag }}">{{ $status }}</span>
                @can('move-stock')
                    <button class="button button-secondary" type="button" wire:click="openAdd">Add optics</button>
                    @if ($siteTotal > 0)
                        <button class="button button-primary" type="button" wire:click="openRemove">Remove optics</button>
                    @endif
                @endcan
            </div>
        </div>


        @if ($allTotal > 0)
            <section class="detail-section" aria-labelledby="locations-title">
                <div class="section-head">
                    <h2 class="section-title" id="locations-title">Stock locations</h2>
                </div>
                <div class="table-scroll locations-table">
                    <table class="table table-fixed table-numeric table-plain table-matrix">
                        <thead>
                        <tr>
                            <th>Shelf</th>
                            <th class="align-right column-count">In stock</th>
                            <th class="column-checked">Last checked</th>
                        </tr>
                        </thead>
                        @foreach ($locations as $siteId => $stocks)
                            @php($total = (int) $stocks->sum('on_hand'))
                            <tbody wire:key="site-{{ $siteId }}">
                            <tr class="locations-site" @if ($siteId === $this->site->id) data-current="true" @endif>
                                <th scope="colgroup">{{ $stocks->first()->site->name }}</th>
                                <td class="align-right"><span @class(['in-stock', 'in-stock-zero' => $total <= 0, 'in-stock-low' => $total > 0 && $total <= $part->low_stock_at])>{{ number_format($total) }}</span></td>
                                <td></td>
                            </tr>
                            @foreach ($stocks->sortByDesc('on_hand') as $stock)
                                <tr wire:key="stock-{{ $stock->id }}">
                                    <td class="locations-place">@if ($stock->shelf)<span class="locations-segment">{{ $stock->shelf->room->name }}</span> › <span class="locations-segment">{{ $stock->shelf->code }}</span>@else Loose @endif</td>
                                    <td class="align-right">{{ number_format($stock->on_hand) }}</td>
                                    <td class="column-checked text-dim">{{ $stock->last_counted_at?->diffForHumans() ?? 'Not yet' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        @endforeach
                        @if ($locations->count() > 1)
                            <tbody>
                            <tr class="locations-total">
                                <td>All sites</td>
                                <td class="align-right">{{ number_format($allTotal) }}</td>
                                <td></td>
                            </tr>
                            </tbody>
                        @endif
                    </table>
                </div>
            </section>
        @endif

        <div class="section-head">
            <h2 class="section-title">Optics at {{ $this->site->name }}</h2>
        </div>

        @if ($siteTotal === 0 && ! $shelf && $search === '')
            <x-state title="None at {{ $this->site->name }}">
                Add optics of this type by {{ $scanning ? 'scanning' : 'typing' }} their serials.
                @can('move-stock')
                    <x-slot:action><button class="button button-primary" type="button" wire:click="openAdd">Add optics</button></x-slot:action>
                @endcan
            </x-state>
        @else
            <div class="toolbar">
                @if ($here->count() > 1 || $shelf)
                    <fieldset class="segment">
                        <legend class="visually-hidden">Shelf</legend>
                        <label class="segment-option"><input type="radio" name="shelf" value="" wire:model.live="shelf">Everywhere {{ number_format($siteTotal) }}</label>
                        @foreach ($here->sortBy(fn ($stock) => $stock->shelf?->code, SORT_NATURAL) as $stock)
                            <label class="segment-option"><input type="radio" name="shelf" value="{{ $stock->shelf_id ?? 'loose' }}" wire:model.live="shelf">{{ $stock->shelf?->code ?? 'Loose' }} {{ number_format($stock->on_hand) }}</label>
                        @endforeach
                    </fieldset>
                @endif
                <div class="search optic-search">
                    <x-icon name="search" size="small" />
                    <label class="visually-hidden" for="serial-search">Find a serial</label>
                    <input class="input mono" id="serial-search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ $scanning ? 'Find or scan a serial' : 'Find a serial' }}" autocomplete="off">
                </div>
                <span class="loading-note" wire:loading.delay wire:target="shelf, search">Updating</span>
            </div>

            @can('move-stock')
                @if ($tickedHere)
                    <div class="selection-bar" role="status">
                        <span class="grow">{{ $tickedHere }} {{ Str::plural('optic', $tickedHere) }} ticked</span>
                        <button class="button button-quiet button-small" type="button" wire:click="clearTicks">Clear</button>
                        @unless ($this->site->is_mobile)
                            <button class="button button-secondary button-small" type="button" wire:click="openRelocate">Move to another shelf</button>
                        @endunless
                        <button class="button button-primary button-small" type="button" wire:click="openRemove">Remove {{ $tickedHere }}</button>
                    </div>
                @endif
            @endcan

            @if ($units->isEmpty())
                <x-state title="No optics match">Nothing here has a serial like {{ $search }}.</x-state>
            @else
                <div class="table-scroll unit-table" style="--fields: {{ $fields->count() }}">
                    <table class="table table-fixed">
                        <thead>
                        <tr>
                            @can('move-stock')
                                <th class="column-pick"><span class="visually-hidden">Tick</span></th>
                            @endcan
                            <th class="column-serial" data-main>Serial</th>
                            <th class="column-place">Shelf</th>
                            @foreach ($fields as $field)
                                <th>{{ $field->label }}</th>
                            @endforeach
                            <th class="column-added">Added</th>
                            <th class="column-user">By</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($units as $unit)
                            <tr wire:key="unit-{{ $unit->id }}" @if (in_array($unit->id, $ticked)) aria-selected="true" @endif>
                                @can('move-stock')
                                    <td><input class="pick-box" type="checkbox" value="{{ $unit->id }}" wire:model.live="ticked" aria-label="Tick {{ $unit->serial }}"></td>
                                @endcan
                                <td>
                                    @can('edit-items')
                                        <button class="row-link unit-serial" type="button" wire:click="openUnit({{ $unit->id }})" aria-label="Edit optic {{ $unit->serial }}">{{ $unit->serial }}</button>
                                    @else
                                        <span class="unit-serial">{{ $unit->serial }}</span>
                                    @endcan
                                    @if ($unit->hasPlaceholderSerial())
                                        <span class="tag tag-warning">No serial recorded</span>
                                    @endif
                                </td>
                                <td class="mono">{{ $unit->shelfLabel() }}</td>
                                @foreach ($fields as $field)
                                    <td class="text-muted">{{ $this->valueOf($unit, $field->id) ?: '·' }}</td>
                                @endforeach
                                <td class="text-dim">{{ $unit->created_at->isToday() ? 'Today' : $unit->created_at->format('j M Y') }}</td>
                                <td class="text-muted">{{ $unit->actorShortName() ?? '' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $units->links('partials.pagination') }}
            @endif
        @endif

        @include('livewire.network.partials.history')
    </main>

    @can('edit-items')
        @include('livewire.network.partials.part-dialog')

        <x-dialog model="showUnit" title="Edit optic" lead="Correct the serial or this optic's own details. To change its shelf, tick it and choose Move.">
            <form id="unit-form" wire:submit="saveUnit">
                <div class="field">
                    <label for="unit-serial">Serial</label>
                    <input class="input mono" id="unit-serial" wire:model="unitSerial" @error('unitSerial') aria-invalid="true" aria-describedby="unitSerial-error" @enderror>
                    <x-field-error for="unitSerial" />
                </div>
                @foreach (\App\Support\AskedFields::forOptics('unitValues')->entries() as $entry)
                    <x-custom-field :entry="$entry" prefix="unitValues" />
                @endforeach
            </form>
            <x-slot:actions>
                <button class="button button-secondary" type="button" wire:click="$set('showUnit', false)">Cancel</button>
                <button class="button button-primary" type="submit" form="unit-form">Save optic</button>
            </x-slot:actions>
        </x-dialog>
    @endcan

    @can('move-stock')
        @include('livewire.network.partials.add-optics-dialog')

        <x-dialog model="showRemove" title="Remove optics" :lead="($scanning ? 'Scan' : 'Type').' the optics you are taking, or keep the ones you ticked.'">
            <form id="remove-form" wire:submit="saveRemove">
                <div class="field">
                    <label for="remove-serial">Add a serial</label>
                    <input class="input mono" id="remove-serial" wire:model="removeForm.serial" wire:keydown.enter.prevent="addRemoveSerial" placeholder="{{ $scanning ? 'Scan or type a serial' : 'Type a serial' }}" autocomplete="off">
                    <x-field-error for="removeSerials" />
                </div>
                @if ($removeSerials)
                    <ul class="serial-list" aria-label="Optics to remove">
                        @foreach ($removeSerials as $serial)
                            <li class="serial-row" wire:key="remove-{{ $serial }}">
                                <span class="serial-text grow">{{ $serial }}</span>
                                <button class="remove-line" type="button" wire:click="dropRemoveSerial(@js($serial))" aria-label="Keep {{ $serial }}"><x-icon name="close" size="small" /></button>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <div class="dialog-section">
                    <h3 class="dialog-section-title">Where they are going</h3>
                    <div class="field">
                        <label for="remove-reference">Reference <span class="text-faint">optional</span></label>
                        <input class="input" id="remove-reference" wire:model="removeForm.reference" placeholder="Job or person">
                    </div>
                    @foreach ($this->removeFields()->entries() as $entry)
                        <x-custom-field :entry="$entry" prefix="removeAsked" />
                    @endforeach
                    <div class="field">
                        <label for="remove-note">Note <span class="text-faint">optional</span></label>
                        <textarea class="input textarea-short" id="remove-note" wire:model="removeForm.note"></textarea>
                    </div>
                </div>
            </form>
            <x-slot:actions>
                <button class="button button-secondary" type="button" wire:click="$set('showRemove', false)">Cancel</button>
                <button class="button button-primary" type="submit" form="remove-form" wire:loading.attr="disabled" wire:target="saveRemove" @disabled(! $removeSerials)>{{ $removeSerials ? 'Remove '.count($removeSerials).' '.Str::plural('optic', count($removeSerials)) : 'Remove optics' }}</button>
            </x-slot:actions>
        </x-dialog>

        <x-dialog model="showRelocate" title="Move optics" :lead="$tickedHere.' '.Str::plural('optic', $tickedHere).' to another shelf at '.$this->site->name.'.'">
            <div class="field">
                <label for="relocate-to">Now on</label>
                <select class="input" id="relocate-to" wire:model="relocateTo" @error('relocateTo') aria-invalid="true" aria-describedby="relocateTo-error" @enderror>
                    <option value="">Choose a shelf</option>
                    @foreach ($this->shelfRooms as $room)
                        <optgroup label="{{ $room->name }}">
                            @foreach ($room->shelves as $each)
                                <option value="{{ $each->id }}">{{ $each->code }}{{ $each->holds ? ' · '.$each->holds : '' }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <x-field-error for="relocateTo" />
            </div>
            <x-slot:actions>
                <button class="button button-secondary" type="button" wire:click="$set('showRelocate', false)">Cancel</button>
                <button class="button button-primary" type="button" wire:click="saveRelocate">Move {{ $tickedHere }}</button>
            </x-slot:actions>
        </x-dialog>
    @endcan
</div>
