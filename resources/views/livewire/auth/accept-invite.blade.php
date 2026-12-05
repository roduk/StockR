<div>
    <x-brand class="auth-brand" :size="21" />

    @if (! $invitation)
        <h1 class="auth-title">This invite no longer works</h1>
        <p class="auth-lead">It may have expired, been used already, or been cancelled. Ask the admin who invited you to send a new one.</p>
        <a class="button button-secondary button-block" href="{{ route('login') }}">Go to sign in</a>
    @else
        @php($sites = $invitation->sites())
        <h1 class="auth-title">Join {{ $invitation->all_sites || $sites->count() !== 1 ? 'StockR' : $sites->first()->name }}</h1>
        <p class="auth-lead">Invited by {{ $invitation->actorShortName() }} · <span class="tag {{ $invitation->role->tag() }}">{{ $invitation->role->label() }}</span></p>

        <form wire:submit="accept" x-data="passwordStrength" novalidate>
            <div class="field">
                <label for="name">Full name</label>
                <input class="input" id="name" wire:model="name" autocomplete="name" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                <x-field-error for="name" />
            </div>
            <div class="field">
                <label for="invite-email">Email</label>
                <input class="input" id="invite-email" value="{{ $invitation->email }}" readonly>
            </div>
            <div class="field">
                <label for="new-password">Create password</label>
                <input class="input" id="new-password" type="password" wire:model="password" x-model="password" autocomplete="new-password" aria-describedby="strength-label" @error('password') aria-invalid="true" @enderror>
                <x-field-error for="password" />
            </div>

            <div class="strength" aria-hidden="true"><template x-for="bar in 4"><span :data-on="bar <= score"></span></template></div>
            <div class="strength-label" id="strength-label" x-text="label" aria-live="polite"></div>

            <button class="button button-primary button-block" type="submit" wire:loading.attr="disabled">Create account</button>
        </form>
    @endif
</div>
