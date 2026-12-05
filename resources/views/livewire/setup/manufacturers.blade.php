<div class="page-root">
    <x-topbar.standard />

    <main class="app-body" id="content">
        <div class="page-head">
            <div>
                <h1>Manufacturers</h1>
                <div class="page-meta">The choices in the Manufacturer dropdown when adding or editing an item.</div>
            </div>
        </div>

        <x-setup-nav />


        <form class="row makers-add" wire:submit="add">
            <label class="visually-hidden" for="maker-name">New manufacturer</label>
            <input class="input grow" id="maker-name" wire:model="name" placeholder="Manufacturer name" autocomplete="off" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
            <button class="button button-primary" type="submit"><x-icon name="plus" size="small" />Add</button>
        </form>
        <x-field-error for="name" />

        @if ($manufacturers->isEmpty())
            <x-state title="No manufacturers yet" class="makers-empty">Add the makers of the items you stock. Items then pick from this list.</x-state>
        @else
            <div class="table-scroll makers-table">
                <table class="table table-fixed">
                    <thead><tr><th>Name</th><th class="align-right column-items">Items</th><th class="column-actions"><span class="visually-hidden">Actions</span></th></tr></thead>
                    <tbody>
                    @foreach ($manufacturers as $manufacturer)
                        <tr wire:key="maker-{{ $manufacturer->id }}">
                            <td>
                                @if ($renaming === $manufacturer->id)
                                    <form class="row" wire:submit="saveRename">
                                        <label class="visually-hidden" for="rename-{{ $manufacturer->id }}">New name</label>
                                        <input class="input" id="rename-{{ $manufacturer->id }}" wire:model="rename" @error('rename') aria-invalid="true" @enderror>
                                        <button class="button button-primary button-small" type="submit">Save</button>
                                        <button class="button button-quiet button-small" type="button" wire:click="$set('renaming', null)">Cancel</button>
                                    </form>
                                    <x-field-error for="rename" />
                                @else
                                    {{ $manufacturer->name }}
                                @endif
                            </td>
                            <td class="align-right numeric">
                                <a href="{{ route('items.index', ['manufacturer' => $manufacturer->id]) }}">{{ $manufacturer->items_count }}</a>
                            </td>
                            <td class="cell-actions">
                                <button class="button button-ghost button-small" type="button" wire:click="startRename({{ $manufacturer->id }})">Rename</button>
                                <button class="button button-quiet button-small" type="button" wire:click="delete({{ $manufacturer->id }})" data-confirm-title="Remove {{ $manufacturer->name }}?" data-confirm-action="Remove manufacturer" data-confirm-tone="danger" wire:confirm="Remove {{ $manufacturer->name }}?{{ $manufacturer->items_count ? ' Its '.$manufacturer->items_count.' items will have no manufacturer.' : '' }}">Remove</button>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </main>
</div>
