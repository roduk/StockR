<div class="page-root">
    <x-topbar>
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('users') }}">Users</a>
            <span aria-hidden="true">/</span><span aria-current="page">{{ $user->name }}</span>
        </nav>
        <div class="topbar-actions">
            <button class="button button-secondary" type="button" wire:click="openDetails"><x-icon name="edit" size="small" />Edit details</button>
        </div>
    </x-topbar>

    <main class="app-body app-body-roomy" id="content">

        <div class="page-head profile-head">
            <div class="profile-who">
                <x-avatar :user="$user" :variant="$user->role === \App\Enums\Role::Admin ? 'accent' : 'neutral'" />
                <div>
                    <h1>{{ $user->name }}@if ($this->isSelf()) <span class="text-dim profile-you">(you)</span>@endif</h1>
                    <div class="page-meta">{{ $user->email }} · <span class="tag {{ $user->role->tag() }}">{{ $user->role->label() }}</span> <span class="tag {{ $user->isActive() ? 'tag-neutral' : 'tag-outline' }}">{{ $user->isActive() ? 'Active' : 'Deactivated' }}</span></div>
                </div>
            </div>
        </div>

        <div class="settings-grid profile-grid">
            <section class="settings-panel" aria-labelledby="profile-access">
                <h2 class="section-title" id="profile-access">Access</h2>

                <div class="field">
                    <span class="field-label" id="profile-role-label">Role</span>
                    @if ($this->isSelf())
                        <div class="field-hint">You cannot change your own role, so there is always an admin.</div>
                    @else
                        <div class="segment" role="radiogroup" aria-labelledby="profile-role-label">
                            @foreach (\App\Enums\Role::cases() as $role)
                                <label class="segment-option"><input type="radio" name="profile-role" value="{{ $role->value }}" @checked($user->role === $role) wire:click="setRole('{{ $role->value }}')">{{ $role->label() }}</label>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="profile-row">
                    <div>
                        <div class="profile-row-title">Sites</div>
                        <div class="text-muted">{{ $user->all_sites ? 'All sites, including ones added later' : ($user->sites->pluck('name')->join(', ') ?: 'None, so they cannot see any stock') }}</div>
                    </div>
                    <button class="button button-secondary button-small" type="button" wire:click="openSites">Change</button>
                </div>

                <div class="profile-row">
                    <div>
                        <div class="profile-row-title">Alert emails</div>
                        <div class="text-muted">{{ $this->followsAlerts() ? 'Gets out of stock alerts and daily summaries for their sites.' : 'Gets no alert or summary emails.' }}</div>
                    </div>
                    <button class="button button-secondary button-small" type="button" wire:click="toggleAlerts">{{ $this->followsAlerts() ? 'Stop' : 'Start' }}</button>
                </div>
            </section>

            <section class="settings-panel" aria-labelledby="profile-signin">
                <h2 class="section-title" id="profile-signin">Sign-in</h2>

                @if ($ldap)
                    <p class="text-muted settings-copy">They sign in with their directory account, so their password and two-factor sign-in are managed there.</p>
                @else
                    <div class="profile-row">
                        <div>
                            <div class="profile-row-title">Password</div>
                            <div class="text-muted">Sends a link to {{ $user->email }} to choose a new password.</div>
                        </div>
                        <button class="button button-secondary button-small" type="button" wire:click="sendPasswordReset" wire:loading.attr="disabled" wire:target="sendPasswordReset">Send reset link</button>
                    </div>

                    @unless ($this->isSelf())
                        <div class="profile-row">
                            <div>
                                <div class="profile-row-title">New password at next sign-in</div>
                                <div class="text-muted">{{ $user->password_change_required ? 'Required. They choose a new one before doing anything else.' : 'Not required.' }}</div>
                            </div>
                            <button class="button button-secondary button-small" type="button" wire:click="togglePasswordChange">{{ $user->password_change_required ? 'Do not require' : 'Require' }}</button>
                        </div>
                    @endunless

                    <div class="profile-row">
                        <div>
                            <div class="profile-row-title">Two-factor sign-in</div>
                            <div class="text-muted">{{ $user->two_factor_confirmed_at ? 'On since '.$user->two_factor_confirmed_at->format('j M Y').'.' : ($user->two_factor_secret ? 'Set up started but not confirmed.' : 'Off.') }}</div>
                        </div>
                        @if ($user->two_factor_secret)
                            <button class="button button-secondary button-small" type="button" wire:click="resetTwoFactor" data-confirm-title="Reset two-factor sign-in?" data-confirm-action="Reset two-factor" data-confirm-tone="danger" wire:confirm="{{ $user->name }} will sign in with their password alone until they set two-factor up again on their Account page. Use this when they have lost their phone or codes.">Reset</button>
                        @endif
                    </div>
                @endif

                <div class="spec profile-spec">
                    <div class="spec-row"><span>Last active</span><span>{{ $this->lastActive() }}</span></div>
                    <div class="spec-row"><span>Account created</span><span>{{ $user->created_at?->format('j M Y') ?? 'Unknown' }}</span></div>
                    @if ($inviter)
                        <div class="spec-row"><span>Invited by</span><span>{{ $inviter->invited_by_name ?? 'Unknown' }}</span></div>
                    @endif
                </div>
            </section>
        </div>

        <section class="section-gap-large" aria-labelledby="profile-activity">
            <div class="section-head">
                <h2 class="section-title" id="profile-activity">Recent activity</h2>
                <span class="text-muted text-small">{{ number_format($this->counts['stock']) }} stock {{ Str::plural('movement', $this->counts['stock']) }} · {{ number_format($this->counts['network']) }} cable and optic {{ Str::plural('change', $this->counts['network']) }}</span>
            </div>
            @if ($this->activity->isEmpty())
                <x-state title="Nothing yet">Stock they check in, check out, move or count shows up here.</x-state>
            @else
                <div class="table-scroll profile-table">
                    <table class="table table-fixed table-numeric">
                        <thead><tr><th class="column-when">When</th><th class="column-move">Move</th><th>Item</th><th class="column-site">Site</th><th class="column-place">Place</th><th class="align-right column-quantity">Qty</th><th>Reference</th></tr></thead>
                        <tbody>
                        @foreach ($this->activity as $row)
                            <tr wire:key="{{ $row['key'] }}" @if ($row['type'] === \App\Enums\MovementType::Reversal) data-kind="reversal" @endif>
                                <td class="text-dim">{{ $row['at']->isToday() ? 'Today '.$row['at']->format('H:i') : $row['at']->format('j M H:i') }}</td>
                                <td><span class="tag {{ $row['type']->tag() }}">{{ $row['type']->label() }}</span></td>
                                <td title="{{ $row['what'] }}">@if ($row['url'])<a class="row-link" href="{{ $row['url'] }}">{{ $row['what'] }}</a>@else{{ $row['what'] }}@endif</td>
                                <td class="text-muted" title="{{ $row['site'] }}">{{ $row['site'] }}</td>
                                <td class="mono place-code" title="{{ $row['where'] }}">{{ $row['where'] }}</td>
                                <td class="align-right">{{ $row['quantity'] }}</td>
                                <td class="text-muted" title="{{ $row['reference'] }}">{{ $row['reference'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @unless ($this->isSelf())
            <section class="edit-danger profile-danger" aria-labelledby="profile-danger">
                <h2 class="edit-danger-title" id="profile-danger">Account</h2>
                <div class="profile-row">
                    <p class="edit-danger-text">{{ $user->isActive() ? 'Deactivating signs them out and stops them signing in. Everything they did stays.' : 'Deactivated. Reactivating lets them sign in again with the same access.' }}</p>
                    <button class="button button-secondary" type="button" wire:click="toggleActive" @if ($user->isActive()) data-confirm-title="Deactivate {{ $user->name }}?" data-confirm-action="Deactivate" data-confirm-tone="danger" wire:confirm="They are signed out and cannot sign in until reactivated." @endif>{{ $user->isActive() ? 'Deactivate' : 'Reactivate' }}</button>
                </div>
                <div class="profile-row">
                    <p class="edit-danger-text">Deleting removes the account for good. Movements, invites and items they created keep their name.</p>
                    <button class="button button-danger" type="button" wire:click="deleteUser" data-confirm-title="Delete {{ $user->name }}?" data-confirm-action="Delete user" data-confirm-tone="danger" wire:confirm="Their account is removed for good and they cannot sign in. Their name stays on everything they did. This cannot be undone.">Delete user</button>
                </div>
            </section>
        @endunless
    </main>

    <x-dialog model="showDetails" title="Edit details">
        <div class="stack users-form">
            <div class="field">
                <label for="profile-name">Name</label>
                <input class="input" id="profile-name" wire:model="details.name" autocomplete="off" @error('details.name') aria-invalid="true" aria-describedby="details-name-error" @enderror>
                <x-field-error for="details.name" />
            </div>
            <div class="field">
                <label for="profile-email">Work email</label>
                <input class="input" id="profile-email" type="email" wire:model="details.email" autocomplete="off" aria-describedby="profile-email-hint @error('details.email') details-email-error @enderror" @error('details.email') aria-invalid="true" @enderror>
                <div class="field-hint" id="profile-email-hint">{{ $ldap ? 'Must match their directory account, or they cannot sign in.' : 'They sign in with this email.' }}</div>
                <x-field-error for="details.email" />
            </div>
        </div>
        <x-slot:actions>
            <button class="button button-secondary" type="button" wire:click="$set('showDetails', false)">Cancel</button>
            <button class="button button-primary" type="button" wire:click="saveDetails">Save details</button>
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
