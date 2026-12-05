<?php

namespace App\Livewire\Network;

use App\Enums\NetworkCategory;
use App\Livewire\Concerns\KeepsDraft;
use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\UsesWorkingSite;
use App\Models\NetworkPart;
use App\Models\NetworkStock;
use App\Models\Shelf;
use App\Services\NetworkLedger;
use App\Support\Place;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Cable stock check, one shelf at a time: each line on the shelf starts at
 * what StockR expects, so only differences need typing.
 */
#[Layout('layouts.app')]
#[Title('Cable stock check')]
class CableCheck extends Component
{
    use KeepsDraft, ReportsFailures, Toasts, UsesWorkingSite;

    /** A shelf id, or "loose" on a site without rooms. */
    #[Url(except: null)]
    public ?string $shelf = null;

    /** @var array<int, string> network part id => counted */
    public array $counts = [];

    /** @var array<int, string> network part id => counted, for lines found here but not recorded here */
    public array $found = [];

    public string $code = '';

    public string $note = '';

    public string $addLine = '';

    public function mount(): void
    {
        if ($this->site->is_mobile) {
            $this->shelf ??= 'loose';
        }

        if ($this->shelf) {
            $this->choose($this->shelf);
        }
    }

    public function draftFields(): array
    {
        return ['shelf', 'counts', 'found', 'note'];
    }

    protected function draftName(): string
    {
        return 'cable-check:'.$this->site->id;
    }

    protected function draftRestored(): void
    {
        unset($this->current, $this->lines, $this->foundParts);

        if ($this->shelf !== 'loose' && ! $this->current) {
            $this->reset('shelf', 'counts', 'found', 'note');
        }
    }

    /** Rooms with their shelves, each with how many cables it holds and when they were last counted. */
    #[Computed]
    public function rooms(): Collection
    {
        $stocks = NetworkStock::where('site_id', $this->site->id)->whereHas('part', fn ($part) => $part->where('category', NetworkCategory::Cable))->get()->groupBy('shelf_id');

        return $this->site->rooms()->with('shelves')->orderBy('name')->get()->each(function ($room) use ($stocks) {
            $room->shelves->each(function ($shelf) use ($stocks) {
                $here = $stocks->get($shelf->id, collect());
                $shelf->cables = (int) $here->sum('on_hand');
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

    /** Cable stock recorded on the open shelf. */
    #[Computed]
    public function lines(): Collection
    {
        if (! $this->shelf) {
            return collect();
        }

        return NetworkStock::with('part.kind', 'part.colour', 'part.connector')
            ->where('site_id', $this->site->id)
            ->where('shelf_id', $this->current?->id)
            ->where('on_hand', '>', 0)
            ->whereHas('part', fn ($part) => $part->where('category', NetworkCategory::Cable))
            ->get()
            ->sort(fn ($a, $b) => strnatcasecmp($a->part->sortKey(), $b->part->sortKey()))
            ->values();
    }

    #[Computed]
    public function foundParts(): Collection
    {
        return NetworkPart::with('kind', 'colour', 'connector')->whereIn('id', array_keys($this->found))->get()->keyBy('id');
    }

    /** Lines that can be added as found here: every cable line not already listed. */
    #[Computed]
    public function otherLines(): Collection
    {
        $listed = $this->lines->pluck('network_part_id')->merge(array_keys($this->found));

        return NetworkPart::where('category', NetworkCategory::Cable)->with('kind', 'colour', 'connector')->whereNotIn('id', $listed)->get()
            ->sort(fn ($a, $b) => strnatcasecmp($a->sortKey(), $b->sortKey()))->values();
    }

    public function choose(string $shelf): void
    {
        $this->shelf = $shelf;
        $this->reset('found', 'note', 'addLine');
        unset($this->current, $this->lines, $this->otherLines);

        abort_unless($shelf === 'loose' ? $this->site->is_mobile : $this->current, 404);

        $this->counts = $this->lines->mapWithKeys(fn ($stock) => [$stock->network_part_id => (string) $stock->on_hand])->all();
    }

    /** A shelf label scanned or typed opens that shelf. */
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

    public function updatedAddLine(): void
    {
        if ($this->addLine !== '' && NetworkPart::where('category', NetworkCategory::Cable)->whereKey((int) $this->addLine)->exists()) {
            $this->found[(int) $this->addLine] = '';
        }

        $this->addLine = '';
        unset($this->foundParts, $this->otherLines);
    }

    public function dropFound(int $partId): void
    {
        unset($this->found[$partId]);
        unset($this->foundParts, $this->otherLines);
    }

    public function finishLater(): void
    {
        $this->reset('shelf', 'counts', 'found', 'note');
        $this->forgetDraft();
    }

    public function save(NetworkLedger $ledger): void
    {
        $this->authorize('count-stock');
        abort_unless($this->shelf, 404);
        $shelf = $this->current;

        $this->validate([
            'counts.*' => 'required|integer|min:0',
            'found.*' => 'required|integer|min:0',
            'note' => 'nullable|string|max:200',
        ], [
            'counts.*.required' => 'Enter a count for every line, 0 if it is not there.',
            'found.*.required' => 'Enter how many you found.',
        ], ['counts.*' => 'count', 'found.*' => 'count']);

        $batch = (string) Str::uuid();
        $changed = DB::transaction(function () use ($ledger, $shelf, $batch) {
            $counted = collect($this->counts)->only($this->lines->pluck('network_part_id'))->replace($this->found);
            $parts = NetworkPart::with('kind')->whereIn('id', $counted->keys())->get()->keyBy('id');

            return $counted->filter(fn ($value, $partId) => $ledger->countCables($parts[$partId], $this->site, $shelf, (int) $value, auth()->user(), $this->note ?: null, $batch))->count();
        });

        $lines = count($this->counts) + count($this->found);
        $where = $shelf ? "Shelf {$shelf->code}" : 'Loose stock';
        $this->toast("{$where} checked: {$lines} ".Str::plural('line', $lines).', '.($changed ? "{$changed} ".Str::plural('count', $changed).' corrected.' : 'everything matched.'));
        $this->reset('counts', 'found', 'note');
        $this->shelf = null;
        $this->forgetDraft();
        unset($this->current, $this->lines, $this->rooms, $this->otherLines);
    }

    public function isDue($countedAt): bool
    {
        return ! $countedAt || $countedAt->lt(now()->subDays($this->site->count_interval_days));
    }

    public function render()
    {
        return view('livewire.network.cable-check');
    }
}
