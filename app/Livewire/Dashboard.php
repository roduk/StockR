<?php

namespace App\Livewire;

use App\Livewire\Concerns\UsesWorkingSite;
use App\Models\Movement;
use App\Models\Shelf;
use App\Support\StockQueries;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    use UsesWorkingSite;

    public function render()
    {
        $site = $this->site;
        $levels = $site->stockLevels();

        $attention = StockQueries::lowQuery($site)->get()
            ->sortBy(fn ($level) => [$level->on_hand > 0 ? 1 : 0, $level->low_stock_at ? $level->on_hand / $level->low_stock_at : 0])
            ->values();

        $due = Shelf::whereHas('room', fn ($room) => $room->where('site_id', $site->id))
            ->where(fn ($query) => $query->whereNull('last_counted_at')->orWhere('last_counted_at', '<', now()->subDays($site->count_interval_days)))
            ->count();

        return view('livewire.dashboard', [
            'site' => $site,
            'inStock' => (clone $levels)->where('on_hand', '>', 0)->count(),
            'units' => (int) (clone $levels)->sum('on_hand'),
            'low' => $attention->filter(fn ($level) => $level->on_hand > 0)->count(),
            'out' => $attention->filter(fn ($level) => $level->on_hand <= 0)->count(),
            'due' => $due,
            'attention' => $attention->take(6),
            'recent' => Movement::with('item.photos')->where('site_id', $site->id)->latest('created_at')->latest('id')->limit(8)->get(),
        ]);
    }
}
