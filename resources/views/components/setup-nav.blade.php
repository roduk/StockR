<nav class="subnav" aria-label="Setup">
    <a class="subnav-link" wire:navigate.hover href="{{ route('setup.types') }}" @if (request()->routeIs('setup.types')) aria-current="page" @endif>Item types</a>
    <a class="subnav-link" wire:navigate.hover href="{{ route('setup.fields') }}" @if (request()->routeIs('setup.fields')) aria-current="page" @endif>Custom fields</a>
    <a class="subnav-link" wire:navigate.hover href="{{ route('setup.groups') }}" @if (request()->routeIs('setup.groups')) aria-current="page" @endif>Field groups</a>
    <a class="subnav-link" wire:navigate.hover href="{{ route('setup.manufacturers') }}" @if (request()->routeIs('setup.manufacturers')) aria-current="page" @endif>Manufacturers</a>
    <a class="subnav-link" wire:navigate.hover href="{{ route('setup.network') }}" @if (request()->routeIs('setup.network')) aria-current="page" @endif>Cable and optic lists</a>
</nav>
