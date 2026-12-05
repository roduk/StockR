@props(['href', 'secondary' => false])
<a href="{{ $href }}" style="display:inline-block;padding:11px 20px;border-radius:8px;border:1px solid {{ $secondary ? '#3d4450' : '#1e90ff' }};color:{{ $secondary ? '#e8ecf2' : '#1e90ff' }};font-size:14px;font-weight:500;text-decoration:none;">{{ $slot }}</a>
