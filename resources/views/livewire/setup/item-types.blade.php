<div class="page-root">
    <x-topbar.standard />

    <main class="app-body" id="content">
        <div class="page-head">
            <div>
                <h1>Item types</h1>
                <div class="page-meta">A type decides which custom fields and field groups an item has.</div>
            </div>
            <div class="page-actions">
                <button class="button button-primary" type="button" wire:click="newType"><x-icon name="plus" size="small" />New type</button>
            </div>
        </div>

        <x-setup-nav />


        @if ($this->types->isEmpty())
            <x-state title="No item types yet">
                Create a type for each kind of stock you keep, then add the fields it needs.
                <x-slot:action><button class="button button-primary" type="button" wire:click="newType"><x-icon name="plus" size="small" />New type</button></x-slot:action>
            </x-state>
        @else
            <div class="types-layout">
                <section aria-labelledby="types-title">
                    <h2 class="eyebrow types-eyebrow" id="types-title">Types</h2>
                    <div class="stack">
                        @foreach ($this->types as $type)
                            <button class="card type-card" type="button" wire:click="choose({{ $type->id }})" aria-pressed="{{ $type->id === $this->current?->id ? 'true' : 'false' }}" wire:key="type-{{ $type->id }}">
                                <span class="card-title">{{ $type->name }}</span>
                                @php($fieldCount = $type->placements()->count())
                                <span class="text-dim text-tiny">{{ $fieldCount }} {{ Str::plural('field', $fieldCount) }} · {{ $type->items_count }} {{ Str::plural('item', $type->items_count) }}</span>
                            </button>
                        @endforeach
                    </div>
                </section>

                @if ($type = $this->current)
                    <section class="types-detail" aria-labelledby="type-title">
                        <div class="row types-head">
                            <div class="grow">
                                <h2 class="section-title" id="type-title">{{ $type->name }}</h2>
                                @if ($type->description)<div class="page-meta">{{ $type->description }}</div>@endif
                            </div>
                            <button class="button button-secondary" type="button" wire:click="editType">Rename</button>
                            <button class="button button-quiet" type="button" wire:click="deleteType" data-confirm-title="Delete {{ $type->name }}?" data-confirm-action="Delete type" data-confirm-tone="danger" wire:confirm="Delete {{ $type->name }}? Its {{ $this->types->firstWhere('id', $type->id)?->items_count ?? 0 }} items keep their stock but lose this type and its fields.">Delete</button>
                        </div>

                        <div class="section-head types-list-head">
                            <h3 class="eyebrow">Field list</h3>
                            <span class="text-dim text-tiny">Drag to reorder. Items show fields and groups in this order.</span>
                        </div>

                        @if ($type->fieldList->isEmpty())
                            <x-state title="{{ $type->name }} has no fields yet">Add fields from the library or a whole field group. Items of this type then ask for them.</x-state>
                        @else
                            @include('livewire.setup.partials.field-rows', ['entries' => $type->fieldList, 'ownerName' => $type->name])
                        @endif

                        <div class="row row-wrap types-add">
                            <x-menu label="Add a field" icon="plus" button-class="button button-secondary">
                                @forelse ($this->available as $field)
                                    <button class="menu-item" type="button" role="menuitem" wire:click="addField({{ $field->id }})">{{ $field->label }} <span class="text-dim text-tiny">{{ $field->typeSummary() }}</span></button>
                                @empty
                                    <div class="menu-heading">Every library field is already on this type</div>
                                @endforelse
                            </x-menu>
                            <x-menu label="Add a group" icon="fields" button-class="button button-secondary">
                                @forelse ($this->availableGroups as $group)
                                    <button class="menu-item" type="button" role="menuitem" wire:click="addGroup({{ $group->id }})">
                                        {{ $group->name }}
                                        <span class="text-dim text-tiny">{{ $group->clashes->isNotEmpty() ? 'clashes with '.$group->clashes->join(', ') : $group->fieldList->count().' '.Str::plural('field', $group->fieldList->count()) }}</span>
                                    </button>
                                @empty
                                    <div class="menu-heading">No other groups. Create one under Field groups.</div>
                                @endforelse
                            </x-menu>
                            <button class="button button-ghost" type="button" wire:click="$dispatch('open-field-editor', { forType: {{ $type->id }} })">Create a new field</button>
                        </div>
                    </section>
                @endif
            </div>
        @endif
    </main>

    <livewire:setup.field-editor />

    <x-dialog model="showType" :title="$editingType ? 'Rename type' : 'New item type'">
        <div class="stack types-form">
            <div class="field">
                <label for="type-name">Name</label>
                <input class="input" id="type-name" autofocus wire:model="typeForm.name" placeholder="For example Transceiver" @error('typeForm.name') aria-invalid="true" aria-describedby="typeForm-name-error" @enderror>
                <x-field-error for="typeForm.name" />
            </div>
            <div class="field">
                <label for="type-description">Description <span class="text-faint">optional</span></label>
                <input class="input" id="type-description" wire:model="typeForm.description">
            </div>
        </div>
        <x-slot:actions>
            <button class="button button-secondary" type="button" wire:click="$set('showType', false)">Cancel</button>
            <button class="button button-primary" type="button" wire:click="saveType">{{ $editingType ? 'Save' : 'Create type' }}</button>
        </x-slot:actions>
    </x-dialog>

    @include('livewire.setup.partials.rules-dialog', ['ownerName' => $this->current?->name ?? '', 'scopeNote' => 'These rules apply to this type only. The field itself is edited in the library.'])
</div>
