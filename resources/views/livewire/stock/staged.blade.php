{{-- The staged lines table, shared by check in and check out. --}}
<div class="section-head">
    <h2 class="section-title">Items</h2>
</div>

@if ($direction === 'in' && $this->staged->count() > 1 && ! $this->site->is_mobile)
    <div class="row staged-all">
        <span class="text-small text-muted">Put every line on</span>
        @include('livewire.stock.place-picker', ['itemId' => 0, 'label' => 'Put every line on', 'current' => null, 'sections' => collect()])
    </div>
@endif

@if ($this->staged->isEmpty())
    <x-state title="No items yet">
        Start by {{ $scanning ? 'scanning an item or searching for it' : 'searching for an item' }}.
    </x-state>
@else
    <div class="table-scroll staged-table" wire:loading.attr="aria-busy" wire:target="commitRun">
        <table class="table table-fixed table-numeric">
            <thead>
            <tr>
                <th class="column-thumb"><span class="visually-hidden">Photo</span></th>
                <th>Item</th>
                <th class="column-location">{{ $direction === 'in' ? 'Location' : 'Take from' }}</th>
                <th class="align-right column-stepper">Qty {{ $direction }}</th>
                <th class="align-right column-now">In Stock</th>
                <th class="align-right column-after">After</th>
                <th class="column-remove"><span class="visually-hidden">Remove</span></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($this->staged as $itemId => $line)
                <tr wire:key="line-{{ $itemId }}">
                    <td><x-thumb :item="$line->item" /></td>
                    <td>
                        <div class="part-name">{{ $line->item->name }}</div>
                        <div class="part-sub">{{ $line->item->sku }}</div>
                    </td>
                    <td class="staged-place">
                        @if ($direction === 'in')
                            @if ($this->site->is_mobile)
                                <span class="text-muted">Loose</span>
                            @else
                                @include('livewire.stock.place-picker', [
                                    'itemId' => $itemId,
                                    'label' => 'Where '.$line->item->name.' goes',
                                    'current' => $line->target,
                                    'sections' => collect([
                                        'Already here' => $line->held->map(fn ($place) => (object) ['token' => $place->token(), 'path' => $place->path(), 'units' => $place->on_hand]),
                                        'Used for '.Str::lower($line->item->type?->name ?? 'this type').' here' => ($this->typePlaces[$line->item->item_type_id] ?? collect())->reject(fn ($option) => $line->held->contains(fn ($place) => $place->token() === $option->token)),
                                    ]),
                                ])
                            @endif
                        @elseif ($line->held->isEmpty())
                            <span class="text-dim">None here</span>
                        @elseif ($line->held->count() === 1)
                            <span class="mono text-muted place-code">{{ $line->held->first()->path() }}</span>
                        @else
                            <label class="visually-hidden" for="source-{{ $itemId }}">Take {{ $line->item->name }} from</label>
                            <select class="input input-compact" id="source-{{ $itemId }}" wire:change="setSource({{ $itemId }}, $event.target.value)">
                                @foreach ($line->held as $place)
                                    <option value="{{ $place->id }}" @selected($line->place?->id === $place->id)>{{ $place->path() }} · {{ $place->on_hand }}</option>
                                @endforeach
                            </select>
                        @endif
                        <x-field-error :for="'places.'.$itemId" />
                    </td>
                    <td>
                        <div class="row row-end">
                            <div class="stepper" @if ($line->after < 0) aria-invalid="true" @endif>
                                <button class="stepper-button" type="button" wire:click="step({{ $itemId }}, -1)" aria-label="One fewer {{ $line->item->name }}">−</button>
                                <input class="stepper-value" type="number" min="0" inputmode="numeric" wire:model.live.debounce.400ms="lines.{{ $itemId }}" aria-label="Quantity {{ $direction }} for {{ $line->item->name }}">
                                <button class="stepper-button" type="button" wire:click="step({{ $itemId }}, 1)" aria-label="One more {{ $line->item->name }}">+</button>
                            </div>
                        </div>
                    </td>
                    <td class="align-right"><span class="in-stock">{{ $line->onHand }}</span></td>
                    <td @class(['align-right', 'in-stock-zero' => $line->after < 0])>{{ $line->after < 0 ? '−'.abs($line->after) : $line->after }}</td>
                    <td class="align-right"><button class="remove-line" type="button" wire:click="removeLine({{ $itemId }})" aria-label="Remove {{ $line->item->name }}"><x-icon name="close" size="small" /></button></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
<x-field-error for="lines" />
