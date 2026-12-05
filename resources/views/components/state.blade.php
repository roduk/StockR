@props(['title', 'kind' => 'empty'])
<div {{ $attributes->class(['state', 'state-error' => $kind === 'error']) }} @if ($kind === 'error') role="alert" @else role="status" @endif>
    <div class="state-title">{{ $title }}</div>
    @if ($slot->isNotEmpty())
        <div class="state-text">{{ $slot }}</div>
    @endif
    {{ $action ?? '' }}
</div>
