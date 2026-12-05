@props(['what' => 'work'])
{{-- Shown inside a draft() Alpine scope when unsaved work was brought back. --}}
<div {{ $attributes->class(['draft-note']) }} x-show="restoredAt" x-cloak role="status">
    <x-icon name="info" size="small" />
    <div>
        <span>Resuming the {{ $what }} you didn't save, from <span x-text="restoredAt ? ago(restoredAt) : ''"></span>.</span>
        <button class="button button-quiet button-small" type="button" @click="$confirm({ title: @js('Discard the '.$what.'?'), message: 'What you typed is removed from this browser.', action: 'Discard', tone: 'danger' }).then((yes) => yes && discard())">Discard it</button>
    </div>
</div>
