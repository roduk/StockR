<?php

namespace App\Livewire\Network;

use App\Enums\NetworkCategory;
use App\Livewire\Concerns\KeepsDraft;
use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\UsesWorkingSite;
use App\Livewire\Network\Concerns\AddsOptics;
use App\Livewire\Network\Concerns\NetworkScreen;
use App\Models\NetworkPart;
use App\Models\NetworkStock;
use App\Models\OpticUnit;
use App\Models\Shelf;
use App\Services\NetworkLedger;
use App\Support\Place;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Optics stock check, one shelf at a time: scan every optic on the shelf.
 * Optics StockR expects there and not scanned are marked missing on save;
 * optics scanned there but recorded elsewhere are moved there.
 */
#[Layout('layouts.app')]
#[Title('Optics stock check')]
class OpticCheck extends Component
{
    use AddsOptics, KeepsDraft, NetworkScreen, ReportsFailures, Toasts, UsesWorkingSite;

    /** A shelf id, or "loose" on a site without rooms. */
    #[Url(except: null)]
    public ?string $shelf = null;

    /** @var list<string> serials scanned on the open shelf, newest last */
    public array $scanned = [];

    public string $serial = '';

    public string $code = '';

    public string $note = '';

    public function mount(): void
    {
        if ($this->shelf) {
            $this->choose($this->shelf);
        }
    }

    public function category(): NetworkCategory
    {
        return NetworkCategory::Optic;
    }

    public function draftFields(): array
    {
        return ['shelf', 'scanned', 'note'];
    }

    protected function draftName(): string
    {
        return 'optic-check:'.$this->site->id;
    }

    protected function draftRestored(): void
    {
        $this->scanned = array_values(array_filter($this->scanned, 'is_string'));
        $this->refreshScreen();

        if ($this->shelf !== 'loose' && ! $this->current) {
            $this->reset('shelf', 'scanned', 'note');
        }
    }

    /** Rooms with their shelves, each with how many optics it holds and when they were last checked. */
    #[Computed]
    public function rooms(): Collection
    {
        $stocks = NetworkStock::where('site_id', $this->site->id)->whereHas('part', fn ($part) => $part->where('category', NetworkCategory::Optic))->get()->groupBy('shelf_id');

        return $this->site->rooms()->with('shelves')->orderBy('name')->get()->each(function ($room) use ($stocks) {
            $room->shelves->each(function ($shelf) use ($stocks) {
                $here = $stocks->get($shelf->id, collect());
                $shelf->optics = (int) $here->sum('on_hand');
                $shelf->countedAt = $here->isEmpty() || $here->contains(fn ($stock) => $stock->last_counted_at === null) ? null : $here->min('last_counted_at');
            });
        });
    }

    #[Computed]
    public function current(): ?Shelf
    {
        return $this->shelf && $this->shelf !== 'loose'
            ? Shelf::with('room')->whereHas('room', fn ($room) => $room->where('site_id', $this->site->id))->find((int) $this->shelf)
            : null;
    }

    /** Optics StockR expects on the open shelf. */
    #[Computed]
    public function expected(): Collection
    {
        return OpticUnit::with('part.kind', 'part.speed', 'part.reach', 'part.manufacturer')->inStock()
            ->where('site_id', $this->site->id)->where('shelf_id', $this->current?->id)
            ->orderBy('serial')->get();
    }

    /** Each scanned serial with what StockR knows of it, newest first. */
    #[Computed]
    public function results(): Collection
    {
        $known = OpticUnit::with('part.kind', 'part.speed', 'part.reach', 'part.manufacturer', 'site', 'shelf')->whereIn('serial', $this->scanned)->get()->keyBy('serial');
        $expected = $this->expected->pluck('serial');

        return collect($this->scanned)->reverse()->values()->map(fn (string $serial) => (object) [
            'serial' => $serial,
            'unit' => $unit = $known->get($serial),
            'state' => match (true) {
                $expected->contains($serial) => 'found',
                $unit === null => 'unknown',
                $unit->removed_at !== null => 'returned',
                default => 'elsewhere',
            },
        ]);
    }

    public function choose(string $shelf): void
    {
        $this->shelf = $shelf;
        $this->reset('scanned', 'note', 'serial');
        $this->refreshScreen();

        abort_unless($shelf === 'loose' ? $this->site->is_mobile : $this->current, 404);
    }

    public function open(): void
    {
        $shelf = Place::fromCode($this->code, $this->site)?->shelf;
        $code = trim($this->code);
        $this->code = '';

        if (! $shelf) {
            $this->addError('code', "No shelf at {$this->site->name} has the label {$code}.");

            return;
        }

        $this->choose((string) $shelf->id);
    }

    /** A serial scanned or typed; a pasted list adds every line. */
    public function scan(): void
    {
        foreach (preg_split('/[\s,;]+/', $this->serial, -1, PREG_SPLIT_NO_EMPTY) as $serial) {
            $serial = OpticUnit::normalise($serial);

            if ($serial !== '' && strlen($serial) <= 80 && ! in_array($serial, $this->scanned, true)) {
                $this->scanned[] = $serial;
            }
        }

        $this->serial = '';
        unset($this->results);
    }

    public function unscan(string $serial): void
    {
        $this->scanned = array_values(array_diff($this->scanned, [$serial]));
        unset($this->results);
    }

    /** A serial StockR does not know: add it here, by type. */
    public function addUnknown(string $serial): void
    {
        $this->openAdd(null, $this->shelf, $serial);
    }

    protected function opticsAdded(NetworkPart $part, int $count, string $shelf): mixed
    {
        $this->toast("Added {$count} ".str('optic')->plural($count)." to {$shelf}.");
        $this->refreshScreen();

        return null;
    }

    public function finishLater(): void
    {
        $this->reset('shelf', 'scanned', 'note', 'serial');
        $this->forgetDraft();
    }

    public function save(NetworkLedger $ledger): void
    {
        $this->authorize('count-stock');
        abort_unless($this->shelf, 404);
        $this->validate(['note' => 'nullable|string|max:200']);

        $shelf = $this->current;
        $result = $ledger->checkOptics($this->site, $shelf, $this->scanned, auth()->user(), $this->note ?: null);
        $unknown = $this->results->where('state', 'unknown')->count();

        $where = $shelf ? "Shelf {$shelf->code}" : 'Loose optics';
        $this->toast("{$where} checked: {$result['seen']} found where expected"
            .($result['missing'] ? ", {$result['missing']} marked missing" : '')
            .($result['moved'] ? ", {$result['moved']} moved here" : '')
            .($result['found'] ? ", {$result['found']} back in stock" : '')
            .($unknown ? ", {$unknown} unknown ".Str::plural('serial', $unknown).' not added' : '').'.');
        $this->reset('shelf', 'scanned', 'note', 'serial');
        $this->forgetDraft();
        $this->refreshScreen();
    }

    public function isDue($countedAt): bool
    {
        return ! $countedAt || $countedAt->lt(now()->subDays($this->site->count_interval_days));
    }

    protected function refreshScreen(): void
    {
        unset($this->rooms, $this->current, $this->expected, $this->results, $this->takenSerials, $this->opticTypes);
    }

    public function render()
    {
        return view('livewire.network.optic-check', ['category' => NetworkCategory::Optic]);
    }
}
