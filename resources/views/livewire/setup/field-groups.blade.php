<div class="page-root">
    <x-topbar.standard />

    <main class="app-body" id="content">
        <div class="page-head">
            <div>
                <h1>Field groups</h1>
                <div class="page-meta">A group is a set of fields you can add to several item types at once. It shows as its own section on the item form.</div>
            </div>
            <div class="page-actions">
                <button class="button button-primary" type="button" wire:click="newGroup"><x-icon name="plus" size="small" />New group</button>
            </div>
        </div>

        <x-setup-nav />


        @if ($this->groups->isEmpty())
            <x-state title="No field groups yet">
                Group fields that several types share, like warranty details or a set of network properties, so you set them up once.
                <x-slot:action><button class="button button-primary" type="button" wire:click="newGroup"><x-icon name="plus" size="small" />New group</button></x-slot:action>
            </x-state>
        @else
            <div class="types-layout">
                <section aria-labelledby="groups-title">
                    <h2 class="eyebrow types-eyebrow" id="groups-title">Groups</h2>
                    <div class="stack">
                        @foreach ($this->groups as $group)
                            <button class="card type-card" type="button" wire:click="choose({{ $group->id }})" aria-pressed="{{ $group->id === $this->current?->id ? 'true' : 'false' }}" wire:key="group-{{ $group->id }}">
                                <span class="card-title">{{ $group->name }}</span>
                                <span class="text-dim text-tiny">{{ $group->field_list_count }} {{ Str::plural('field', $group->field_list_count) }} · used by {{ $group->item_types_count }} {{ Str::plural('type', $group->item_types_count) }}</span>
                            </button>
                        @endforeach
                    </div>
                </section>

                @if ($group = $this->current)
                    <section class="types-detail" aria-labelledby="group-title">
                        <div class="row types-head">
                            <div class="grow">
                                <h2 class="section-title" id="group-title">{{ $group->name }}</h2>
                                <div class="page-meta">
                                    Shown as "{{ $group->heading() }}"{{ $group->description ? ' · '.$group->description : '' }}
                                </div>
                                <div class="page-meta">
                                    Used by:
                                    @forelse ($group->itemTypes as $type)
                                        <a href="{{ route('setup.types', ['type' => $type->id]) }}">{{ $type->name }}</a>@if (! $loop->last), @endif
                                    @empty
                                        no item types yet. Add it from Item types.
                                    @endforelse
                                </div>
                            </div>
                            <button class="button button-secondary" type="button" wire:click="editGroup">Edit</button>
                            <button class="button button-quiet" type="button" wire:click="deleteGroup" data-confirm-title="Delete {{ $group->name }}?" data-confirm-action="Delete group" data-confirm-tone="danger" wire:confirm="Delete {{ $group->name }}? It is removed from {{ $group->itemTypes->count() }} {{ Str::plural('type', $group->itemTypes->count()) }}. The fields stay in the library.">Delete</button>
                        </div>

                        <div class="section-head types-list-head">
                            <h3 class="eyebrow">Fields in this group</h3>
                            <span class="text-dim text-tiny">Changes here apply to every type that uses the group.</span>
                        </div>

                        @if ($group->fieldList->isEmpty())
                            <x-state title="{{ $group->name }} has no fields yet">Add fields from the library, or create a new one.</x-state>
                        @else
                            @include('livewire.setup.partials.field-rows', ['entries' => $group->fieldList, 'ownerName' => $group->name])
                        @endif

                        <div class="row row-wrap types-add">
                            <x-menu label="Add a field" icon="plus" button-class="button button-secondary">
                                @forelse ($this->available as $field)
                                    <button class="menu-item" type="button" role="menuitem" wire:click="addField({{ $field->id }})">{{ $field->label }} <span class="text-dim text-tiny">{{ $field->typeSummary() }}</span></button>
                                @empty
                                    <div class="menu-heading">No library field can be added without clashing</div>
                                @endforelse
                            </x-menu>
                            <button class="button button-ghost" type="button" wire:click="$dispatch('open-field-editor', { forGroup: {{ $group->id }} })">Create a new field</button>
                        </div>
                    </section>
                @endif
            </div>
        @endif
    </main>

    <livewire:setup.field-editor />

    @include('livewire.setup.partials.rules-dialog', ['ownerName' => $this->current?->name ?? '', 'scopeNote' => 'These rules apply wherever this group is used. Conditions can only refer to fields in the same group.'])

    <x-dialog model="showGroup" :title="$editingGroup ? 'Edit group' : 'New field group'">
        <div class="stack types-form">
            <div class="field">
                <label for="group-name">Name</label>
                <input class="input" id="group-name" autofocus wire:model="groupForm.name" placeholder="For example Warranty" @error('groupForm.name') aria-invalid="true" aria-describedby="groupForm-name-error" @enderror>
                <x-field-error for="groupForm.name" />
            </div>
            <div class="field">
                <label for="group-header">Header on the item form <span class="text-faint">optional</span></label>
                <input class="input" id="group-header" wire:model="groupForm.header" placeholder="Uses the name when empty">
            </div>
            <div class="field">
                <label for="group-description">Description <span class="text-faint">optional</span></label>
                <input class="input" id="group-description" wire:model="groupForm.description" placeholder="Shown under the header">
            </div>
        </div>
        <x-slot:actions>
            <button class="button button-secondary" type="button" wire:click="$set('showGroup', false)">Cancel</button>
            <button class="button button-primary" type="button" wire:click="saveGroup">{{ $editingGroup ? 'Save' : 'Create group' }}</button>
        </x-slot:actions>
    </x-dialog>
</div>
