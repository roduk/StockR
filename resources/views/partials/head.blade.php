<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="{{ \App\Models\User::themeFor(auth()->user()) === 'dark' ? '#121822' : '#f6f8fb' }}">
<title>{{ isset($title) && $title ? $title.' · StockR' : 'StockR' }}</title>
<link rel="icon" href="{{ asset('stockr-favicon.svg') }}" type="image/svg+xml">
@vite(array_filter(['resources/scss/app.scss', ($auth ?? false) ? 'resources/scss/auth.scss' : null, 'resources/js/app.js']))
@livewireStyles
<meta name="stockr-draft-days" content="{{ \App\Support\Settings::get('draft_days') }}">
@if (config("app.debug"))
<meta name="stockr-debug" content="1">
@endif
@livewireScriptConfig
