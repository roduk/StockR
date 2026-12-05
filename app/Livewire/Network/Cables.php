<?php

namespace App\Livewire\Network;

use App\Enums\NetworkCategory;
use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\UsesWorkingSite;
use App\Livewire\Network\Concerns\EditsNetworkParts;
use App\Livewire\Network\Concerns\MovesCables;
use App\Livewire\Network\Concerns\NetworkScreen;
use App\Models\NetworkPart;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Cables at this site by kind: totals, what needs attention, and where they are. Each kind opens its own page. */
#[Layout('layouts.app')]
#[Title('Cables')]
class Cables extends Component
{
    use EditsNetworkParts, MovesCables, NetworkScreen, ReportsFailures, Toasts, UsesWorkingSite;

    public function category(): NetworkCategory
    {
        return NetworkCategory::Cable;
    }

    #[Computed]
    public function parts(): Collection
    {
        return $this->partsWithStock();
    }

    /** One row per cable kind that has lines. */
    #[Computed]
    public function kindRows(): Collection
    {
        return $this->parts->groupBy('kind_id')->map(function (Collection $lines) {
            $kind = $lines->first()->kind;

            return (object) [
                'kind' => $kind,
                'slug' => Str::slug($kind->name),
                'lines' => $lines->count(),
                'here' => $lines->sum('siteTotal'),
                'other' => $lines->sum('otherTotal'),
                'low' => $lines->filter(fn ($part) => $part->siteTotal > 0 && $part->siteTotal <= $part->low_stock_at)->count(),
                'out' => $lines->filter(fn ($part) => $part->siteTotal <= 0)->count(),
                'where' => $this->whereHere($lines->flatMap->hereStocks),
            ];
        })->sortBy(fn ($row) => $row->kind->name, SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    protected function partChanged(?NetworkPart $part, string $message): mixed
    {
        if ($part) {
            return $this->redirectRoute('network.cables.kind', ['kind' => Str::slug($part->kind->name)], navigate: true);
        }

        $this->toast($message);
        $this->refreshScreen();

        return null;
    }

    protected function refreshScreen(): void
    {
        unset($this->parts, $this->kindRows, $this->moveSources, $this->cableLines);
    }

    public function render()
    {
        return view('livewire.network.cables', [
            ...$this->partDialogData(),
            'history' => $this->recentChanges(limit: 8),
        ]);
    }
}
