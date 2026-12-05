@extends('layouts.auth', ['title' => 'Reset your password'])

@section('card')
    <a class="button button-ghost button-compact auth-back" href="{{ route('login') }}"><x-icon name="back" />Back to sign in</a>
    <h1 class="auth-title">Reset your password</h1>
    <p class="auth-lead">We'll email a link that stays valid for {{ config('auth.passwords.users.expire') }} minutes.</p>

    <form method="post" action="{{ route('password.email') }}" novalidate x-data="{ wait: {{ session('status') ? 60 : 0 }} }" x-init="if (wait) { const timer = setInterval(() => { wait--; if (wait <= 0) clearInterval(timer) }, 1000) }">
        @csrf
        <div class="field auth-gap">
            <label for="work-email">Work email</label>
            <input class="input" id="work-email" type="email" name="email" value="{{ old('email', session('sent_to')) }}" autocomplete="email" required autofocus
                   @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            <x-field-error for="email" />
        </div>
        <button class="button button-primary button-block auth-gap-large" type="submit" :disabled="wait > 0">
            <span x-show="wait <= 0">{{ session('status') ? 'Resend reset link' : 'Send reset link' }}</span>
            <span x-show="wait > 0" x-cloak x-text="'Resend in 0:' + String(wait).padStart(2, '0')"></span>
        </button>

        @if (session('status'))
            <div class="auth-notice" role="status">
                <x-icon name="mail" />
                <div>
                    <div class="auth-notice-title">Check your inbox</div>
                    <div class="auth-notice-text">
                        If {{ old('email', session('sent_to')) ?: 'that address' }} has an account, the link is on its way.
                        <span x-show="wait > 0">Nothing yet? Resend in <span x-text="'0:' + String(wait).padStart(2, '0')"></span>.</span>
                        <span x-show="wait <= 0" x-cloak>Nothing yet? You can resend it now.</span>
                    </div>
                </div>
            </div>
        @endif
    </form>
@endsection
