@props(['name', 'size' => null])
@php
    $paths = [
        'dashboard' => '<circle cx="12" cy="13" r="8"/><path d="M12 13l4-3"/>',
        'items' => '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/>',
        'check-in' => '<path d="M12 4v10"/><path d="M8 10l4 4 4-4"/><path d="M4 19h16"/>',
        'check-out' => '<path d="M12 18V8"/><path d="M8 12l4-4 4 4"/><path d="M4 20h16"/>',
        'movements' => '<circle cx="12" cy="12" r="8"/><path d="M12 7v5l3 2"/>',
        'low-stock' => '<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17h.01"/>',
        'locations' => '<path d="M12 21s7-5.5 7-11a7 7 0 10-14 0c0 5.5 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>',
        'users' => '<circle cx="9" cy="9" r="3.5"/><path d="M3 19c0-3 2.7-5 6-5s6 2 6 5"/><path d="M16 6.5a3.5 3.5 0 010 7"/>',
        'search' => '<circle cx="11" cy="11" r="6"/><path d="M15.5 15.5L20 20"/>',
        'chevron' => '<path d="M6 9l6 6 6-6"/>',
        'scan' => '<path d="M4 8V5h3M20 8V5h-3M4 16v3h3M20 16v3h-3"/><path d="M8 8v8M12 8v8M16 8v8"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'filter' => '<path d="M4 6h16M7 12h10M10 18h4"/>',
        'back' => '<path d="M15 5l-7 7 7 7"/>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'info' => '<circle cx="12" cy="12" r="8"/><path d="M12 11v5M12 8h.01"/>',
        'mail' => '<path d="M3 6h18v12H3z"/><path d="M3 7l9 6 9-6"/>',
        'close' => '<path d="M7 7l10 10M17 7L7 17"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'count' => '<path d="M9 5h10M9 12h10M9 19h10"/><path d="M4 5l1 1 2-2M4 12l1 1 2-2M4 19l1 1 2-2"/>',
        'fields' => '<rect x="4" y="4" width="16" height="6" rx="1.5"/><rect x="4" y="14" width="16" height="6" rx="1.5"/><path d="M8 7h5M8 17h3"/>',
        'cable' => '<path d="M7 3v4M11 3v4"/><rect x="5" y="7" width="8" height="5" rx="1"/><path d="M9 12v3a4 4 0 004 4h2a3 3 0 013 3"/>',
        'optic' => '<rect x="3" y="8" width="13" height="8" rx="1.5"/><path d="M16 10h3M16 14h3M7 12h5"/><path d="M19 9v6"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
        // Two arrows passing: stock leaving one place for another.
        'move' => '<path d="M4 8h13"/><path d="M14 5l3 3-3 3"/><path d="M20 16H7"/><path d="M10 13l-3 3 3 3"/>',
        // Two sheets: a copy of an item.
        'copy' => '<rect x="8" y="8" width="12" height="12" rx="1.5"/><path d="M16 8V5.5A1.5 1.5 0 0014.5 4h-9A1.5 1.5 0 004 5.5v9A1.5 1.5 0 005.5 16H8"/>',
        // Sliders: settings an admin adjusts.
        'settings' => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l8-8M16 7l2 2M14 9l2 2"/>',
        'star' => '<path d="M12 4l2.4 5 5.4.6-4 3.7 1.1 5.4L12 16l-4.9 2.7 1.1-5.4-4-3.7 5.4-.6z"/>',
        'flag' => '<path d="M6 21V4"/><path d="M6 4h11l-2 4 2 4H6"/>',
        'bolt' => '<path d="M13 3L5 14h6l-1 7 8-11h-6z"/>',
        'shield' => '<path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/>',
        'wrench' => '<path d="M15 4a4 4 0 00-4.6 5.4L4 15.8 6.2 18l6.4-6.4A4 4 0 0018 7l-2.5 2.5-2-2L16 5z"/>',
        'more' =>'<path d="M6 12h.01M12 12h.01M18 12h.01" style="stroke-width: 3"/>',
    ];
    $sizeClass = match ($size) {
        'small' => 'icon-small',
        'large' => 'icon-large',
        default => null,
    };
@endphp
<svg {{ $attributes->class(['icon', $sizeClass]) }} viewBox="0 0 24 24" aria-hidden="true" focusable="false">{!! $paths[$name] ?? '' !!}</svg>
