{{-- Opens the camera scanner; what it reads goes into this page's scan box. --}}
@barcodes
    <button {{ $attributes->class(['button', 'button-secondary']) }} type="button" x-data @click="$dispatch('open-scan')"><x-icon name="scan" size="small" />{{ $slot->isEmpty() ? 'Camera' : $slot }}</button>
@endbarcodes
