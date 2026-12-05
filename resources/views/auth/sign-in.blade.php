@extends('layouts.auth', ['title' => 'Sign in'])

@section('card')
    <x-brand class="auth-brand" :size="21" />
    <h1 class="auth-title">Sign in</h1>
    <p class="auth-lead">{{ \App\Auth\AuthMode::ldap() ? 'Use your directory account, the one you sign in to your computer with.' : 'Use your work account.' }}</p>

    @if (session('status'))
        <div class="flash" role="status"><x-icon name="check" size="small" />{{ session('status') }}</div>
    @endif

    <form method="post" action="{{ route('login') }}" novalidate>
        @csrf
        <div class="field">
            <label for="email">{{ \App\Auth\AuthMode::ldap() ? 'Username or email' : 'Email' }}</label>
            <input class="input" id="email" type="{{ \App\Auth\AuthMode::ldap() ? 'text' : 'email' }}" name="email" autocapitalize="none" value="{{ old('email') }}" autocomplete="username" required autofocus
                   @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            <x-field-error for="email" />
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input class="input" id="password" type="password" name="password" autocomplete="current-password" required
                   @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
            <x-field-error for="password" />
        </div>

        @if (\App\Auth\AuthMode::local())
            <div class="auth-links">
                <a href="{{ route('password.request') }}">Forgot password?</a>
            </div>
        @endif

        <button class="button button-primary button-block" type="submit">Continue</button>
    </form>
    <p class="auth-foot">{{ \App\Auth\AuthMode::ldap() ? 'Signed in but no StockR account? Ask an admin for an invite.' : 'No account? Ask an admin for an invite.' }}</p>
@endsection
