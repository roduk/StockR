<!DOCTYPE html>
<html lang="en" data-theme="{{ \App\Models\User::themeFor(auth()->user()) }}">
<head>
    @include('partials.head')
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<div class="app" x-data="{ menu: false, narrow: window.matchMedia('(max-width: 1023.98px)').matches }" @resize.window="narrow = window.matchMedia('(max-width: 1023.98px)').matches" :data-menu="menu ? 'open' : 'closed'" @toggle-menu.window="menu = !menu" @keydown.escape.window="menu = false">
    <aside class="app-sidebar" id="sidebar" aria-label="Main" :inert="narrow && ! menu">
        <x-brand :href="route('dashboard')" />

        <nav class="nav-group" aria-label="Overview">
            <a class="nav-link" wire:navigate.hover href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif><x-icon name="dashboard" />Dashboard</a>
        </nav>

        <nav class="nav-group" aria-labelledby="nav-inventory">
            <div class="nav-label" id="nav-inventory">Inventory</div>
            <a class="nav-link" wire:navigate.hover href="{{ route('items.index') }}" @if (request()->routeIs('items.*')) aria-current="page" @endif><x-icon name="items" />Items</a>
            @can('move-stock')
                <a class="nav-link" wire:navigate.hover href="{{ route('stock.in') }}" @if (request()->routeIs('stock.in')) aria-current="page" @endif><x-icon name="check-in" />Check in</a>
                <a class="nav-link" wire:navigate.hover href="{{ route('stock.out') }}" @if (request()->routeIs('stock.out')) aria-current="page" @endif><x-icon name="check-out" />Check out</a>
            @endcan
            @can('count-stock')
                <a class="nav-link" wire:navigate.hover href="{{ route('stock.check') }}" @if (request()->routeIs('stock.check')) aria-current="page" @endif><x-icon name="count" />Stock check</a>
            @endcan
            <a class="nav-link" wire:navigate.hover href="{{ route('movements.index') }}" @if (request()->routeIs('movements.*')) aria-current="page" @endif><x-icon name="movements" />Movement Log</a>
            <a class="nav-link" wire:navigate.hover href="{{ route('low-stock') }}" @if (request()->routeIs('low-stock')) aria-current="page" @endif>
                <x-icon name="low-stock" />Low stock
                @if ($lowStockCount > 0)
                    <span class="nav-badge"><span class="visually-hidden">, </span>{{ $lowStockCount }}<span class="visually-hidden"> items</span></span>
                @endif
            </a>
        </nav>

        <nav class="nav-group" aria-labelledby="nav-network">
            <div class="nav-label" id="nav-network">Network</div>
            <a class="nav-link" wire:navigate.hover href="{{ route('network.cables') }}" @if (request()->routeIs('network.cables*')) aria-current="page" @endif><x-icon name="cable" />Cables</a>
            <a class="nav-link" wire:navigate.hover href="{{ route('network.optics') }}" @if (request()->routeIs('network.optics*')) aria-current="page" @endif><x-icon name="optic" />Optics</a>
        </nav>

        @can('configure')
            <nav class="nav-group" aria-labelledby="nav-setup">
                <div class="nav-label" id="nav-setup">Setup</div>
                <a class="nav-link" wire:navigate.hover href="{{ route('setup.types') }}" @if (request()->routeIs('setup.*')) aria-current="page" @endif><x-icon name="fields" />Types and fields</a>
            </nav>
        @endcan

        @can('manage')
            <nav class="nav-group" aria-labelledby="nav-admin">
                <div class="nav-label" id="nav-admin">Admin</div>
                <a class="nav-link" wire:navigate.hover href="{{ route('locations') }}" @if (request()->routeIs('locations')) aria-current="page" @endif><x-icon name="locations" />Locations</a>
                <a class="nav-link" wire:navigate.hover href="{{ route('users') }}" @if (request()->routeIs('users', 'users.*')) aria-current="page" @endif><x-icon name="users" />Users</a>
                <a class="nav-link" wire:navigate.hover href="{{ route('settings') }}" @if (request()->routeIs('settings')) aria-current="page" @endif><x-icon name="settings" />Settings</a>
                <a class="nav-link" wire:navigate.hover href="{{ route('api-keys') }}" @if (request()->routeIs('api-keys')) aria-current="page" @endif><x-icon name="key" />API keys</a>
            </nav>
        @endcan

        <a class="user-chip" wire:navigate.hover href="{{ route('account') }}" @if (request()->routeIs('account')) aria-current="page" @endif>
            <x-avatar :user="auth()->user()" :size="26" />
            <div>
                <div class="user-chip-name">{{ auth()->user()->name }}</div>
                <div class="user-chip-role">{{ auth()->user()->role->label() }}@if ($currentSite) · {{ \Illuminate\Support\Str::before($currentSite->name, ' ') }}@endif</div>
            </div>
        </a>
    </aside>
    <div class="app-scrim" @click="menu = false"></div>

    <div class="app-main" id="main" tabindex="-1">
        {{ $slot }}
    </div>
</div>
@barcodes
    <livewire:scan-overlay />
@endbarcodes
@include('partials.toasts')
</body>
</html>
