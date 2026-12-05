@props(['item', 'size' => 40])
@php($photo = $item->relationLoaded('photos') ? $item->photos->first() : null)
<span {{ $attributes->class(['thumb', 'thumb-small' => $size < 34]) }} style="--size: {{ $size }}px" @if ($photo) role="img" aria-label="{{ $item->name }}" @else aria-hidden="true" @endif>
    @if ($photo)
        <img src="{{ $photo->url() }}" alt="" loading="lazy">
    @elseif ($size < 34)
        {{ $item->thumbLines()[0] }}
    @else
        {!! collect($item->thumbLines())->map(fn ($line) => e($line))->join('<br>') !!}
    @endif
</span>
