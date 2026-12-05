@props(['model', 'title', 'lead' => null, 'wide' => false])
<dialog x-data="dialog('{{ $model }}')" @class(['dialog', 'dialog-wide' => $wide]) aria-labelledby="{{ $model }}-title" wire:ignore.self>
    <div class="dialog-header">
        <div class="grow">
            <h2 class="dialog-title" id="{{ $model }}-title">{{ $title }}</h2>
            @if ($lead)
                <p class="dialog-lead">{{ $lead }}</p>
            @endif
        </div>
        <button class="button button-quiet button-icon" type="button" wire:click="$set('{{ $model }}', false)" aria-label="Close">
            <x-icon name="close" />
        </button>
    </div>
    <div class="dialog-body">
        {{ $slot }}
    </div>
    @isset($actions)
        <div class="dialog-actions">
            @if (str_contains($actions, 'button-primary'))
                <x-key-hint />
            @endif
            {{ $actions }}
        </div>
    @endisset
</dialog>
