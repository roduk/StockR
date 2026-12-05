@props(['label', 'align' => 'start', 'buttonClass' => 'button button-secondary', 'icon' => null])
<div class="menu" x-data="menu" @keydown.escape.stop="close()" @click.outside="close(false)">
    <button class="{{ $buttonClass }}" type="button" x-ref="trigger" @click="toggle()" :aria-expanded="open" aria-haspopup="menu" {{ $attributes->only(['aria-label']) }}>
        @if ($icon)
            <x-icon :name="$icon" @class(['icon-small' => $icon !== 'more']) />
        @endif
        {{ $label }}
        @if ($icon !== 'more')
            <x-icon name="chevron" size="small" />
        @endif
    </button>
    <div class="menu-panel" data-align="{{ $align }}" role="menu" x-ref="panel" x-show="open" x-cloak
         @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @click="if ($event.target.closest('[role^=menuitem]')) close()">
        {{ $slot }}
    </div>
</div>
