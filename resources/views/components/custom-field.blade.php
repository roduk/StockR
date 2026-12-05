{{-- One custom field input, as configured in the field library and the type's field list. --}}
@props(['entry', 'prefix' => 'fields'])
@php
    $field = $entry->field;
    $id = 'cf-'.$field->id;
    $model = ($prefix ?? 'fields').'.'.$field->id;
    $hint = $entry->hint();
    $placeholder = $hint && $field->hint_display === 'placeholder' ? $hint : null;
    $describedBy = trim(($hint && $field->hint_display !== 'placeholder' ? $id.'-hint ' : '').($errors->has($model) ? str_replace('.', '-', $model).'-error' : ''));
    $type = $field->type;
@endphp
<div class="field custom-field" wire:key="field-{{ $entry->id }}" @if ($field->hint_display === 'hover' && $hint) x-data="{ hint: false }" @endif>
    <div class="custom-field-label">
        @if (in_array($type, [\App\Enums\FieldType::Checkbox, \App\Enums\FieldType::Multiple], true) || ($type === \App\Enums\FieldType::Single && $field->display === 'radio'))
            <span class="field-label" id="{{ $id }}-label">{{ $entry->label() }}@if ($entry->mandatory) <span class="required-mark">required</span>@endif</span>
        @else
            <label for="{{ $id }}">{{ $entry->label() }}@if ($entry->mandatory) <span class="required-mark">required</span>@endif</label>
        @endif
        @if ($hint && $field->hint_display === 'hover')
            <button class="hint-toggle" type="button" @click="hint = ! hint" :aria-expanded="hint" aria-controls="{{ $id }}-hint" aria-label="Hint for {{ $entry->label() }}">?</button>
        @endif
    </div>
    @if ($hint && $field->hint_display === 'below')
        <div class="field-hint custom-field-hint" id="{{ $id }}-hint">{{ $hint }}</div>
    @elseif ($hint && $field->hint_display === 'hover')
        <div class="field-hint custom-field-hint" id="{{ $id }}-hint" x-show="hint" x-cloak>{{ $hint }}</div>
    @endif

    @switch($type)
        @case(\App\Enums\FieldType::Memo)
            <textarea class="input" id="{{ $id }}" wire:model="{{ $model }}" placeholder="{{ $placeholder }}" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif @error($model) aria-invalid="true" @enderror></textarea>
            @break
        @case(\App\Enums\FieldType::Single)
            @if ($field->display === 'radio')
                <div class="radio-list custom-field-radios" role="radiogroup" aria-labelledby="{{ $id }}-label">
                    @foreach ($field->options ?? [] as $option)
                        <label class="radio"><input type="radio" value="{{ $option }}" wire:model.live="{{ $model }}"><span class="radio-dot"></span>{{ $option }}</label>
                    @endforeach
                </div>
            @else
                <select class="input" id="{{ $id }}" wire:model.live="{{ $model }}" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif @error($model) aria-invalid="true" @enderror>
                    <option value="">{{ $placeholder ?? 'Choose' }}</option>
                    @foreach ($field->options ?? [] as $option)
                        <option value="{{ $option }}">{{ $option }}</option>
                    @endforeach
                </select>
            @endif
            @break
        @case(\App\Enums\FieldType::Multiple)
            <div class="radio-list custom-field-radios" role="group" aria-labelledby="{{ $id }}-label">
                @foreach ($field->options ?? [] as $option)
                    <label class="radio"><input type="checkbox" value="{{ $option }}" wire:model.live="{{ $model }}"><span class="radio-dot rules-box"></span>{{ $option }}</label>
                @endforeach
            </div>
            @break
        @case(\App\Enums\FieldType::Checkbox)
            <label class="radio"><input type="checkbox" wire:model.live="{{ $model }}" aria-labelledby="{{ $id }}-label"><span class="radio-dot rules-box"></span>Yes</label>
            @break
        @case(\App\Enums\FieldType::Date)
            <input class="input" id="{{ $id }}" type="date" wire:model="{{ $model }}" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif @error($model) aria-invalid="true" @enderror>
            @break
        @case(\App\Enums\FieldType::Time)
            <input class="input" id="{{ $id }}" type="time" wire:model="{{ $model }}" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif @error($model) aria-invalid="true" @enderror>
            @break
        @default
            <input @class(["input", "mono" => $field->input_type === "alphanumeric"]) id="{{ $id }}" wire:model.live.debounce.400ms="{{ $model }}" placeholder="{{ $placeholder }}"
                   @if (in_array($field->input_type, ['integer', 'decimal', 'money'], true)) inputmode="{{ $field->input_type === 'integer' ? 'numeric' : 'decimal' }}" @endif
                   @if ($field->input_type === 'url') type="url" @endif
                   @if ($field->max_length) maxlength="{{ $field->max_length }}" @endif
                   @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif @error($model) aria-invalid="true" @enderror>
    @endswitch
    <x-field-error :for="$model" />
</div>
