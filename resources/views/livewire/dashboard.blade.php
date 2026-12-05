<div class="page-root">
    <x-topbar.standard />

    <main class="app-body app-body-roomy" id="content">
        <div class="page-head">
            <div>
                <h1>{{ $site->name }}</h1>
                <div class="page-meta">{{ now()->format('l, j F') }}</div>
            </div>
            <div class="page-actions">
                @can('move-stock')
                    <a class="button button-secondary" href="{{ route('stock.in') }}"><x-icon name="check-in" size="small" />Check in</a>
                    <a class="button button-secondary" href="{{ route('stock.out') }}"><x-icon name="check-out" size="small" />Check out</a>
                @endcan
                @can('edit-items')
                    <a class="button button-primary" href="{{ route('items.create') }}"><x-icon name="plus" size="small" />New item</a>
                @endcan
            </div>
        </div>

        <div class="stat-grid dashboard-stats">
            <a class="card stat-link" href="{{ route('items.index', ['view' => 'in-stock']) }}">
                <span class="card-kicker">In stock</span>
                <span class="stat-value">{{ number_format($inStock) }}</span>
                <span class="card-meta">{{ Str::plural('item', $inStock) }} · {{ number_format($units) }} units</span>
            </a>
            <a class="card stat-link" href="{{ route('items.index', ['view' => 'low']) }}">
                <span class="card-kicker">Low stock</span>
                <span @class(['stat-value', 'in-stock-low' => $low > 0])>{{ $low }}</span>
                <span class="card-meta">at or below their low stock level</span>
            </a>
            <a class="card stat-link" href="{{ route('items.index', ['view' => 'out']) }}">
                <span class="card-kicker">Out of stock</span>
                <span @class(['stat-value', 'in-stock-zero' => $out > 0])>{{ $out }}</span>
                <span class="card-meta">{{ Str::plural('item', $out) }} with none left</span>
            </a>
            @can('count-stock')
                <a class="card stat-link" href="{{ route('stock.check') }}">
            @else
                <div class="card">
            @endcan
                <span class="card-kicker">Stock checks due</span>
                <span @class(['stat-value', 'in-stock-low' => $due > 0])>{{ $due }}</span>
                <span class="card-meta">{{ Str::plural('shelf', $due) }} not checked for {{ $site->count_interval_days }} days</span>
            @can('count-stock')
                </a>
            @else
                </div>
            @endcan
        </div>

        <div class="dashboard-columns">
            <section aria-labelledby="attention-title">
                <div class="section-head">
                    <h2 class="section-title" id="attention-title">Needs attention</h2>
                    <a href="{{ route('low-stock') }}">All low stock</a>
                </div>
                @if ($attention->isEmpty())
                    <x-state title="Nothing is low">Items appear here when they drop to their low stock level or run out.</x-state>
                @else
                    <div class="stack">
                        @foreach ($attention as $level)
                            <a class="card attention-card" href="{{ route('items.show', $level->item) }}" wire:key="attention-{{ $level->id }}">
                                <x-thumb :item="$level->item" :size="34" />
                                <span class="grow">
                                    <span class="attention-name">{{ $level->item->name }}</span>
                                    <span class="text-dim text-tiny">{{ $level->code() }}{{ $level->low_stock_at ? ' · low at '.$level->low_stock_at : '' }}</span>
                                </span>
                                <span class="attention-figure">
                                    <span class="{{ $level->figureClass() }}">{{ $level->on_hand }}</span>
                                    <span class="tag {{ $level->statusTag() }}">{{ $level->statusLabel() }}</span>
                                </span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>

            <section aria-labelledby="recent-title">
                <div class="section-head">
                    <h2 class="section-title" id="recent-title">Recent movements</h2>
                    <a href="{{ route('movements.index') }}">Movement Log</a>
                </div>
                @if ($recent->isEmpty())
                    <x-state title="Nothing has moved at {{ $site->name }} yet">Each check in, check out and stock check appears here with who did it.</x-state>
                @else
                    <div class="table-scroll recent-table">
                        <table class="table table-numeric">
                            <thead><tr><th>Item</th><th>Move</th><th class="align-right">Qty</th><th>By</th><th class="align-right">When</th></tr></thead>
                            <tbody>
                            @foreach ($recent as $movement)
                                <tr wire:key="recent-{{ $movement->id }}">
                                    <td><a class="cell-part row-link" href="{{ route('items.show', $movement->item) }}"><x-thumb :item="$movement->item" :size="26" /><span class="part-name">{{ $movement->item->name }}</span></a></td>
                                    <td><span class="tag {{ $movement->type->tag() }}">{{ $movement->type->label() }}</span></td>
                                    <td class="align-right">{{ $movement->displayQuantity() }}</td>
                                    <td class="text-muted">{{ $movement->actorShortName() }}</td>
                                    <td class="align-right text-dim">{{ $movement->created_at->isToday() ? $movement->created_at->format('H:i') : $movement->created_at->format('j M') }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </main>
</div>
