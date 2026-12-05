{{-- "Put it on": where a check-in line goes. $itemId 0 sets every line. --}}
@php
    $pickerId = 'place-'.$itemId;
    $errorKey = 'places.'.$itemId;
@endphp
<div class="menu place-picker" x-data="placePicker(@js($this->tree))" @keydown.escape.stop="close()" @click.outside="close(false)" wire:key="picker-{{ $itemId }}">
    <button class="place-button" type="button" x-ref="trigger" @click="toggle()" :aria-expanded="open" aria-haspopup="dialog" @if (! $current) data-empty="true" @endif @error($errorKey) aria-invalid="true" @enderror
            aria-label="{{ $label }}{{ $current ? ': '.$current->path() : ': no place chosen' }}">
        <span class="place-button-code">{{ $current?->path() ?? 'Choose a place' }}</span>
        <x-icon name="chevron" size="small" />
    </button>
    <div class="menu-panel place-panel" data-align="start" role="dialog" aria-label="{{ $label }}" x-ref="panel" x-show="open" x-cloak
         @click="if ($event.target.closest('[role^=menuitem]')) close()">
        <div class="place-section">
            <label class="eyebrow" for="{{ $pickerId }}-code">{{ $scanning ? 'Scan or type a label' : 'Type a label' }}</label>
            <input class="input mono" id="{{ $pickerId }}-code" placeholder="Like A-04 or B-01-6" autocomplete="off"
                   @keydown.enter.prevent="$wire.placeByCode({{ $itemId }}, $event.target.value); $event.target.value = ''; close()">
        </div>

        @foreach ($sections as $heading => $options)
            @if ($options->isNotEmpty())
                <div class="place-section">
                    <span class="eyebrow">{{ $heading }}</span>
                    @foreach ($options as $option)
                        <button class="place-option" type="button" role="menuitem" wire:click="{{ $itemId ? 'setPlace('.$itemId.', \''.$option->token.'\')' : 'setAllPlaces(\''.$option->token.'\')' }}">
                            <span class="place-option-code">{{ $option->path }}</span><span class="text-dim">{{ number_format($option->units) }}</span>
                        </button>
                    @endforeach
                </div>
            @endif
        @endforeach

        @if (count($this->tree))
            <div class="place-section">
                <span class="eyebrow">Or pick one</span>
                <div class="place-steps">
                    <label class="place-step"><span class="text-tiny text-dim">Room</span>
                        <select class="input" x-model="room" @change="pickRoom()">
                            <option value="">Choose</option>
                            <template x-for="each in tree" :key="each.id"><option :value="each.id" x-text="each.name"></option></template>
                        </select>
                    </label>
                    <label class="place-step"><span class="text-tiny text-dim">Shelf</span>
                        <select class="input" x-model="shelf" @change="pickShelf()" :disabled="! room">
                            <option value="">No shelf</option>
                            <template x-for="each in shelves" :key="each.token"><option :value="each.token" x-text="each.code + (each.holds ? ' · ' + each.holds : '')"></option></template>
                        </select>
                    </label>
                    <label class="place-step"><span class="text-tiny text-dim">Container</span>
                        <select class="input" x-model="container" :disabled="! containers.length">
                            <option value="">None</option>
                            <template x-for="each in containers" :key="each.token"><option :value="each.token" x-text="each.code"></option></template>
                        </select>
                    </label>
                </div>
                <div class="row row-end">
                    <button class="button button-primary button-small" type="button" role="menuitem" :disabled="! chosen"
                            @click="$wire.{{ $itemId ? 'setPlace('.$itemId.', chosen)' : 'setAllPlaces(chosen)' }}" x-text="chosenLabel"></button>
                </div>
            </div>
        @endif
    </div>
</div>
