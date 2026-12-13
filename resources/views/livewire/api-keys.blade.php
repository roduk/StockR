<div class="page-root">
    <x-topbar.standard />

    <main class="app-body" id="content">
        <div class="page-head">
            <div>
                <h1>API keys</h1>
                <div class="page-meta">Keys let other systems read and change stock through the <a href="https://github.com/roduk/StockR/blob/main/docs/api.md">StockR API</a>. Each key does only what it is allowed to.</div>
            </div>
            <div class="page-actions">
                <button class="button button-primary" type="button" wire:click="openNew"><x-icon name="plus" size="small" />New key</button>
            </div>
        </div>

        @if ($keys->isEmpty())
            <x-state title="No API keys yet" class="keys-empty">Make a key for each system that needs the API, and allow only what it uses.</x-state>
        @else
            <div class="table-scroll keys-table">
                <table class="table table-fixed">
                    <thead>
                    <tr>
                        <th data-main>Name</th>
                        <th>Allowed</th>
                        <th class="column-used">Last used</th>
                        <th class="column-actions"><span class="visually-hidden">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($keys as $key)
                        <tr wire:key="key-{{ $key->id }}">
                            <td>
                                <div>{{ $key->name }}</div>
                                <div class="mono text-dim keys-prefix">{{ $key->prefix }}…</div>
                            </td>
                            <td>
                                @if ($key->permissions === [])
                                    <span class="text-muted">Nothing yet</span>
                                @else
                                    <div class="keys-allowed">
                                        @foreach ($permissions as $permission => $label)
                                            @if ($key->allows($permission))
                                                <span class="tag tag-neutral">{{ $label }}</span>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="text-muted">{{ $key->last_used_at ? $key->last_used_at->diffForHumans() : 'Never' }}</td>
                            <td class="cell-actions">
                                <button class="button button-ghost button-small" type="button" wire:click="openEdit({{ $key->id }})">Edit</button>
                                <button class="button button-quiet button-small" type="button" wire:click="delete({{ $key->id }})" data-confirm-title="Delete {{ $key->name }}?" data-confirm-action="Delete key" data-confirm-tone="danger" wire:confirm="Delete {{ $key->name }}? Anything still using it is refused from then on. This cannot be undone.">Delete</button>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </main>

    <x-dialog model="showForm" :title="$editing ? 'Edit API key' : 'New API key'" lead="Anything not allowed is refused.">
        <div class="stack keys-form">
            <div class="field">
                <label for="key-name">Name</label>
                <input class="input" id="key-name" wire:model="name" autocomplete="off" aria-describedby="key-name-hint @error('name') name-error @enderror" @error('name') aria-invalid="true" @enderror>
                <div class="field-hint" id="key-name-hint">The system that uses it. Stock it moves is logged under this name.</div>
                <x-field-error for="name" />
            </div>
            <fieldset class="field run-fieldset">
                <legend class="field-label">Permissions</legend>
                <div class="keys-permissions">
                    @foreach ($permissions as $permission => $label)
                        <div class="keys-permission" wire:key="permission-{{ $permission }}">
                            <span id="permission-{{ str_replace(':', '-', $permission) }}">{{ $label }}</span>
                            <div class="segment" role="radiogroup" aria-labelledby="permission-{{ str_replace(':', '-', $permission) }}">
                                <label class="segment-option"><input type="radio" value="allow" wire:model="access.{{ $permission }}">Allow</label>
                                <label class="segment-option"><input type="radio" value="deny" wire:model="access.{{ $permission }}">Deny</label>
                            </div>
                        </div>
                    @endforeach
                </div>
            </fieldset>
        </div>
        <x-slot:actions>
            <button class="button button-secondary" type="button" wire:click="$set('showForm', false)">Cancel</button>
            <button class="button button-primary" type="button" data-save-shortcut wire:click="save" wire:loading.attr="disabled" wire:target="save">{{ $editing ? 'Save key' : 'Make key' }}</button>
        </x-slot:actions>
    </x-dialog>

    <x-dialog model="showSecret" title="Copy the key now" lead="This is the only time StockR shows it. If it is lost, delete the key and make a new one.">
        @if ($secret)
            <div class="row keys-secret" x-data="{ copied: false }">
                <label class="visually-hidden" for="key-secret">API key</label>
                <input class="input mono grow" id="key-secret" value="{{ $secret }}" readonly @focus="$el.select()">
                <button class="button button-secondary" type="button" @click="navigator.clipboard.writeText(document.getElementById('key-secret').value).then(() => copied = true)">
                    <x-icon name="copy" size="small" /><span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                </button>
            </div>
        @endif
        <x-slot:actions>
            <button class="button button-primary" type="button" wire:click="closeSecret">Done</button>
        </x-slot:actions>
    </x-dialog>
</div>
