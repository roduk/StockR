<!DOCTYPE html>
<html lang="en">
<head>
    @include('partials.head', ['title' => 'Labels'])
</head>
<body>
<main class="labels" id="content">
    <div class="labels-toolbar">
        <a class="button button-secondary" href="{{ url()->previous(route('items.index')) }}"><x-icon name="back" size="small" />Back</a>
        <span class="text-dim text-small">{{ $labels->count() }} {{ Str::plural('label', $labels->count()) }}</span>
        @if ($labels->isNotEmpty())
            <button class="button button-primary push" type="button" onclick="window.print()">Print</button>
        @endif
    </div>

    @if ($labels->isEmpty())
        <div class="labels-sheet">
            <x-state title="Nothing to print">Select items on the items page, or open a shelf on the locations page, then choose Print labels.</x-state>
        </div>
    @else
        <div class="labels-sheet">
            @foreach ($labels as $label)
                <div class="label">
                    <div class="label-code">{{ $label['code'] }}</div>
                    <div class="label-name">{{ $label['name'] }}</div>
                    @isset($label['svg'])
                        <div aria-hidden="true">{!! $label['svg'] !!}</div>
                        <div class="label-digits">{{ $label['digits'] }}</div>
                    @endisset
                </div>
            @endforeach
        </div>
    @endif
</main>
</body>
</html>
