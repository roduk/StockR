<!DOCTYPE html>
<html lang="en" data-theme="{{ \App\Models\User::themeFor(auth()->user()) }}">
<head>
    @include('partials.head', ['title' => $title ?? null, 'auth' => true])
</head>
<body class="auth">
<main class="auth-card" id="content">
    {{ $slot ?? '' }}
    @yield('card')
</main>
</body>
</html>
