@props(['user' => null, 'initials' => null, 'variant' => 'accent', 'size' => null])
<span {{ $attributes->class(['avatar', 'avatar-neutral' => $variant === 'neutral', 'avatar-invited' => $variant === 'invited']) }} @if ($size) style="--size: {{ $size }}px" @endif aria-hidden="true">{{ $initials ?? $user?->initials() }}</span>
