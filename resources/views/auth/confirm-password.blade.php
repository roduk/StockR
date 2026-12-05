@extends('layouts.auth', ['title' => 'Confirm your password'])

@section('card')
    <a class="button button-ghost button-compact auth-back" href="{{ url()->previous(route('account')) }}"><x-icon name="back" />Back</a>
    <h1 class="auth-title">Confirm your password</h1>
    <p class="auth-lead">Changing sign-in security needs your password again.</p>

    <form method="post" action="{{ route('password.confirm.store') }}" novalidate>
        @csrf
        <div class="field auth-gap">
            <label for="password">Password</label>
            <input class="input" id="password" type="password" name="password" autocomplete="current-password" required autofocus
                   @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
            <x-field-error for="password" />
        </div>
        <button class="button button-primary button-block" type="submit">Confirm</button>
    </form>
@endsection
