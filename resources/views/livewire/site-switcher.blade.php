<div>
    @if ($sites->count() > 1)
        <x-menu :label="$current?->name ?? 'Choose a site'" icon="locations" align="end" aria-label="Working site: {{ $current?->name }}. Change site">
            <div class="menu-heading">Selected site</div>
            @foreach ($sites as $site)
                <button class="menu-item" type="button" role="menuitemradio" aria-checked="{{ $site->is($current) ? 'true' : 'false' }}" wire:click="switchTo({{ $site->id }})">
                    {{ $site->name }}
                </button>
            @endforeach
        </x-menu>
    @elseif ($current)
        <span class="site-label"><x-icon name="locations" size="small" /><span class="visually-hidden">Working site: </span>{{ $current->name }}</span>
    @endif
</div>
