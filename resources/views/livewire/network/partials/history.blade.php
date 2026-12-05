{{-- Recent cable or optic changes at this site, with undo for stock managers. --}}
<section class="network-history" aria-labelledby="history-title">
    <div class="section-head">
        <h2 class="section-title" id="history-title">Recent changes</h2>
    </div>
    <x-field-error for="movement" />
    @if ($history->isEmpty())
        <x-state title="No changes yet">Every add, remove and stock check is listed here with who made it and when.</x-state>
    @else
        <div class="table-scroll">
            <table class="table table-fixed table-numeric network-history-table">
                <thead><tr><th class="column-when">When</th><th class="column-move">Change</th><th>{{ $category === \App\Enums\NetworkCategory::Cable ? 'Cable' : 'Optic' }}</th><th class="column-code">Shelf</th><th class="align-right column-change">Count</th><th>Reference</th><th class="column-user">By</th><th class="column-actions"><span class="visually-hidden">Undo</span></th></tr></thead>
                <tbody>
                @foreach ($history as $movement)
                    <tr wire:key="change-{{ $movement->id }}" @if ($movement->type === \App\Enums\MovementType::Reversal) data-kind="reversal" @endif>
                        <td class="text-dim">{{ $movement->created_at->isToday() ? $movement->created_at->format('H:i') : $movement->created_at->format('j M H:i') }}</td>
                        <td><span class="tag {{ $movement->type->tag() }}">{{ $movement->quantity < 0 && $movement->type === \App\Enums\MovementType::Move ? 'Moved off' : ($movement->type === \App\Enums\MovementType::Move ? 'Moved on' : $movement->type->label()) }}</span></td>
                        <td title="{{ $movement->part->label() }}">{{ $movement->part->label() }}@if ($movement->serial) <span class="mono text-muted">{{ $movement->serial }}</span>@endif</td>
                        <td class="mono place-code" title="{{ $movement->shelf_label }}">{{ $movement->shelf_label }}</td>
                        <td class="align-right"><span class="text-dim">{{ $movement->before() }} → </span>{{ $movement->on_hand_after }}</td>
                        <td class="text-muted" title="{{ $movement->fieldEntries->map->summary()->join(' · ') }}">{{ collect([$movement->reference, $movement->note])->merge($movement->fieldEntries->map(fn ($entry) => $entry->field->present($entry->value)))->filter()->join(' · ') }}</td>
                        <td>{{ $movement->actorShortName() }}</td>
                        <td class="cell-actions">
                            @can('undo')
                                @if ($movement->isReversible())
                                    <button class="button button-quiet button-small" type="button" wire:click="undo({{ $movement->id }})" data-confirm-title="Undo this change?" data-confirm-action="Undo" wire:confirm="Undo this change to {{ $movement->part->label() }}{{ $movement->serial ? ' '.$movement->serial : '' }} on {{ $movement->shelf_label }}?">Undo</button>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
