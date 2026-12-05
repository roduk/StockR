<div class="page-root">
    <x-topbar.standard />

    <main class="app-body" id="content">
        <div class="page-head">
            <div>
                <h1>Custom fields</h1>
                <div class="page-meta">Define a field once. Item fields go on item types; optic and movement fields are asked as stock moves.</div>
            </div>
            <div class="page-actions">
                <button class="button button-primary" type="button" wire:click="$dispatch('open-field-editor')"><x-icon name="plus" size="small" />New field</button>
            </div>
        </div>

        <x-setup-nav />


        @if ($fields->isEmpty())
            <x-state title="No custom fields yet">
                Custom fields hold the details that differ between kinds of stock, like a transceiver's speed or a cable's length. Create one, then add it to an item type.
                <x-slot:action><button class="button button-primary" type="button" wire:click="$dispatch('open-field-editor')"><x-icon name="plus" size="small" />New field</button></x-slot:action>
            </x-state>
        @else
            <div class="table-scroll fields-table">
                <table class="table table-fixed">
                    <thead><tr><th>Label</th><th class="column-name">Name</th><th class="column-type">Type</th><th class="column-describes">Describes</th><th>Used by</th><th class="align-right column-values">Values</th><th class="column-actions"><span class="visually-hidden">Actions</span></th></tr></thead>
                    <tbody>
                    @foreach ($fields as $field)
                        <tr wire:key="field-{{ $field->id }}">
                            <td>
                                <button class="row-link field-open" type="button" wire:click="$dispatch('open-field-editor', { id: {{ $field->id }} })">{{ $field->label }}</button>
                                @if ($field->summary)<div class="part-sub">{{ $field->summary }}</div>@endif
                            </td>
                            <td class="mono text-muted">{{ $field->name }}</td>
                            <td class="text-muted">{{ $field->typeSummary() }}</td>
                            <td><span class="tag {{ $field->describes === 'part' ? 'tag-neutral' : 'tag-accent' }}">{{ \App\Models\CustomField::DESCRIBES[$field->describes] ?? 'The item' }}</span></td>
                            <td class="text-muted">
                                @if ($field->describes === 'part')
                                    @php($usedBy = $field->placements->toBase()->map(fn ($placement) => $placement->itemType->name)->sort()->merge($field->groupPlacements->map(fn ($placement) => $placement->fieldGroup->name.' group')->sort()))
                                    {{ $usedBy->join(', ') ?: 'Not used yet' }}
                                @else
                                    {{ $field->askedSummary() }}
                                @endif
                            </td>
                            <td class="align-right numeric">{{ $field->values_count + $field->entries_count }}</td>
                            <td class="cell-actions">
                                <x-menu label="" icon="more" align="end" button-class="button button-quiet button-icon" aria-label="Actions for {{ $field->label }}">
                                    <button class="menu-item" type="button" role="menuitem" wire:click="$dispatch('open-field-editor', { id: {{ $field->id }} })">Edit field</button>
                                    <button class="menu-item" type="button" role="menuitem" wire:click="delete({{ $field->id }})" data-confirm-title="Delete this field?" data-confirm-action="Delete field" data-confirm-tone="danger" wire:confirm="Delete {{ $field->label }}? It is removed from every item type and its {{ $field->values_count + $field->entries_count }} stored {{ Str::plural('value', $field->values_count + $field->entries_count) }} are deleted.">Delete field</button>
                                </x-menu>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </main>

    <livewire:setup.field-editor />
</div>
