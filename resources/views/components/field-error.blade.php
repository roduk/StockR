@props(['for'])
@error($for)
    <div class="field-error" id="{{ str_replace('.', '-', $for) }}-error">{{ $message }}</div>
@enderror
