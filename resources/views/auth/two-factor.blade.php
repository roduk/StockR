@extends('layouts.auth', ['title' => 'Verification code'])

@section('card')
    <a class="button button-ghost button-compact auth-back" href="{{ route('login') }}"><x-icon name="back" />Back</a>

    <div x-data="{ recovery: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }">
        <div x-show="! recovery">
            <h1 class="auth-title">Verification code</h1>
            <p class="auth-lead">Enter the six-digit code from your authenticator app.</p>

            <form method="post" action="{{ route('two-factor.login') }}" x-ref="form" x-data="codeEntry" novalidate>
                @csrf
                <input type="hidden" name="code" :value="code">
                <fieldset class="code-group auth-gap" @paste="pasted($event)">
                    <legend class="visually-hidden">Six-digit code</legend>
                    @for ($i = 0; $i < 6; $i++)
                        <input class="input code-input" data-digit inputmode="numeric" autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}" maxlength="6"
                               aria-label="Digit {{ $i + 1 }}" x-model="digits[{{ $i }}]" @input="typed({{ $i }}, $event)" @keydown.backspace="back({{ $i }}, $event)"
                               @if ($i === 0) autofocus @endif @error('code') aria-invalid="true" @enderror>
                    @endfor
                </fieldset>
                <x-field-error for="code" />
                <button class="button button-primary button-block" type="submit">Verify</button>
            </form>

            <div class="auth-aside" x-data="{ left: 30 - Math.floor(Date.now() / 1000) % 30 }" x-init="setInterval(() => left = 30 - Math.floor(Date.now() / 1000) % 30, 1000)">
                <span>Code changes in 0:<span x-text="String(left).padStart(2, '0')"></span></span>
                <button class="button button-ghost button-small" type="button" @click="recovery = true">Use a recovery code</button>
            </div>
        </div>

        <div x-show="recovery" x-cloak>
            <h1 class="auth-title">Recovery code</h1>
            <p class="auth-lead">Enter one of the recovery codes you saved when you turned on two-factor sign-in. Each code works once.</p>
            <form method="post" action="{{ route('two-factor.login') }}" novalidate>
                @csrf
                <div class="field auth-gap">
                    <label for="recovery-code">Recovery code</label>
                    <input class="input mono" id="recovery-code" name="recovery_code" autocomplete="off" @error('recovery_code') aria-invalid="true" aria-describedby="recovery_code-error" @enderror>
                    <x-field-error for="recovery_code" />
                </div>
                <button class="button button-primary button-block" type="submit">Verify</button>
            </form>
            <div class="auth-aside">
                <span></span>
                <button class="button button-ghost button-small" type="button" @click="recovery = false">Use the six-digit code</button>
            </div>
        </div>
    </div>
@endsection
