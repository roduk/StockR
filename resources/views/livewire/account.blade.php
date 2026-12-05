<div class="page-root">
    <x-topbar.standard />

    <main class="app-body app-body-roomy" id="content">
        <div class="page-head">
            <div>
                <h1>Your account</h1>
                <div class="page-meta">{{ $user->email }} · {{ $user->role->label() }} · {{ $user->all_sites ? 'all sites' : $user->sites()->pluck('name')->join(', ') }}</div>
            </div>
            <div class="page-actions">
                <button class="button button-secondary" type="button" @click="clearDrafts()" wire:click="signOut">Sign out</button>
            </div>
        </div>

        @if ($user->password_change_required)
            <div class="callout callout-warn section-gap" role="alert">
                <x-icon name="info" />
                <div>
                    <div class="callout-title">Choose your own password to continue</div>
                    <div class="callout-text">This account was set up with a generated password. Change it below; the rest of StockR opens once you have.</div>
                </div>
            </div>
        @endif

        <div class="account-grid">
            <section class="account-panel" aria-labelledby="profile-title">
                <h2 class="section-title" id="profile-title">Profile</h2>
                <form class="stack account-form" wire:submit="saveProfile">
                    <div class="field">
                        <label for="account-name">Name</label>
                        @if (\App\Auth\AuthMode::ldap())
                            <input class="input" id="account-name" value="{{ $user->name }}" readonly aria-describedby="name-hint">
                            <div class="field-hint" id="name-hint">From the directory, updated each time you sign in.</div>
                        @else
                            <input class="input" id="account-name" wire:model="name" autocomplete="name" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                            <x-field-error for="name" />
                        @endif
                    </div>
                    <label class="radio"><input type="checkbox" wire:model="followsAlerts"><span class="radio-dot rules-box"></span>Email me stock alerts and the daily digest for my sites</label>
                    <div class="row">
                        <button class="button button-primary" type="submit">Save profile</button>
                        <x-key-hint />
                    </div>
                </form>
            </section>

            <section class="account-panel" aria-labelledby="password-title">
                <h2 class="section-title" id="password-title">Password</h2>
                @if (\App\Auth\AuthMode::ldap())
                    <p class="text-muted account-copy">Your password belongs to the directory. Change it there, the way you change your computer password; StockR picks it up the next time you sign in.</p>
                @else
                <form class="stack account-form" wire:submit="savePassword" x-data="passwordStrength">
                    <div class="field">
                        <label for="current-password">Current password</label>
                        <input class="input" id="current-password" type="password" wire:model="currentPassword" autocomplete="current-password" @error('currentPassword') aria-invalid="true" aria-describedby="currentPassword-error" @enderror>
                        <x-field-error for="currentPassword" />
                    </div>
                    <div class="field">
                        <label for="new-password">New password</label>
                        <input class="input" id="new-password" type="password" wire:model="password" x-model="password" autocomplete="new-password" aria-describedby="account-strength" @error('password') aria-invalid="true" @enderror>
                        <x-field-error for="password" />
                    </div>
                    <div class="strength account-strength" aria-hidden="true"><template x-for="bar in 4"><span :data-on="bar <= score"></span></template></div>
                    <div class="strength-label" id="account-strength" x-text="label" aria-live="polite"></div>
                    <div class="field">
                        <label for="confirm-password">Type it again</label>
                        <input class="input" id="confirm-password" type="password" wire:model="passwordConfirmation" autocomplete="new-password">
                    </div>
                    <div class="row">
                        <button class="button button-primary" type="submit">Change password</button>
                        <x-key-hint />
                    </div>
                </form>
                @endif
            </section>

            <section class="account-panel" aria-labelledby="twofactor-title">
                <h2 class="section-title" id="twofactor-title">Two-factor sign-in</h2>

                @if ($user->hasEnabledTwoFactorAuthentication())
                    <p class="text-muted account-copy">On. Signing in asks for a six-digit code from your authenticator app.</p>
                    @if ($showRecovery)
                        <div class="panel account-codes">
                            <div class="text-small">Save these recovery codes somewhere safe. Each one signs you in once if you lose your phone.</div>
                            <div class="mono account-code-list">
                                @foreach ($user->recoveryCodes() as $recovery)
                                    <span>{{ $recovery }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    <div class="row row-wrap">
                        <button class="button button-secondary" type="button" wire:click="newRecoveryCodes">New recovery codes</button>
                        <button class="button button-ghost" type="button" wire:click="disableTwoFactor" data-confirm-title="Turn off two-factor sign-in?" data-confirm-action="Turn off two-factor" data-confirm-tone="danger" wire:confirm="Turn off two-factor sign-in? Your account will be protected by your password alone.">Turn off</button>
                    </div>
                @elseif ($user->two_factor_secret)
                    <p class="text-muted account-copy">Scan this with your authenticator app, then enter the code it shows.</p>
                    <div class="account-qr">{!! $user->twoFactorQrCodeSvg() !!}</div>
                    <p class="text-dim text-small">Can't scan? Enter this key: <span class="mono text-body">{{ decrypt($user->two_factor_secret) }}</span></p>
                    <form class="row account-confirm" wire:submit="confirmTwoFactor">
                        <label class="visually-hidden" for="confirm-code">Six-digit code</label>
                        <input class="input mono account-code" id="confirm-code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" wire:model="code" placeholder="123456" @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                        <button class="button button-primary" type="submit">Turn on</button>
                        <button class="button button-ghost" type="button" wire:click="disableTwoFactor">Cancel</button>
                    </form>
                    <x-field-error for="code" />
                @else
                    <p class="text-muted account-copy">Off. Add a code from your phone to every sign-in, so a leaked password alone is not enough.</p>
                    <button class="button button-primary" type="button" wire:click="enableTwoFactor">Set up two-factor sign-in</button>
                @endif
            </section>

            <section class="account-panel" aria-labelledby="appearance-title">
                <h2 class="section-title" id="appearance-title">Appearance</h2>
                <fieldset class="segment account-theme">
                    <legend class="visually-hidden">Theme</legend>
                    @foreach (\App\Models\User::THEMES as $value => $label)
                        <label class="segment-option"><input type="radio" name="theme" value="{{ $value }}" wire:model.live="theme">{{ $label }}</label>
                    @endforeach
                </fieldset>
            </section>
        </div>
    </main>
</div>
