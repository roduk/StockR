<div class="page-root">
    <x-topbar.standard />

    <main class="app-body" id="content">
        <div class="page-head">
            <div>
                <h1>Locations</h1>
                <div class="page-meta">Manage all configured locations (Sites, Rooms, Shelves and Containers)</div>
            </div>
            <div class="page-actions">
                @if ($this->currentShelf)
                    <a class="button button-secondary" href="{{ route('labels', ['shelf' => $this->currentShelf->id]) }}" target="_blank" rel="noopener">Print labels</a>
                @endif
                <x-menu label="New location" icon="plus" align="end" button-class="button button-primary">
                    <button class="menu-item" type="button" role="menuitem" wire:click="openCreate('site')">Site</button>
                    @unless ($this->currentSite->is_mobile)
                        <button class="menu-item" type="button" role="menuitem" wire:click="openCreate('room')">Room in {{ $this->currentSite->name }}</button>
                        @if ($this->currentRoom)
                            <button class="menu-item" type="button" role="menuitem" wire:click="openCreate('shelf')">Shelf in {{ $this->currentRoom->name }}</button>
                        @endif
                        @if ($this->currentShelf)
                            <button class="menu-item" type="button" role="menuitem" wire:click="openCreate('container')">Container on {{ $this->currentShelf->code }}</button>
                        @endif
                    @endunless
                </x-menu>
            </div>
        </div>


        <div class="breadcrumb locations-trail">
            <span class="breadcrumb-current">{{ $this->currentSite->name }}</span>
            @if ($this->currentRoom)
                <span aria-hidden="true">/</span><span class="breadcrumb-current">{{ $this->currentRoom->name }}</span>
            @endif
            @if ($this->currentShelf)
                <span aria-hidden="true">/</span><span class="breadcrumb-current">Shelf {{ $this->currentShelf->code }}</span>
                <span aria-hidden="true">/</span><span>{{ $this->currentShelf->containers->count() }} {{ Str::plural('container', $this->currentShelf->containers->count()) }}</span>
            @endif
        </div>

        <div class="locations-grid">
            <section aria-labelledby="sites-title">
                <h2 class="eyebrow locations-eyebrow" id="sites-title">Sites</h2>
                <div class="stack">
                    @foreach ($this->sites as $each)
                        <div class="location-item" wire:key="site-{{ $each->id }}">
                            <button class="card location-card" type="button" wire:click="chooseSite({{ $each->id }})" aria-pressed="{{ $each->is($this->currentSite) ? 'true' : 'false' }}">
                                <span class="row row-between"><span class="card-title">{{ $each->name }}</span>@if ($each->id === $workingSiteId)<span class="tag tag-accent">Current</span>@endif</span>
                                <span class="text-dim text-tiny">{{ $each->summary() }}</span>
                                <span class="location-figures">{{ number_format($each->stock_levels_count) }} {{ ('SKU'.($each->stock_levels_count === 1 ? '' : 's')) }} · <span class="text-dim">{{ number_format($each->units ?? 0) }} units</span></span>
                            </button>
                            <button class="button button-quiet button-icon place-edit location-edit" type="button" wire:click="openSite({{ $each->id }})" aria-label="Edit site {{ $each->name }}" title="Edit site {{ $each->name }}"><x-icon name="edit" size="small" /></button>
                        </div>
                    @endforeach
                    <button class="button button-secondary locations-add" type="button" wire:click="openCreate('site')"><x-icon name="plus" size="small" />Add site</button>
                </div>
            </section>

            <section aria-labelledby="rooms-title">
                <h2 class="eyebrow locations-eyebrow" id="rooms-title">Rooms in {{ $this->currentSite->name }}</h2>
                <div class="stack">
                    @if ($this->currentSite->is_mobile)
                        <x-state title="No rooms">{{ $this->currentSite->name }} is a mobile site. Its stock is held loose.</x-state>
                    @else
                        @forelse ($this->rooms as $each)
                            <div class="location-item" wire:key="room-{{ $each->id }}">
                                <button class="card location-card" type="button" wire:click="chooseRoom({{ $each->id }})" aria-pressed="{{ $each->is($this->currentRoom) ? 'true' : 'false' }}">
                                    <span class="card-title">{{ $each->label() }}</span>
                                    <span class="text-dim text-tiny">{{ $each->shelves_count }} {{ Str::plural('shelf', $each->shelves_count) }} · {{ $each->containers_count ? $each->containers_count.' '.Str::plural('container', $each->containers_count) : 'no containers' }}</span>
                                    <span class="location-figures">{{ number_format($each->sku_count) }} {{ ('SKU'.($each->sku_count === 1 ? '' : 's')) }}</span>
                                </button>
                                <button class="button button-quiet button-icon place-edit location-edit" type="button" wire:click="openPlace('room', {{ $each->id }})" aria-label="Edit room {{ $each->name }}" title="Edit room {{ $each->name }}"><x-icon name="edit" size="small" /></button>
                            </div>
                        @empty
                            <x-state title="No rooms yet">Add the first room, then its shelves.</x-state>
                        @endforelse
                        <button class="button button-secondary locations-add" type="button" wire:click="openCreate('room')"><x-icon name="plus" size="small" />Add room</button>
                    @endif
                </div>
            </section>

            <section class="locations-shelves" aria-labelledby="shelves-title">
                <div class="section-head locations-shelves-head">
                    <h2 class="eyebrow" id="shelves-title">Shelves and containers{{ $this->currentRoom ? ' · '.$this->currentRoom->name : '' }}</h2>
                </div>

                @if (! $this->currentRoom)
                    <x-state title="Choose a room">Its shelves and containers are listed here.</x-state>
                @elseif ($this->shelves->isEmpty())
                    <x-state title="No shelves in {{ $this->currentRoom->name }}">
                        Add shelves here, or check stock in straight to this room.
                        <x-slot:action><button class="button button-secondary" type="button" wire:click="openCreate('shelf')">Add shelf</button></x-slot:action>
                    </x-state>
                @else
                    <div class="table-scroll shelves-table">
                        <table class="table table-fixed table-numeric">
                            <thead><tr><th class="column-code" data-main>Shelf</th><th>Holds</th><th class="align-right column-number">SKUs</th><th class="align-right column-number">Units</th></tr></thead>
                            <tbody>
                            @foreach ($this->shelves as $each)
                                <tr wire:key="shelf-{{ $each->id }}" aria-selected="{{ $each->is($this->currentShelf) ? 'true' : 'false' }}">
                                    <td>
                                        <span class="place-cell">
                                            <button class="row-link shelf-pick" type="button" wire:click="chooseShelf({{ $each->id }})" aria-pressed="{{ $each->is($this->currentShelf) ? 'true' : 'false' }}">{{ $each->code }}</button>
                                            <button class="button button-quiet button-icon place-edit" type="button" wire:click="openPlace('shelf', {{ $each->id }})" aria-label="Edit shelf {{ $each->code }}" title="Edit shelf {{ $each->code }}"><x-icon name="edit" size="small" /></button>
                                        </span>
                                    </td>
                                    <td class="text-muted">{{ $each->holds }}</td>
                                    <td class="align-right">{{ $each->stock_levels_count }}</td>
                                    <td class="align-right">{{ number_format($each->units ?? 0) }}</td>
                                </tr>
                                @foreach ($each->containers as $container)
                                    <tr wire:key="container-{{ $container->id }}">
                                        <td class="cell-child">
                                            <span class="place-cell">
                                                <span>{{ $container->code }}</span>
                                                <button class="button button-quiet button-icon place-edit" type="button" wire:click="openPlace('container', {{ $container->id }})" aria-label="Edit container {{ $container->code }}" title="Edit container {{ $container->code }}"><x-icon name="edit" size="small" /></button>
                                            </span>
                                        </td>
                                        <td class="text-dim">{{ $container->holds }}</td>
                                        <td class="align-right">{{ $container->stock_levels_count }}</td>
                                        <td class="align-right">{{ number_format($container->units ?? 0) }}</td>
                                    </tr>
                                @endforeach
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="row row-wrap locations-actions">
                        <button class="button button-secondary" type="button" wire:click="openCreate('shelf')">Add shelf</button>
                        <button class="button button-secondary" type="button" wire:click="openCreate('container')">Add container to {{ $this->currentShelf->code }}</button>
                    </div>
                @endif
            </section>
        </div>
    </main>

    <x-dialog model="showCreate" :title="'Add '.$create['type']">
        <div class="stack locations-form">
            @if ($create['type'] !== 'site')
                <div class="field">
                    <label for="create-parent">{{ ['room' => 'Site', 'shelf' => 'Room', 'container' => 'Shelf'][$create['type']] }}</label>
                    <select class="input" id="create-parent" wire:model="create.parent" @error('create.parent') aria-invalid="true" @enderror>
                        <option value="">Choose</option>
                        @if ($create['type'] === 'room')
                            @foreach ($this->sites->reject->is_mobile as $each)<option value="{{ $each->id }}">{{ $each->name }}</option>@endforeach
                        @elseif ($create['type'] === 'shelf')
                            @foreach ($this->rooms as $each)<option value="{{ $each->id }}">{{ $each->label() }}</option>@endforeach
                        @else
                            @foreach ($this->shelves as $each)<option value="{{ $each->id }}">Shelf {{ $each->code }}</option>@endforeach
                        @endif
                    </select>
                    <x-field-error for="create.parent" />
                </div>
            @endif
            <div class="field">
                <label for="create-name">{{ in_array($create['type'], ['site', 'room']) ? 'Name' : 'Code' }}</label>
                <input @class(['input', 'mono' => ! in_array($create['type'], ['site', 'room'])]) id="create-name" wire:model="create.name"
                       placeholder="{{ ['site' => 'Building or van name', 'room' => 'Like Hall C', 'shelf' => 'Like A-06', 'container' => 'Like A-06-1'][$create['type']] }}"
                       @error('create.name') aria-invalid="true" aria-describedby="create-name-error" @enderror>
                <x-field-error for="create.name" />
            </div>
            <div class="field">
                <label for="create-detail">{{ ['site' => 'City', 'room' => 'Purpose', 'shelf' => 'Holds', 'container' => 'Holds'][$create['type']] }} <span class="text-faint">optional</span></label>
                <input class="input" id="create-detail" wire:model="create.detail">
            </div>
            @if ($create['type'] === 'site')
                <label class="radio"><input type="checkbox" wire:model="create.mobile"><span class="radio-dot rules-box"></span>Mobile site, like a van (no rooms, stock held loose)</label>
            @endif
        </div>
        <x-slot:actions>
            <button class="button button-secondary" type="button" wire:click="$set('showCreate', false)">Cancel</button>
            <button class="button button-primary" type="button" wire:click="saveCreate">Add {{ $create['type'] }}</button>
        </x-slot:actions>
    </x-dialog>

    <x-dialog model="showSite" :title="'Edit '.$this->currentSite->name">
        <div class="stack locations-form">
            <div class="field">
                <label for="site-name">Name</label>
                <input class="input" id="site-name" wire:model="siteForm.name" autofocus @error('siteForm.name') aria-invalid="true" aria-describedby="siteForm-name-error" @enderror>
                <x-field-error for="siteForm.name" />
            </div>
            <div class="field">
                <label for="site-city">City <span class="text-faint">optional</span></label>
                <input class="input" id="site-city" wire:model="siteForm.city">
            </div>
            @if ($this->currentSite->rooms_count)
                <div class="field-hint">{{ $this->currentSite->name }} has {{ $this->currentSite->rooms_count }} {{ Str::plural('room', $this->currentSite->rooms_count) }}, so it stays a fixed site.</div>
            @else
                <label class="radio"><input type="checkbox" wire:model="siteForm.mobile"><span class="radio-dot rules-box"></span>Mobile site, like a van (no rooms, stock held loose)</label>
            @endif

            <div class="locations-danger" aria-labelledby="site-delete-title">
                <h3 class="locations-danger-title" id="site-delete-title">Delete this site</h3>
                @if ($blocker = $this->siteDeleteBlocker())
                    <p class="locations-danger-text">{{ $blocker }}</p>
                @else
                    @php($site = $this->currentSite)
                    <p class="locations-danger-text">
                        Removes {{ $site->name }}{{ $site->rooms_count ? ', its '.$site->rooms_count.' '.Str::plural('room', $site->rooms_count).' with their shelves and containers' : '' }}{{ $site->movements_count ? ', and its history of '.number_format($site->movements_count).' '.Str::plural('movement', $site->movements_count) : '' }}. This cannot be undone.
                    </p>
                    <button class="button button-danger" type="button" wire:click="deleteSite" data-confirm-title="Delete {{ $site->name }}?" data-confirm-action="Delete site" data-confirm-tone="danger" wire:confirm="Delete {{ $site->name }} for good?{{ $site->movements_count ? ' Its '.number_format($site->movements_count).' '.Str::plural('movement', $site->movements_count).' will be deleted with it.' : '' }}">Delete {{ $site->name }}</button>
                @endif
                <x-field-error for="siteForm.delete" />
            </div>
        </div>
        <x-slot:actions>
            <button class="button button-secondary" type="button" wire:click="$set('showSite', false)">Cancel</button>
            <button class="button button-primary" type="button" wire:click="saveSite">Save site</button>
        </x-slot:actions>
    </x-dialog>

    <x-dialog model="showPlace" :title="'Edit '.$placeForm['type']">
        @php($isRoom = $placeForm['type'] === 'room')
        <div class="stack locations-form">
            <div class="field">
                <label for="place-name">{{ $isRoom ? 'Name' : 'Code' }}</label>
                <input @class(['input', 'mono' => ! $isRoom]) id="place-name" wire:model="placeForm.name" autofocus @error('placeForm.name') aria-invalid="true" aria-describedby="placeForm-name-error" @enderror>
                <x-field-error for="placeForm.name" />
                @unless ($isRoom)
                    <div class="field-hint">Reprint this {{ $placeForm['type'] }}'s labels after changing its code.</div>
                @endunless
            </div>
            <div class="field">
                <label for="place-detail">{{ $isRoom ? 'Purpose' : 'Holds' }} <span class="text-faint">optional</span></label>
                <input class="input" id="place-detail" wire:model="placeForm.detail">
            </div>
        </div>

        @if ($showPlace)
            <div class="locations-danger">
                <div class="locations-danger-title">Delete this {{ $placeForm['type'] }}</div>
                @if ($blocker = $this->placeDeleteBlocker())
                    <p class="locations-danger-text">{{ $blocker }}</p>
                @else
                    <p class="locations-danger-text">
                        @switch($placeForm['type'])
                            @case('room') Removes the room with its shelves and containers. @break
                            @case('shelf') Removes the shelf with its containers. @break
                            @default Items stored in it stay on its shelf.
                        @endswitch
                        This cannot be undone.
                    </p>
                    <div><button class="button button-danger" type="button" wire:click="deletePlace" data-confirm-title="Delete this {{ $placeForm['type'] }}?" data-confirm-action="Delete {{ $placeForm['type'] }}" data-confirm-tone="danger" wire:confirm="Delete this {{ $placeForm['type'] }} for good?">Delete {{ $placeForm['type'] }}</button></div>
                @endif
                <x-field-error for="placeForm.delete" />
            </div>
        @endif

        <x-slot:actions>
            <button class="button button-secondary" type="button" wire:click="$set('showPlace', false)">Cancel</button>
            <button class="button button-primary" type="button" wire:click="savePlace">Save {{ $placeForm['type'] }}</button>
        </x-slot:actions>
    </x-dialog>

</div>
