<div class="page-root">
    <x-topbar.standard />

    <main class="app-body" id="content">
        <div class="page-head users-head">
            <div>
                <h1>Users</h1>
                <div class="page-meta">{{ $activeCount }} active · {{ $invitations->count() }} {{ Str::plural('invite', $invitations->count()) }} pending</div>
            </div>
            <div class="page-actions">
                <a class="button button-secondary" href="#roles">Roles</a>
                <button class="button button-primary" type="button" wire:click="openInvite"><x-icon name="plus" size="small" />Invite user</button>
            </div>
        </div>

        @error('user')<div class="field-error">{{ $message }}</div>@enderror

        <div class="table-scroll users-table section-gap-large">
            <table class="table table-fixed">
                <thead>
                <tr>
                    <th class="column-avatar"><span class="visually-hidden">Initials</span></th>
                    <th>Name</th>
                    <th class="column-email">Email</th>
                    <th class="column-role">Role</th>
                    <th class="column-sites">Sites</th>
                    <th class="column-active">Last active</th>
                    <th class="column-status">Status</th>
                    <th class="column-menu"><span class="visually-hidden">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($users as $user)
                    <tr wire:key="user-{{ $user->id }}">
                        <td><x-avatar :user="$user" :variant="$user->role === \App\Enums\Role::Admin ? 'accent' : 'neutral'" /></td>
                        <td @class(['text-muted' => ! $user->isActive()])><a class="row-link" href="{{ route('users.show', $user) }}">{{ $user->name }}</a>@if ($user->is(auth()->user())) <span class="text-dim text-small">(you)</span>@endif</td>
                        <td class="text-muted">{{ $user->email }}</td>
                        <td><span class="tag {{ $user->role->tag() }}">{{ $user->role->label() }}</span></td>
                        <td class="text-muted">{{ $user->all_sites ? 'All sites' : ($user->sites->pluck('name')->map(fn ($name) => Str::before($name, ' DC'))->join(', ') ?: 'None') }}</td>
                        <td class="text-dim">{{ $this->lastActive($user) }}</td>
                        <td><span class="tag {{ $user->isActive() ? 'tag-neutral' : 'tag-outline' }}">{{ $user->isActive() ? 'Active' : 'Deactivated' }}</span></td>
                        <td class="align-right">
                            <x-menu label="" icon="more" align="end" button-class="button button-quiet button-icon" aria-label="Actions for {{ $user->name }}">
                                @unless ($user->is(auth()->user()))
                                    <div class="menu-heading">Role</div>
                                    @foreach (\App\Enums\Role::cases() as $role)
                                        <button class="menu-item" type="button" role="menuitemradio" aria-checked="{{ $user->role === $role ? 'true' : 'false' }}" wire:click="setRole({{ $user->id }}, '{{ $role->value }}')">{{ $role->label() }}</button>
                                    @endforeach
                                    <div class="menu-divider"></div>
                                @endunless
                                <a class="menu-item" role="menuitem" href="{{ route('users.show', $user) }}">Open user page</a>
                                <button class="menu-item" type="button" role="menuitem" wire:click="openSites({{ $user->id }})">Edit site access</button>
                                @unless ($user->is(auth()->user()))
                                    <button class="menu-item" type="button" role="menuitem" wire:click="toggleActive({{ $user->id }})" @if ($user->isActive()) data-confirm-title="Deactivate {{ $user->name }}?" data-confirm-action="Deactivate" data-confirm-tone="danger" wire:confirm="Deactivate {{ $user->name }}? They are signed out and cannot sign in until reactivated." @endif>{{ $user->isActive() ? 'Deactivate' : 'Reactivate' }}</button>
                                @endunless
                            </x-menu>
                        </td>
                    </tr>
                @endforeach
                @foreach ($invitations as $invitation)
                    <tr wire:key="invite-{{ $invitation->id }}">
                        <td><x-avatar variant="invited" :initials="Str::of($invitation->name ?? $invitation->email)->explode(' ')->map(fn ($part) => Str::upper(Str::substr($part, 0, 1)))->take(2)->implode('')" /></td>
                        <td class="text-muted">{{ $invitation->name ?? 'Not set yet' }}</td>
                        <td class="text-muted">{{ $invitation->email }}</td>
                        <td><span class="tag {{ $invitation->role->tag() }}">{{ $invitation->role->label() }}</span></td>
                        <td class="text-muted">{{ $invitation->siteNames() }}</td>
                        <td class="text-dim">{{ $invitation->isOpen() ? 'Not yet' : 'Link expired' }}</td>
                        <td><span class="tag tag-outline">Invited</span></td>
                        <td class="align-right">
                            <x-menu label="" icon="more" align="end" button-class="button button-quiet button-icon" aria-label="Actions for the invite to {{ $invitation->email }}">
                                <button class="menu-item" type="button" role="menuitem" wire:click="resend({{ $invitation->id }})">Send invite again</button>
                                <button class="menu-item" type="button" role="menuitem" wire:click="cancelInvite({{ $invitation->id }})" data-confirm-title="Cancel invite?" data-confirm-action="Cancel invite" data-confirm-tone="danger" wire:confirm="Cancel the invite to {{ $invitation->email }}? The link in their email stops working.">Cancel invite</button>
                            </x-menu>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <h2 class="section-title roles-title" id="roles">What each role can do</h2>
        <div class="table-scroll roles-table">
            <table class="table table-fixed table-plain table-matrix">
                <thead><tr><th>Permission</th>@foreach (\App\Enums\Role::cases() as $role)<th class="align-center column-role">{{ $role->label() }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach (\App\Enums\Role::permissions() as $permission)
                    <tr>
                        <td>{{ $permission['label'] }}</td>
                        @foreach (\App\Enums\Role::cases() as $role)
                            @php($allowed = in_array($role, $permission['roles'], true))
                            <td @class(['permission', 'permission-off' => ! $allowed])><span aria-hidden="true">{{ $allowed ? '●' : '○' }}</span><span class="visually-hidden">{{ $role->label() }}: {{ $allowed ? 'yes' : 'no' }}</span></td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </main>

    <x-dialog model="showInvite" title="Invite a user" :lead="\App\Auth\AuthMode::ldap() ? 'They get an email asking them to sign in with their directory account. The invite works for 7 days; the email must match the one in the directory.' : 'They get an email with a link to set their password. The link works for 7 days.'">
        <div class="stack users-form">
            <div class="field">
                <label for="invite-name">Name <span class="text-faint">optional</span></label>
                <input class="input" id="invite-name" wire:model="invite.name" autocomplete="off">
            </div>
            <div class="field">
                <label for="invite-email">Work email</label>
                <input class="input" id="invite-email" type="email" wire:model="invite.email" autocomplete="off" @error('invite.email') aria-invalid="true" aria-describedby="invite-email-error" @enderror>
                <x-field-error for="invite.email" />
            </div>
            <div class="field">
                <span class="field-label" id="invite-role-label">Role</span>
                <div class="segment" role="radiogroup" aria-labelledby="invite-role-label">
                    @foreach (\App\Enums\Role::cases() as $role)
                        <label class="segment-option"><input type="radio" value="{{ $role->value }}" wire:model="invite.role">{{ $role->label() }}</label>
                    @endforeach
                </div>
            </div>
            <fieldset class="field run-fieldset">
                <legend class="field-label">Sites</legend>
                <div class="radio-list">
                    <label class="radio"><input type="checkbox" wire:model.live="invite.all_sites"><span class="radio-dot rules-box"></span>All sites, including ones added later</label>
                    @unless ($invite['all_sites'])
                        @foreach ($this->sites as $site)
                            <label class="radio"><input type="checkbox" value="{{ $site->id }}" wire:model="invite.sites"><span class="radio-dot rules-box"></span>{{ $site->name }}</label>
                        @endforeach
                    @endunless
                </div>
                <x-field-error for="invite.sites" />
            </fieldset>
        </div>
        <x-slot:actions>
            <button class="button button-secondary" type="button" wire:click="$set('showInvite', false)">Cancel</button>
            <button class="button button-primary" type="button" wire:click="sendInvite" wire:loading.attr="disabled" wire:target="sendInvite">Send invite</button>
        </x-slot:actions>
    </x-dialog>

    <x-dialog model="showSites" title="Site access">
        <fieldset class="field run-fieldset">
            <legend class="visually-hidden">Sites</legend>
            <div class="radio-list">
                <label class="radio"><input type="checkbox" wire:model.live="access.all_sites"><span class="radio-dot rules-box"></span>All sites, including ones added later</label>
                @unless ($access['all_sites'])
                    @foreach ($this->sites as $site)
                        <label class="radio"><input type="checkbox" value="{{ $site->id }}" wire:model="access.sites"><span class="radio-dot rules-box"></span>{{ $site->name }}</label>
                    @endforeach
                @endunless
            </div>
            <x-field-error for="access.sites" />
        </fieldset>
        <x-slot:actions>
            <button class="button button-secondary" type="button" wire:click="$set('showSites', false)">Cancel</button>
            <button class="button button-primary" type="button" wire:click="saveSites">Save access</button>
        </x-slot:actions>
    </x-dialog>
</div>
