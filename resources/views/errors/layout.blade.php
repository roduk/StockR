<!DOCTYPE html>
<html lang="en" data-theme="{{ \App\Models\User::themeFor(auth()->user()) }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="auth">
<main class="auth-card" id="content">
    <x-brand class="auth-brand" :size="21" :href="url('/')" />
    <p class="eyebrow error-code">Error {{ $code }}</p>
    <h1 class="auth-title">{{ $title }}</h1>
    <p class="auth-lead">{{ $lead }}</p>
    <div class="row row-wrap">
        <a class="button button-primary" href="{{ url('/') }}">Back to the dashboard</a>
        @if ($code === 419)
            <a class="button button-secondary" href="{{ url()->previous() }}">Go back and retry</a>
        @endif
    </div>
</main>
</body>
</html>
