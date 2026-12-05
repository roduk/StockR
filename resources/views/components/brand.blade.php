@props(['size' => 20, 'href' => null])
@php($tag = $href ? 'a' : 'span')
<{{ $tag }} {{ $attributes->class('brand') }} @if ($href) href="{{ $href }}" @endif>
    <svg class="brand-mark" viewBox="0 0 64 64" width="{{ $size }}" height="{{ $size }}" aria-hidden="true">
        <g fill="none" stroke-linecap="round" stroke-linejoin="round">
            <g stroke="#AEB7C6" stroke-width="3.6">
                <path d="M14.6 19.3 29.4 11.5Q32 10.1 34.6 11.5L49.4 19.3Q52 20.7 52 23.4V40.6Q52 43.3 49.4 44.7L34.6 52.5Q32 53.9 29.4 52.5L14.6 44.7Q12 43.3 12 40.6V23.4Q12 20.7 14.6 19.3Z"/>
                <path d="M12.9 21.7 32 31.7 51.1 21.7M32 31.7V52"/>
            </g>
            <path d="M16.8 30.2 27.8 35.9M16.8 37.6 27.8 43.3" stroke="#1E90FF" stroke-width="3.06"/>
        </g>
    </svg>StockR
</{{ $tag }}>
