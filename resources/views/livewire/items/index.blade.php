<div class="page-root">
    <x-topbar.standard :search="$search" wire:model.live.debounce.300ms="search" />

    <main class="app-body" id="content">
        <div class="page-head">
            <div>
                <h1>Items</h1>
                <div class="page-meta">{{ number_format($skus) }} {{ ('SKU'.($skus === 1 ? '' : 's')) }} · {{ number_format($units) }} in stock at {{ $this->site->name }}</div>
            </div>
            <div class="page-actions">
                @can('edit-items')
                    <button class="button button-secondary" type="button" wire:click="openImport">Import CSV</button>
                @endcan
                @can('export')
                    <a class="button button-secondary" href="{{ route('exports.items', array_filter(['search' => $search, 'view' => $view, 'type' => $type, 'manufacturer' => $manufacturer, 'tag' => $tag])) }}">Export</a>
                @endcan
                @can('edit-items')
                    <a class="button button-primary" href="{{ route('items.create') }}"><x-icon name="plus" size="small" />New item</a>
                @endcan
            </div>
        </div>


        <div class="toolbar">
            <fieldset class="segment">
                <legend class="visually-hidden">Show</legend>
                @foreach (\App\Support\ItemFilters::VIEWS as $value => $label)
                    <label class="segment-option"><input type="radio" name="view" value="{{ $value }}" wire:model.live="view">{{ $label }}</label>
                @endforeach
            </fieldset>

            @php($currentType = $this->types->firstWhere('id', $type))
            <x-menu :label="'Type: '.($currentType?->name ?? 'any')" icon="filter">
                <button class="menu-item" type="button" role="menuitemradio" aria-checked="{{ $type ? 'false' : 'true' }}" wire:click="$set('type', null)">Any type</button>
                @foreach ($this->types as $option)
                    <button class="menu-item" type="button" role="menuitemradio" aria-checked="{{ $type === $option->id ? 'true' : 'false' }}" wire:click="$set('type', {{ $option->id }})">{{ $option->name }}</button>
                @endforeach
            </x-menu>

            @php($currentMaker = $this->manufacturers->firstWhere('id', $manufacturer))
            <x-menu :label="'Manufacturer: '.($currentMaker?->name ?? 'any')">
                <button class="menu-item" type="button" role="menuitemradio" aria-checked="{{ $manufacturer ? 'false' : 'true' }}" wire:click="$set('manufacturer', null)">Any manufacturer</button>
                @foreach ($this->manufacturers as $option)
                    <button class="menu-item" type="button" role="menuitemradio" aria-checked="{{ $manufacturer === $option->id ? 'true' : 'false' }}" wire:click="$set('manufacturer', {{ $option->id }})">{{ $option->name }}</button>
                @endforeach
            </x-menu>

            @tags
                @if ($this->tags->isNotEmpty())
                    @php($currentTag = $this->tags->firstWhere('id', $tag))
                    <x-menu :label="'Tag: '.($currentTag?->name ?? 'any')">
                        <button class="menu-item" type="button" role="menuitemradio" aria-checked="{{ $tag ? 'false' : 'true' }}" wire:click="$set('tag', null)">Any tag</button>
                        @foreach ($this->tags as $option)
                            <button class="menu-item" type="button" role="menuitemradio" aria-checked="{{ $tag === $option->id ? 'true' : 'false' }}" wire:click="$set('tag', {{ $option->id }})">{{ $option->name }}</button>
                        @endforeach
                    </x-menu>
                @endif
            @endtags

            @if ($filtered)
                <button class="button button-ghost button-compact" type="button" wire:click="clearFilters">Clear</button>
            @endif

            <div class="toolbar-sort">
                <x-menu :label="'Sort: '.(\App\Support\ItemFilters::SORTS[$sort] ?? 'name, A to Z')" align="end" button-class="button button-quiet button-compact">
                    @foreach (\App\Support\ItemFilters::SORTS as $value => $label)
                        <button class="menu-item" type="button" role="menuitemradio" aria-checked="{{ $sort === $value ? 'true' : 'false' }}" wire:click="$set('sort', '{{ $value }}')">{{ ucfirst($label) }}</button>
                    @endforeach
                </x-menu>
            </div>
        </div>

        @if (count($selected) > 0)
            <div class="bulkbar" role="region" aria-label="Selection actions">
                <span>{{ count($selected) }} selected</span>
                <div class="bulkbar-actions">
                    @can('move-stock')
                        <button class="button button-ghost button-compact" type="button" wire:click="stage('in')"><x-icon name="check-in" size="small" />Check in</button>
                        <button class="button button-ghost button-compact" type="button" wire:click="stage('out')"><x-icon name="check-out" size="small" />Check out</button>
                    @endcan
                    @can('edit-items')
                        <button class="button button-ghost button-compact" type="button" wire:click="openMove">Move location</button>
                        <button class="button button-ghost button-compact" type="button" wire:click="openRules">Set low stock level</button>
                    @endcan
                    <a class="button button-ghost button-compact" href="{{ route('labels', ['items' => implode(',', $selected)]) }}" target="_blank" rel="noopener">Print labels</a>
                </div>
                <button class="button button-quiet button-compact push" type="button" wire:click="deselect">Deselect</button>
            </div>
        @endif

        <div class="loading-row" wire:loading.delay wire:target="search, view, type, manufacturer, tag, sort, gotoPage, nextPage, previousPage">
            <span class="loading-note">Updating the list</span>
        </div>

        @if ($items->isEmpty())
            @if ($filtered)
                <x-state title="No items match these filters">
                    Nothing at {{ $this->site->name }} matches{{ $search !== '' ? ' "'.$search.'"' : '' }} with the current filters.
                    <x-slot:action><button class="button button-secondary" type="button" wire:click="clearFilters">Clear filters</button></x-slot:action>
                </x-state>
            @else
                <x-state title="No items yet">
                    Add your first item, or import a CSV of the items you already stock.
                    @can('edit-items')
                        <x-slot:action><a class="button button-primary" href="{{ route('items.create') }}"><x-icon name="plus" size="small" />New item</a></x-slot:action>
                    @endcan
                </x-state>
            @endif
        @else
            <div class="table-scroll items-table" wire:loading.attr="aria-busy" wire:target="search, view, type, manufacturer, tag, sort, gotoPage, nextPage, previousPage">
                <table class="table table-fixed table-numeric">
                    <thead>
                    <tr>
                        <th class="column-check">
                            @php($pageSelected = count(array_intersect($pageIds, $selected)))
                            <label class="checkbox">
                                <input type="checkbox" wire:click="togglePage(@js($pageIds))" @checked($pageSelected === count($pageIds)) x-init="$el.indeterminate = {{ $pageSelected > 0 && $pageSelected < count($pageIds) ? 'true' : 'false' }}" aria-label="Select every item on this page">
                            </label>
                        </th>
                        <th class="column-thumb"><span class="visually-hidden">Photo</span></th>
                        <th>Item</th>
                        <th class="column-sku">SKU</th>
                        <th class="column-location">Where</th>
                        <th class="align-right column-onhand">In stock</th>
                        <th class="column-status">Status</th>
                        <th class="align-right column-actions"><span class="visually-hidden">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($items as $item)
                        @php($level = $item->stockLevels->first())
                        <tr wire:key="item-{{ $item->id }}" aria-selected="{{ in_array($item->id, $selected) ? 'true' : 'false' }}">
                            <td><label class="checkbox"><input type="checkbox" value="{{ $item->id }}" wire:model.live="selected" aria-label="Select {{ $item->name }}"></label></td>
                            <td><x-thumb :item="$item" /></td>
                            <td>
                                <a class="part-name row-link" href="{{ route('items.show', $item) }}">{{ $item->name }}</a>
                                <div class="part-sub">{{ $item->subtitle() ?: 'No type' }}</div>
                                @tags
                                    @if ($item->tags->isNotEmpty())
                                        <div class="chip-list items-tags">
                                            @foreach ($item->tags as $itemTag)
                                                <x-item-tag :tag="$itemTag" />
                                            @endforeach
                                        </div>
                                    @endif
                                @endtags
                            </td>
                            <td class="text-muted">{{ $item->sku }}</td>
                            <td class="text-muted place-code" title="{{ $level?->code() }}">{{ $level?->code() ?? 'not here' }}</td>
                            <td class="align-right">
                                <span class="{{ $level?->figureClass() ?? 'in-stock in-stock-zero' }}">{{ $level?->on_hand ?? 0 }}</span>
                                @if (($held = $item->reservations->sum('quantity')) > 0)
                                    <div class="reserve-count">{{ number_format($held) }} reserved</div>
                                @endif
                            </td>
                            <td>
                                @if ($level)
                                    <span class="tag {{ $level->statusTag() }}">{{ $level->statusLabel() }}</span>
                                @else
                                    <span class="tag tag-neutral">Not stocked here</span>
                                @endif
                            </td>
                            <td class="cell-actions">
                                @can('move-stock')
                                    <a class="button button-ghost button-small" href="{{ route('stock.in', ['add' => $item->id]) }}" aria-label="Check in {{ $item->name }}">In</a>
                                    @if ($level && $level->on_hand > 0)
                                        <a class="button button-ghost button-small" href="{{ route('stock.out', ['add' => $item->id]) }}" aria-label="Check out {{ $item->name }}">Out</a>
                                    @else
                                        <span class="button button-ghost button-small" aria-disabled="true" title="Nothing in stock to check out">Out</span>
                                    @endif
                                @else
                                    <a class="button button-ghost button-small" href="{{ route('items.show', $item) }}">View</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            {{ $items->links('partials.pagination') }}
        @endif
    </main>

    @can('edit-items')
        <x-dialog model="showImport" title="Import items from CSV" lead="One row per item. Rows with an existing SKU update that item; the rest are created.">
            @if ($importResult)
                <div class="panel import-result" role="status">
                    <div class="summary-row"><span>Created</span><span>{{ $importResult['created'] }}</span></div>
                    <div class="summary-row"><span>Updated</span><span>{{ $importResult['updated'] }}</span></div>
                    <div class="summary-row"><span>Skipped</span><span>{{ count($importResult['errors']) }}</span></div>
                </div>
                @foreach (array_slice($importResult['errors'], 0, 8) as $error)
                    <div class="field-error">{{ $error }}</div>
                @endforeach
            @else
                <p class="text-dim text-small">Columns: <span class="mono">name</span> (required), then any of <span class="mono">sku, type, manufacturer, {{ $scanning ? 'barcode, ' : '' }}low_stock_at, description</span>, plus any custom field by its name. A blank SKU gets the next {{ \App\Support\Sku::prefix() }} code.</p>
                <div class="field">
                    <label for="import-file">CSV file</label>
                    <input class="input" id="import-file" type="file" accept=".csv,text/csv" wire:model="csv" @error('csv') aria-invalid="true" aria-describedby="csv-error" @enderror>
                    <x-field-error for="csv" />
                    <div class="loading-note import-uploading" wire:loading wire:target="csv">Uploading</div>
                </div>
            @endif
            <x-slot:actions>
                @if ($importResult)
                    <button class="button button-primary" type="button" wire:click="$set('showImport', false)">Done</button>
                @else
                    <button class="button button-secondary" type="button" wire:click="$set('showImport', false)">Cancel</button>
                    <button class="button button-primary" type="button" wire:click="import" wire:loading.attr="disabled" wire:target="import, csv">Import</button>
                @endif
            </x-slot:actions>
        </x-dialog>

        <x-dialog model="showMove" title="Move {{ count($selected) }} {{ Str::plural('item', count($selected)) }}" lead="Choose where they now live at {{ $this->site->name }}.">
            <div class="field">
                <label for="move-target">New location</label>
                <select class="input" id="move-target" wire:model="moveTarget" @error('moveTarget') aria-invalid="true" @enderror>
                    <option value="">Choose a room, shelf or container</option>
                    @foreach ($this->storagePoints as $room)
                        <optgroup label="{{ $room->label() }}">
                            <option value="room-{{ $room->id }}">{{ $room->name }}, no shelf</option>
                            @foreach ($room->shelves as $shelf)
                                <option value="shelf-{{ $shelf->id }}">Shelf {{ $shelf->code }}</option>
                                @foreach ($shelf->containers as $container)
                                    <option value="container-{{ $container->id }}">{{ $container->code }}{{ $container->holds ? ' · '.$container->holds : '' }}</option>
                                @endforeach
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <x-field-error for="moveTarget" />
            </div>
            <x-slot:actions>
                <button class="button button-secondary" type="button" wire:click="$set('showMove', false)">Cancel</button>
                <button class="button button-primary" type="button" wire:click="move">Move items</button>
            </x-slot:actions>
        </x-dialog>

        <x-dialog model="showRules" title="Set low stock level" lead="Applies to {{ count($selected) }} selected {{ Str::plural('item', count($selected)) }} at {{ $this->site->name }}.">
            <div class="field">
                <label for="rule-low">Low stock at</label>
                <input class="input rules-time" id="rule-low" type="number" min="0" inputmode="numeric" wire:model="lowStockAt" @error('lowStockAt') aria-invalid="true" aria-describedby="lowStockAt-error" @enderror>
                <x-field-error for="lowStockAt" />
            </div>
            <x-slot:actions>
                <button class="button button-secondary" type="button" wire:click="$set('showRules', false)">Cancel</button>
                <button class="button button-primary" type="button" wire:click="saveRules">Save</button>
            </x-slot:actions>
        </x-dialog>
    @endcan
</div>
