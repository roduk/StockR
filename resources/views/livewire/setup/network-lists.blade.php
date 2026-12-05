<div class="page-root">
    <x-topbar.standard />

    <main class="app-body" id="content">
        <div class="page-head">
            <div>
                <h1>Cable and optic lists</h1>
                <div class="page-meta">The choices when adding a cable or optic. Optic vendors come from <a href="{{ route('setup.manufacturers') }}">Manufacturers</a>.</div>
            </div>
        </div>

        <x-setup-nav />


        @foreach ([\App\Enums\NetworkCategory::Cable, \App\Enums\NetworkCategory::Optic] as $category)
            <section class="lists-section" aria-labelledby="lists-{{ $category->value }}">
                <div class="section-head">
                    <h2 class="section-title" id="lists-{{ $category->value }}">{{ $category->plural() }}</h2>
                    <a class="text-small" href="{{ route($category->routeName()) }}">Open {{ $category->plural() }}</a>
                </div>
                <div class="lists-grid">
                    @foreach (\App\Enums\NetworkList::forCategory($category) as $list)
                        @php $options = $lists[$list->value]; @endphp
                        <div class="card lists-card" wire:key="list-{{ $list->value }}">
                            <h3 class="card-title" id="list-{{ $list->value }}">{{ $list->label() }}</h3>
                            <p class="lists-hint text-dim">{{ $list->hint() }}</p>

                            <form class="lists-add" wire:submit="add('{{ $list->value }}')">
                                <label class="visually-hidden" for="add-{{ $list->value }}">New entry in {{ $list->label() }}</label>
                                <input class="input" id="add-{{ $list->value }}" wire:model="names.{{ $list->value }}" placeholder="Add to {{ strtolower($list->label()) }}" autocomplete="off" @error('names.'.$list->value) aria-invalid="true" aria-describedby="names-{{ $list->value }}-error" @enderror>
                                @if ($list->hasMedium())
                                    <label class="visually-hidden" for="medium-{{ $list->value }}">Medium</label>
                                    <select class="input lists-medium" id="medium-{{ $list->value }}" wire:model="mediums.{{ $list->value }}">
                                        @if ($list === \App\Enums\NetworkList::Connector)
                                            <option value="">Either</option>
                                        @endif
                                        @foreach (\App\Models\NetworkOption::MEDIUMS as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                <button class="button button-secondary" type="submit">Add</button>
                            </form>
                            <x-field-error for="names.{{ $list->value }}" />

                            @if ($options->isEmpty())
                                <div class="lists-empty">
                                    <p class="text-dim text-small">Nothing here yet. Start from the usual {{ count($list->starter()) }}: {{ implode(', ', array_slice(array_keys($list->starter()), 0, 5)) }}{{ count($list->starter()) > 5 ? ' and more' : '' }}.</p>
                                    <button class="button button-secondary button-small" type="button" wire:click="addStarter('{{ $list->value }}')">Add the usual {{ strtolower($list->label()) }}</button>
                                </div>
                            @else
                                <ul class="lists-items" aria-labelledby="list-{{ $list->value }}">
                                    @foreach ($options as $option)
                                        <li class="lists-item" wire:key="option-{{ $option->id }}">
                                            @if ($renaming === $option->id)
                                                <form class="lists-rename" wire:submit="saveRename">
                                                    <label class="visually-hidden" for="rename-{{ $option->id }}">New name</label>
                                                    <input class="input" id="rename-{{ $option->id }}" wire:model="rename" @error('rename') aria-invalid="true" @enderror>
                                                    @if ($list->hasMedium())
                                                        <label class="visually-hidden" for="rename-medium-{{ $option->id }}">Medium</label>
                                                        <select class="input lists-medium" id="rename-medium-{{ $option->id }}" wire:model="renameMedium">
                                                            @if ($list === \App\Enums\NetworkList::Connector)
                                                                <option value="">Either</option>
                                                            @endif
                                                            @foreach (\App\Models\NetworkOption::MEDIUMS as $value => $label)
                                                                <option value="{{ $value }}">{{ $label }}</option>
                                                            @endforeach
                                                        </select>
                                                    @endif
                                                    <button class="button button-primary button-small" type="submit">Save</button>
                                                    <button class="button button-quiet button-small" type="button" wire:click="$set('renaming', null)">Cancel</button>
                                                </form>
                                                <x-field-error for="rename" />
                                            @else
                                                <span class="lists-label">
                                                    <span class="lists-name">{{ $option->name }}</span>
                                                    @if ($list->hasMedium())
                                                        <span class="tag tag-outline">{{ $option->medium ? \App\Models\NetworkOption::MEDIUMS[$option->medium] : 'Either' }}</span>
                                                    @endif
                                                </span>
                                                <span class="lists-used text-dim">{{ $option->used ? $option->used.' '.Str::plural('line', $option->used) : 'unused' }}</span>
                                                <span class="lists-actions">
                                                    <button class="button button-ghost button-small" type="button" wire:click="startRename({{ $option->id }})" aria-label="Edit {{ $option->name }}">Edit</button>
                                                    <button class="button button-quiet button-small" type="button" wire:click="remove({{ $option->id }})" aria-label="Remove {{ $option->name }}" @unless ($option->used) data-confirm-title="Remove {{ $option->name }}?" data-confirm-action="Remove" data-confirm-tone="danger" wire:confirm="Remove {{ $option->name }}?" @endunless>Remove</button>
                                                </span>
                                                <x-field-error for="remove.{{ $option->id }}" />
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
    </main>
</div>
