<header {{ $attributes->class('app-topbar') }}>
    <button class="button button-secondary menu-toggle" type="button" @click="menu = !menu" :aria-expanded="menu" aria-controls="sidebar">
        <x-icon name="menu" size="small" />Menu
    </button>
    {{ $slot }}
</header>
