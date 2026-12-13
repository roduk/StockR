<div class="page-root">
    <x-topbar.standard />

    <main class="app-body" id="content">
        <div class="page-head">
            <div>
                <h1>Tags</h1>
                <div class="page-meta">Labels for items, such as "Spares only" or "Customer owned". Items pick from this list.</div>
            </div>
            <div class="page-actions">
                <button class="button button-primary" type="button" wire:click="openNew"><x-icon name="plus" size="small" />New tag</button>
            </div>
        </div>

        <x-setup-nav />

        @if ($tags->isEmpty())
            <x-state title="No tags yet" class="tags-empty">Add a tag, then pick it on any item. Tags show on the item and in the Items list, and can filter it.</x-state>
        @else
            <div class="table-scroll tags-table">
                <table class="table table-fixed">
                    <thead><tr><th data-main>Tag</th><th class="align-right column-items">Items</th><th class="column-actions"><span class="visually-hidden">Actions</span></th></tr></thead>
                    <tbody>
                    @foreach ($tags as $tag)
                        <tr wire:key="tag-{{ $tag->id }}">
                            <td><x-item-tag :tag="$tag" /></td>
                            <td class="align-right numeric">
                                <a href="{{ route('items.index', ['tag' => $tag->id]) }}">{{ $tag->items_count }}</a>
                            </td>
                            <td class="cell-actions">
                                <button class="button button-ghost button-small" type="button" wire:click="openEdit({{ $tag->id }})">Edit</button>
                                <button class="button button-quiet button-small" type="button" wire:click="delete({{ $tag->id }})" data-confirm-title="Remove {{ $tag->name }}?" data-confirm-action="Remove tag" data-confirm-tone="danger" wire:confirm="Remove {{ $tag->name }}?{{ $tag->items_count ? ' It comes off '.$tag->items_count.' '.Str::plural('item', $tag->items_count).'.' : '' }}">Remove</button>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </main>

    <x-dialog model="showForm" :title="$editing ? 'Edit tag' : 'New tag'">
        <div class="stack tags-form">
            <div class="field">
                <label for="tag-name">Name</label>
                <input class="input" id="tag-name" wire:model.live.debounce.250ms="form.name" maxlength="40" autocomplete="off" @error('form.name') aria-invalid="true" aria-describedby="form-name-error" @enderror>
                <x-field-error for="form.name" />
            </div>
            <fieldset class="field run-fieldset">
                <legend class="field-label">Colour</legend>
                <div class="tags-choices">
                    @foreach (\App\Models\Tag::COLOURS as $value => $label)
                        <label class="tags-choice"><input type="radio" value="{{ $value }}" wire:model.live="form.colour"><span class="chip" data-colour="{{ $value }}">{{ $label }}</span></label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset class="field run-fieldset">
                <legend class="field-label">Icon <span class="text-faint">optional</span></legend>
                <div class="tags-choices">
                    <label class="tags-choice"><input type="radio" value="" wire:model.live="form.icon"><span class="chip" data-colour="grey">None</span></label>
                    @foreach (\App\Models\Tag::ICONS as $value => $label)
                        <label class="tags-choice"><input type="radio" value="{{ $value }}" wire:model.live="form.icon"><span class="chip" data-colour="grey"><x-icon :name="$value" size="small" />{{ $label }}</span></label>
                    @endforeach
                </div>
            </fieldset>
            <div class="tags-preview">
                <span class="field-label">Looks like</span>
                <x-item-tag :tag="$preview" />
            </div>
        </div>
        <x-slot:actions>
            <button class="button button-secondary" type="button" wire:click="$set('showForm', false)">Cancel</button>
            <button class="button button-primary" type="button" data-save-shortcut wire:click="save" wire:loading.attr="disabled" wire:target="save">{{ $editing ? 'Save tag' : 'Add tag' }}</button>
        </x-slot:actions>
    </x-dialog>
</div>
