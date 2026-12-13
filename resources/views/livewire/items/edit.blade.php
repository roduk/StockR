<div class="page-root" x-data="draft(@js($this->draftKey()), @js($this->draftFields()))">
    <x-topbar>
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('items.index') }}">Items</a>
            <span aria-hidden="true">/</span>
            @if ($item)
                <a href="{{ route('items.show', $item) }}">{{ $item->sku }}</a><span aria-hidden="true">/</span><span aria-current="page">Edit</span>
            @else
                <span aria-current="page">New item</span>
            @endif
        </nav>
        <div class="topbar-actions">
            <span class="text-faint text-small edit-draft" x-text="savedLabel" title="Kept in this browser until you save or discard. Photos are not kept."></span>
            <button class="button button-secondary" type="button" wire:click="cancel">{{ $item ? 'Cancel' : 'Discard' }}</button>
            <button class="button button-primary" type="submit" form="item-form" data-save-shortcut wire:loading.attr="disabled" wire:target="save, uploads">Save item</button>
        </div>
    </x-topbar>

    <form class="app-columns" id="item-form" wire:submit="save" novalidate>
        <x-draft-note :what="$item ? 'changes' : 'new item'" class="edit-failure" />
        @if ($errors->any())
            <div class="callout callout-warn edit-failure" role="alert">
                <x-icon name="low-stock" />
                <div>
                    <div class="callout-title">Check {{ $errors->count() === 1 ? 'one field' : $errors->count().' fields' }} before saving</div>
                    <div class="callout-text">{{ $errors->first() }}</div>
                </div>
            </div>
        @endif

        <section aria-labelledby="edit-title">
            <h1 class="edit-title" id="edit-title">{{ $item ? 'Edit '.$item->name : 'New item' }}</h1>

            <div class="field edit-gap">
                <label for="part-name">Item name</label>
                <input class="input" id="part-name" wire:model="form.name" placeholder="As printed on the item or its box" @error('form.name') aria-invalid="true" aria-describedby="form-name-error" @enderror>
                <x-field-error for="form.name" />
            </div>
            <div class="field-grid edit-gap">
                <div class="field">
                    <label for="sku">SKU</label>
                    <input class="input mono" id="sku" wire:model="form.sku" placeholder="{{ $nextSku }}" @error('form.sku') aria-invalid="true" aria-describedby="sku-hint form-sku-error" @else aria-describedby="sku-hint" @enderror>
                    <div class="field-hint" id="sku-hint">Leave blank to use {{ $nextSku }}, or type your own code.</div>
                    <x-field-error for="form.sku" />
                </div>
                @barcodes
                <div class="field">
                    <label for="barcode">Barcode</label>
                    <div class="row edit-barcode" x-data="{ listening: false }">
                        <input class="input mono" id="barcode" wire:model="form.barcode" x-ref="barcode" @blur="listening = false" @keydown.enter.prevent="$el.blur()" aria-describedby="barcode-hint">
                        <button class="button button-secondary" type="button" @click="listening = true; $refs.barcode.select(); $refs.barcode.focus()"><x-icon name="scan" size="small" />Scan</button>
                        <span class="visually-hidden" id="barcode-hint" x-text="listening ? 'Scan the label with your handheld scanner now.' : ''" aria-live="polite"></span>
                    </div>
                </div>
                @endbarcodes
            </div>
            <div class="field-grid edit-gap">
                <div class="field">
                    <label for="item-type">Type</label>
                    <select class="input" id="item-type" wire:model.live="form.item_type_id" aria-describedby="item-type-hint">
                        <option value="">No type</option>
                        @foreach ($types as $type)
                            <option value="{{ $type->id }}">{{ $type->name }}</option>
                        @endforeach
                    </select>
                    <div class="field-hint" id="item-type-hint">
                        The type decides which details are asked for below.
                        @can('configure')<a href="{{ route('setup.types') }}">Manage types</a>@endcan
                    </div>
                </div>
                <div class="field">
                    <label for="manufacturer">Manufacturer</label>
                    <select class="input" id="manufacturer" wire:model="form.manufacturer_id">
                        <option value="">Not set</option>
                        @foreach ($manufacturers as $manufacturer)
                            <option value="{{ $manufacturer->id }}">{{ $manufacturer->name }}</option>
                        @endforeach
                    </select>
                    @can('configure')
                        <div class="field-hint"><a href="{{ route('setup.manufacturers') }}">Manage manufacturers</a></div>
                    @endcan
                </div>
            </div>

            @tags
                <fieldset class="field run-fieldset edit-gap">
                    <legend class="field-label">Tags</legend>
                    @if ($tags->isEmpty())
                        <div class="field-hint">
                            No tags yet.
                            @can('configure')<a href="{{ route('setup.tags') }}">Add tags in Setup</a>@endcan
                        </div>
                    @else
                        <div class="tags-choices">
                            @foreach ($tags as $tag)
                                <label class="tags-choice" wire:key="tag-choice-{{ $tag->id }}"><input type="checkbox" value="{{ $tag->id }}" wire:model="form.tags"><x-item-tag :tag="$tag" /></label>
                            @endforeach
                        </div>
                        @can('configure')
                            <div class="field-hint"><a href="{{ route('setup.tags') }}">Manage tags</a></div>
                        @endcan
                    @endif
                    <x-field-error for="form.tags.*" />
                </fieldset>
            @endtags

            @if ($this->type)
                <div class="edit-type-fields" aria-labelledby="type-fields-title">
                    <h2 class="eyebrow edit-eyebrow" id="type-fields-title">{{ $this->type->name }} details</h2>
                    @if ($this->type->placements()->isEmpty())
                        <div class="field-hint">{{ $this->type->name }} has no custom fields yet.</div>
                    @else
                        @foreach (\App\Models\Item::sections($this->visibleFields) as $section)
                            @if ($section['heading'])
                                <h3 class="edit-group-heading">{{ $section['heading'] }}</h3>
                                @if ($section['description'])
                                    <p class="edit-group-description">{{ $section['description'] }}</p>
                                @endif
                            @elseif (! $loop->first)
                                <h3 class="edit-group-heading">Other details</h3>
                            @endif
                            <div class="field-grid custom-fields-grid">
                                @foreach ($section['rows'] as $entry)
                                    <x-custom-field :entry="$entry" />
                                @endforeach
                            </div>
                        @endforeach
                    @endif
                </div>
            @endif

            <div class="field edit-gap-xl">
                <label for="desc">Description <span class="text-faint">optional</span></label>
                <textarea class="input" id="desc" wire:model="form.description" placeholder="What it is and what it fits"></textarea>
            </div>

            <div class="eyebrow edit-eyebrow">Photos</div>
            <div class="row edit-photos" x-data="pastePhotos('uploads')">
                @foreach ($photos as $photo)
                    <div class="edit-photo" wire:key="photo-{{ $photo->id }}">
                        <span class="thumb thumb-edit"><img src="{{ $photo->url() }}" alt="Photo {{ $loop->iteration }} of {{ $item->name }}"></span>
                        <button class="button button-quiet button-small" type="button" wire:click="removePhoto({{ $photo->id }})">Remove</button>
                    </div>
                @endforeach
                @foreach ($uploads as $index => $upload)
                    <div class="edit-photo" wire:key="upload-{{ $index }}">
                        <span class="thumb thumb-edit">
                            @if (method_exists($upload, 'isPreviewable') && $upload->isPreviewable())
                                <img src="{{ $upload->temporaryUrl() }}" alt="New photo {{ $loop->iteration }}">
                            @else
                                New photo
                            @endif
                        </span>
                        <button class="button button-quiet button-small" type="button" wire:click="dropUpload({{ $index }})">Remove</button>
                    </div>
                @endforeach
                <label class="thumb thumb-add thumb-edit file-drop">
                    <input type="file" accept="image/*" multiple wire:model="uploads" aria-label="Add photos">
                    <x-icon name="plus" size="small" />
                    <span wire:loading.remove wire:target="uploads">Add photo</span>
                    <span wire:loading wire:target="uploads">Uploading</span>
                </label>
            </div>
            <div class="field-hint">Or paste an image from the clipboard.</div>
            <x-field-error for="uploads.0" />
        </section>

        <section aria-label="Stock and storage">
            <div class="eyebrow edit-eyebrow">Stock</div>
            <div class="field-grid edit-gap-large">
                <div class="field">
                    <label for="low-stock-at">Low stock at</label>
                    <input class="input" id="low-stock-at" type="number" min="0" inputmode="numeric" wire:model="form.low_stock_at" placeholder="0" aria-describedby="low-stock-hint">
                    <div class="field-hint" id="low-stock-hint">Flagged as low stock at or below this number.</div>
                    <x-field-error for="form.low_stock_at" />
                </div>
                <div class="field">
                    <span class="field-label" id="tracking-label">Counted</span>
                    <div class="segment" role="radiogroup" aria-labelledby="tracking-label">
                        <label class="segment-option"><input type="radio" value="quantity" wire:model="form.tracking">By quantity</label>
                        <label class="segment-option"><input type="radio" value="serial" wire:model="form.tracking">By serial</label>
                    </div>
                </div>
            </div>

            @unless ($item)
            <div class="eyebrow edit-eyebrow edit-eyebrow-spaced">Where the first stock goes</div>
            <div class="field-grid edit-gap-large">
                <div class="field">
                    <label for="site">Site</label>
                    <select class="input" id="site" wire:model.live="form.site_id">
                        @foreach ($this->sites as $site)
                            <option value="{{ $site->id }}">{{ $site->name }}</option>
                        @endforeach
                    </select>
                    <x-field-error for="form.site_id" />
                </div>
                @if ($this->selectedSite?->is_mobile)
                    <div class="field">
                        <span class="field-label">Room</span>
                        <div class="field-hint">{{ $this->selectedSite->name }} has no rooms. Stock is held loose.</div>
                    </div>
                @else
                    <div class="field">
                        <label for="room">Room</label>
                        <select class="input" id="room" wire:model.live="form.room_id" @error('form.room_id') aria-invalid="true" aria-describedby="form-room_id-error" @enderror>
                            <option value="">Choose a room</option>
                            @foreach ($this->rooms as $room)
                                <option value="{{ $room->id }}">{{ $room->label() }}</option>
                            @endforeach
                        </select>
                        <x-field-error for="form.room_id" />
                    </div>
                    <div class="field">
                        <label for="shelf">Shelf <span class="text-faint">optional</span></label>
                        <select class="input" id="shelf" wire:model.live="form.shelf_id" @disabled(! $form['room_id']) @error('form.shelf_id') aria-invalid="true" aria-describedby="form-shelf_id-error" @enderror>
                            <option value="">{{ $form['room_id'] ? 'No shelf, in the room' : 'Choose a room first' }}</option>
                            @foreach ($this->shelves as $shelf)
                                <option value="{{ $shelf->id }}">{{ $shelf->code }}{{ $shelf->holds ? ' · '.$shelf->holds : '' }}</option>
                            @endforeach
                        </select>
                        <x-field-error for="form.shelf_id" />
                    </div>
                    <div class="field">
                        <label for="container">Container <span class="text-faint">optional</span></label>
                        <select class="input" id="container" wire:model.live="form.container_id" @disabled(! $form['shelf_id'])>
                            <option value="">{{ $form['shelf_id'] ? 'On the shelf directly' : 'Choose a shelf first' }}</option>
                            @foreach ($this->containers as $container)
                                <option value="{{ $container->id }}">{{ $container->code }}{{ $container->holds ? ' · '.$container->holds : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </div>
            @endunless

            @unless ($item)
                <div class="field edit-gap-xl">
                    <label for="opening">How many are in stock now?</label>
                    <input class="input edit-opening" id="opening" type="number" min="0" inputmode="numeric" wire:model="form.opening">
                    <x-field-error for="form.opening" />
                </div>
                <div class="callout">
                    <x-icon name="info" />
                    <div class="callout-text">This starting number is logged under your name, so every count has an author.</div>
                </div>
            @else
                <div class="callout">
                    <x-icon name="info" />
                    <div class="callout-text">Stock numbers and places change through check in, check out and stock checks, so every change has an author. To move some or all of it somewhere else, use Move stock on the item page.</div>
                </div>

                <div class="edit-danger">
                    <div class="edit-danger-title">Delete this item</div>
                    @if ($item->isOutEverywhere())
                        <p class="edit-danger-text">None is in stock at any site. Deleting removes the item with its movement history, field values and photos. This cannot be undone.</p>
                        <button class="button button-danger" type="button" wire:click="deleteItem" data-confirm-title="Delete item?" data-confirm-action="Delete item" data-confirm-tone="danger" wire:confirm="Delete {{ $item->name }} and its history for good?">Delete item</button>
                    @else
                        <p class="edit-danger-text">Some is still in stock. Check it all out before deleting the item.</p>
                    @endif
                    <x-field-error for="delete" />
                </div>
            @endunless
        </section>
    </form>
</div>
