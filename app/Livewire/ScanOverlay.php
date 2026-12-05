<?php

namespace App\Livewire;

use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\UsesWorkingSite;
use App\Models\Container;
use App\Models\Item;
use App\Models\Shelf;
use App\Support\Place;
use Livewire\Component;

/**
 * The full-screen scanner the Scan button opens on any page. A camera read
 * or a typed code is looked up as an item first, then as a shelf or
 * container at the working site, and shown in a sheet with what to do next.
 * Pages with their own scan box (check in, check out, stock checks) take the
 * code themselves; see resources/js/scanner.js.
 */
class ScanOverlay extends Component
{
    use ReportsFailures, UsesWorkingSite;

    public string $code = '';

    public ?string $kind = null;

    public ?int $foundId = null;

    public ?string $message = null;

    public function lookup(string $value): void
    {
        $value = trim($value);
        [$this->kind, $this->foundId, $this->message] = [null, null, null];

        if ($value === '') {
            return;
        }

        if ($item = Item::findByCode($value)) {
            [$this->kind, $this->foundId] = ['item', $item->id];

            return;
        }

        $place = Place::fromCode($value, $this->site);

        if ($place?->shelf) {
            [$this->kind, $this->foundId] = $place->container ? ['container', $place->container->id] : ['shelf', $place->shelf->id];

            return;
        }

        $this->message = "Nothing at {$this->site->name} has the code {$value}.";
    }

    public function submitCode(): void
    {
        $this->lookup($this->code);
        $this->code = '';
    }

    public function clear(): void
    {
        [$this->kind, $this->foundId, $this->message, $this->code] = [null, null, null, ''];
    }

    public function render()
    {
        $site = $this->site;
        $item = $this->kind === 'item'
            ? Item::with(['photos', 'stockLevels' => fn ($levels) => $levels->where('site_id', $site->id)->with('room', 'shelf.room', 'container')])->find($this->foundId)
            : null;
        $counts = fn ($query) => $query->withCount(['places as stock_levels_count' => fn ($places) => $places->where('on_hand', '>', 0)])->withSum('places as units', 'on_hand');
        $place = match ($this->kind) {
            'shelf' => $counts(Shelf::with('room'))->find($this->foundId),
            'container' => $counts(Container::with('shelf.room'))->find($this->foundId),
            default => null,
        };

        return view('livewire.scan-overlay', [
            'item' => $item,
            'level' => $item?->stockLevels->first(),
            'place' => $place,
            'shelf' => $place instanceof Container ? $place->shelf : $place,
        ]);
    }
}
