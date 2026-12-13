@props(['tag'])
<span {{ $attributes->merge(['class' => 'chip']) }} data-colour="{{ $tag->colour }}">@if ($tag->icon)<x-icon :name="$tag->icon" size="small" />@endif{{ $tag->name }}</span>
