@extends('layouts.auth', ['title' => 'Choose a new password'])

@section('card')
    <x-brand class="auth-brand" :size="21" />
    <h1 class="auth-title">Choose a new password</h1>
    <p class="auth-lead">For {{ $request->email }}. At least 8 characters.</p>

    <form method="post" action="{{ route('password.update') }}" novalidate x-data="passwordStrength">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <input type="hidden" name="email" value="{{ old('email', $request->email) }}">
        <x-field-error for="email" />

        <div class="field">
            <label for="new-password">New password</label>
            <input class="input" id="new-password" type="password" name="password" autocomplete="new-password" required x-model="password"
                   aria-describedby="strength-label @error('password') password-error @enderror" @error('password') aria-invalid="true" @enderror>
            <x-field-error for="password" />
        </div>
        <div class="strength" aria-hidden="true">
            <template x-for="bar in 4"><span :data-on="bar <= score"></span></template>
        </div>
        <div class="strength-label" id="strength-label" x-text="label" aria-live="polite"></div>

        <div class="field auth-gap">
            <label for="confirm-password">Type it again</label>
            <input class="input" id="confirm-password" type="password" name="password_confirmation" autocomplete="new-password" required>
        </div>

        <button class="button button-primary button-block" type="submit">Save password and sign in</button>
    </form>
@endsection
