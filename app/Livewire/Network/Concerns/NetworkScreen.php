<?php

namespace App\Livewire\Network\Concerns;

use App\Models\NetworkMovement;
use App\Models\NetworkPart;
use App\Models\Room;
use App\Models\Shelf;
use App\Services\NetworkLedger;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * What every cable and optic screen shares: the site's shelves for choosing
 * where stock goes, recent changes with undo, and a notice line.
 */
trait NetworkScreen
{
    /** Read out after each change. */

    /** Rooms at this site with their shelves, for shelf lists. */
    #[Computed]
    public function shelfRooms(): Collection
    {
        return Room::where('site_id', $this->site->id)->with(['shelves' => fn ($shelves) => $shelves->orderBy('code')])->orderBy('name')->get()
            ->filter(fn ($room) => $room->shelves->isNotEmpty())->values();
    }

    /** A shelf at this site by id, or null for loose stock on a site without rooms. */
    protected function siteShelf(?string $id): ?Shelf
    {
        if ($id === null || $id === '' || $id === 'loose') {
            return null;
        }

        return Shelf::with('room')->whereHas('room', fn ($room) => $room->where('site_id', $this->site->id))->findOrFail((int) $id);
    }

    /** The newest changes in this category at this site, optionally for one part or kind. */
    protected function recentChanges(?int $partId = null, ?int $kindId = null, int $limit = 10): Collection
    {
        return NetworkMovement::with(['part.kind', 'part.colour', 'part.connector', 'part.speed', 'part.reach', 'part.manufacturer', 'reversal', 'fieldEntries.field'])
            ->where('site_id', $this->site->id)
            ->whereHas('part', fn ($part) => $part->where('category', $this->category())->when($kindId, fn ($query) => $query->where('kind_id', $kindId)))
            ->when($partId, fn ($query) => $query->where('network_part_id', $partId))
            ->latest('created_at')->latest('id')
            ->limit($limit)
            ->get();
    }

    public function undo(int $movementId, NetworkLedger $ledger): void
    {
        $this->authorize('undo');
        $movement = NetworkMovement::where('site_id', $this->site->id)
            ->whereHas('part', fn ($part) => $part->where('category', $this->category()))
            ->findOrFail($movementId);

        $ledger->reverse($movement, auth()->user());
        $this->toast('Undone: '.$movement->part->label().($movement->serial ? ' '.$movement->serial : '').' on '.$movement->shelf_label.'.');
        $this->refreshScreen();
    }

    /** Drop cached values after a change. */
    abstract protected function refreshScreen(): void;

    /** Every part in this category with its stock at this site and elsewhere, sorted naturally. */
    protected function partsWithStock(?int $kindId = null): Collection
    {
        $siteId = $this->site->id;

        return NetworkPart::where('category', $this->category())
            ->when($kindId, fn ($query) => $query->where('kind_id', $kindId))
            ->with(['kind', 'colour', 'connector', 'speed', 'reach', 'manufacturer', 'stocks' => fn ($stocks) => $stocks->where('on_hand', '!=', 0)->with('shelf.room')])
            ->get()
            ->each(function (NetworkPart $part) use ($siteId) {
                $here = $part->stocks->where('site_id', $siteId);
                $part->counts = $here->mapWithKeys(fn ($stock) => [$stock->shelf_id ?? 'loose' => $stock->on_hand]);
                $part->siteTotal = (int) $here->sum('on_hand');
                $part->otherTotal = (int) $part->stocks->where('site_id', '!=', $siteId)->sum('on_hand');
                $part->hereStocks = $here->values();
            })
            ->sort(fn (NetworkPart $a, NetworkPart $b) => strnatcasecmp($a->sortKey(), $b->sortKey()))
            ->values();
    }

    /** "Hall A: A-01 60, A-05 24 · Store room B: B-03 8" */
    public function whereHere(Collection $stocks): string
    {
        return $stocks->filter(fn ($stock) => $stock->on_hand > 0)
            ->groupBy(fn ($stock) => $stock->shelf?->room?->name ?? 'Loose')
            ->map(fn ($group, $room) => $room === 'Loose'
                ? 'Loose '.number_format($group->sum('on_hand'))
                : $room.': '.$group->sortBy(fn ($stock) => $stock->shelf->code, SORT_NATURAL)->map(fn ($stock) => $stock->shelf->code.' '.number_format($stock->on_hand))->join(', '))
            ->join(' · ');
    }

    /** Status of a part at this site, as text and tag. */
    public function partStatus(NetworkPart $part): array
    {
        return match (true) {
            $part->siteTotal <= 0 => ['Out of stock', 'tag-danger'],
            $part->siteTotal <= $part->low_stock_at => ['Low stock', 'tag-warning'],
            default => ['In stock', 'tag-good'],
        };
    }
}
