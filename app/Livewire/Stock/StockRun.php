<?php

namespace App\Livewire\Stock;

use App\Livewire\Concerns\KeepsDraft;
use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\UsesWorkingSite;
use App\Models\Item;
use App\Models\Movement;
use App\Models\StockPlace;
use App\Services\StockLedger;
use App\Support\AskedFields;
use App\Support\Place;
use App\Support\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * A list of parts and quantities saved together. Scan or search to add a
 * part, adjust the numbers, choose where each line goes or comes from, then
 * save once.
 */
abstract class StockRun extends Component
{
    use KeepsDraft, ReportsFailures, Toasts, UsesWorkingSite {
        restoreDraft as restoreKeptDraft;
    }

    /** "in" or "out" */
    protected string $direction;

    /** @var array<int, int> item id => quantity */
    public array $lines = [];

    /**
     * Where each line goes (check in: a place token like "shelf-4") or comes
     * from (check out: a stock place id).
     *
     * @var array<int, string>
     */
    public array $places = [];

    /** Custom fields asked on this run, keyed by field id. */
    public array $asked = [];

    public string $search = '';

    public string $scan = '';

    public ?string $scanMessage = null;

    public ?int $lastScanned = null;

    public string $reference = '';

    public string $note = '';

    #[Url(as: 'add', except: '')]
    public string $add = '';

    public function mount(): void
    {
        $this->asked = $this->askedFields()->defaults();

        foreach (array_filter(array_map('intval', explode(',', $this->add))) as $itemId) {
            $this->addItem($itemId);
        }

        $this->add = '';
    }

    public function draftFields(): array
    {
        return ['lines', 'places', 'asked', 'reference', 'note'];
    }

    protected function draftName(): string
    {
        return 'check-'.$this->direction.':'.$this->site->id;
    }

    /** Parts added from a link (?add=) on this visit stay on the restored list. */
    public function restoreDraft(array $data): void
    {
        $added = $this->lines;
        $addedPlaces = $this->places;
        $this->restoreKeptDraft($data);
        $this->lines = array_replace($this->lines, $added);
        $this->places = array_replace($this->places, $addedPlaces);
        $this->draftRestored();
    }

    protected function draftRestored(): void
    {
        $this->lines = collect($this->lines)
            ->filter(fn ($quantity, $itemId) => is_numeric($quantity) && Item::whereKey($itemId)->exists())
            ->map(fn ($quantity) => max(0, (int) $quantity))
            ->all();
        $this->places = collect($this->places)->only(array_keys($this->lines))->filter(fn ($place) => is_string($place) || is_int($place))->map(fn ($place) => (string) $place)->all();
        $this->asked = array_replace($this->askedFields()->defaults(), array_intersect_key($this->asked, $this->askedFields()->defaults()));
        $this->forgetComputed();
    }

    public function updatedLines(): void
    {
        $this->lines = collect($this->lines)->map(fn ($quantity) => max(0, (int) $quantity))->all();
        $this->remember();
    }

    public function updatedPlaces(): void
    {
        $this->remember();
    }

    public function addItem(int $itemId, int $quantity = 1): void
    {
        if (! Item::whereKey($itemId)->exists()) {
            return;
        }

        $this->lines[$itemId] = ($this->lines[$itemId] ?? 0) + $quantity;
        $this->places[$itemId] ??= $this->defaultPlace($itemId);
        $this->lastScanned = $itemId;
        $this->remember();
    }

    /** Where a new line starts: the place holding most of the part here, if any. */
    protected function defaultPlace(int $itemId): ?string
    {
        $main = StockPlace::with('room', 'shelf', 'container')
            ->whereHas('level', fn ($level) => $level->where('item_id', $itemId)->where('site_id', $this->site->id))
            ->where('on_hand', '>', 0)
            ->orderByDesc('on_hand')->orderBy('id')
            ->first();

        if ($this->direction === 'out') {
            return $main ? (string) $main->id : null;
        }

        return $main?->token() ?? ($this->site->is_mobile ? 'loose' : null);
    }

    /** A handheld scanner types the code and presses Enter into the scan box. */
    public function scanned(): void
    {
        $code = trim($this->scan);
        $this->scan = '';

        if ($code === '') {
            return;
        }

        $item = Item::findByCode($code);

        if (! $item) {
            // On check in, a shelf label scanned after a part puts that part there.
            if ($this->direction === 'in' && $this->lastScanned && ($place = Place::fromCode($code, $this->site))) {
                $this->places[$this->lastScanned] = $place->token();
                $this->scanMessage = null;
                $this->remember();

                return;
            }

            $this->scanMessage = "No item has the code {$code}. Search by name instead, or add it as a new item.";

            return;
        }

        $this->scanMessage = null;
        $this->addItem($item->id);
    }

    /** Enter in the search box adds the first result. */
    public function addFirstResult(): void
    {
        if ($first = $this->results->first()) {
            $this->addItem($first->id);
            $this->search = '';
        }
    }

    public function step(int $itemId, int $by): void
    {
        $this->lines[$itemId] = max(0, ($this->lines[$itemId] ?? 0) + $by);
        $this->remember();
    }

    public function setQuantity(int $itemId, int $quantity): void
    {
        $this->lines[$itemId] = max(0, $quantity);
        $this->remember();
    }

    /** Check in: put a line on a shelf or container, by token. */
    public function setPlace(int $itemId, string $token): void
    {
        abort_unless(isset($this->lines[$itemId]), 404);
        $this->places[$itemId] = Place::fromToken($token, $this->site)->token();
        $this->resetErrorBag("places.{$itemId}");
        $this->remember();
    }

    /** Check in: put every line on one shelf or container. */
    public function setAllPlaces(string $token): void
    {
        $token = Place::fromToken($token, $this->site)->token();

        foreach (array_keys($this->lines) as $itemId) {
            $this->places[$itemId] = $token;
        }

        $this->resetErrorBag();
        $this->remember();
    }

    /** Check in: a label typed or scanned into a line's picker. */
    public function placeByCode(int $itemId, string $code): void
    {
        $place = Place::fromCode($code, $this->site);

        if (! $place) {
            $this->addError("places.{$itemId}", 'No shelf or container at '.$this->site->name.' has the label '.trim($code).'.');

            return;
        }

        $itemId === 0 ? $this->setAllPlaces($place->token()) : $this->setPlace($itemId, $place->token());
    }

    public function removeLine(int $itemId): void
    {
        unset($this->lines[$itemId], $this->places[$itemId]);
        $this->remember();
    }

    public function discard(): void
    {
        $this->lines = [];
        $this->places = [];
        $this->asked = $this->askedFields()->defaults();
        $this->reset('reference', 'note', 'scanMessage', 'lastScanned');
        $this->remember();
        $this->forgetDraft();
    }

    public function undo(StockLedger $ledger): void
    {
        $this->authorize('undo');
        $batch = session('last-batch');
        abort_unless($batch && Movement::where('batch', $batch)->exists(), 404);

        $count = $ledger->reverseBatch($batch, auth()->user());
        session()->forget('last-batch');
        $this->toast("Undone. {$count} ".str('item')->plural($count).' put back as they were.');
    }

    /** Custom fields asked on this kind of run, set up under Types and fields. */
    public function askedFields(): AskedFields
    {
        return AskedFields::on('items.'.$this->direction);
    }

    /** Checks reference, note and the asked fields before saving. */
    protected function validateRun(): void
    {
        $fields = $this->askedFields();

        $this->validate([
            'reference' => [$this->referenceRequired() ? 'required' : 'nullable', 'string', 'max:160'],
            'note' => 'nullable|string|max:1000',
            ...$fields->rules(),
        ], [
            'reference.required' => $this->direction === 'in' ? 'Say where it came from.' : 'Say what it is for.',
        ], $fields->attributes());
    }

    /** Whether the Settings page makes the reference required on this kind of run. */
    public function referenceRequired(): bool
    {
        return (bool) Settings::get($this->direction === 'in' ? 'check_in_requires_reference' : 'check_out_requires_reference');
    }

    /** The browser keeps the list as a draft; here the computed values just need refreshing. */
    protected function remember(): void
    {
        $this->forgetComputed();
    }

    /** Computed values cache for the whole request; drop them once the lines change. */
    protected function forgetComputed(): void
    {
        unset($this->staged, $this->committable, $this->units, $this->typePlaces);
    }

    #[Computed]
    public function results(): Collection
    {
        return Item::topMatches($this->search, 5, fn ($query) => $query
            ->with(['photos', 'stockLevels' => fn ($levels) => $levels->where('site_id', $this->site->id)]));
    }

    /** Rooms, shelves and containers at this site, for the place picker. */
    #[Computed]
    public function tree(): array
    {
        return Place::tree($this->site);
    }

    /**
     * Staged lines with what they act on at this site: the part's places
     * holding stock, the place chosen for the line, and the counts there.
     */
    #[Computed]
    public function staged(): Collection
    {
        $siteId = $this->site->id;
        $items = Item::with(['photos', 'reservations' => fn ($held) => $held->where('site_id', $siteId), 'stockLevels' => fn ($levels) => $levels->where('site_id', $siteId)->with(['places' => fn ($places) => $places->with('room', 'shelf.room', 'container')])])
            ->whereIn('id', array_keys($this->lines))
            ->get()
            ->keyBy('id');

        return collect($this->lines)
            ->filter(fn ($quantity, $itemId) => $items->has($itemId))
            ->map(function ($quantity, $itemId) use ($items) {
                $item = $items[$itemId];
                $level = $item->stockLevels->first();
                $held = ($level?->places ?? collect())->filter(fn ($place) => $place->on_hand > 0)->sortByDesc('on_hand')->values();
                $choice = $this->places[$itemId] ?? null;

                if ($this->direction === 'out') {
                    $place = $held->firstWhere('id', (int) $choice);
                    $there = $place?->on_hand ?? 0;
                    $target = null;
                } else {
                    try {
                        $target = $choice ? Place::fromToken($choice, $this->site) : null;
                    } catch (ValidationException) {
                        $target = null;
                    }
                    $place = $target ? $held->first(fn ($each) => $each->token() === $target->token()) : null;
                    $there = $place?->on_hand ?? 0;
                }

                return (object) [
                    'item' => $item,
                    'level' => $level,
                    'held' => $held,
                    'target' => $target,
                    'place' => $place,
                    'quantity' => (int) $quantity,
                    'siteTotal' => $level?->on_hand ?? 0,
                    'reserved' => $reserved = (int) $item->reservations->sum('quantity'),
                    'free' => max(0, ($level?->on_hand ?? 0) - $reserved),
                    'onHand' => $there,
                    'after' => $this->direction === 'in' ? $there + $quantity : $there - $quantity,
                ];
            });
    }

    /**
     * Places at this site already holding parts of each staged type, most
     * first, so a new part can go where its kind usually lives.
     *
     * @return Collection<int, Collection<int, object{token: string, path: string, units: int}>> by item type id
     */
    #[Computed]
    public function typePlaces(): Collection
    {
        $types = $this->staged->map(fn ($line) => $line->item->item_type_id)->filter()->unique();

        return $types->mapWithKeys(fn ($typeId) => [$typeId => StockPlace::with('room', 'shelf.room', 'container')
            ->where('on_hand', '>', 0)
            ->whereHas('level', fn ($level) => $level->where('site_id', $this->site->id)->whereHas('item', fn ($item) => $item->where('item_type_id', $typeId)))
            ->get()
            ->groupBy(fn ($place) => $place->token())
            ->map(fn ($group) => (object) ['token' => $group->first()->token(), 'path' => $group->first()->path(), 'units' => (int) $group->sum('on_hand')])
            ->sortByDesc('units')
            ->take(4)
            ->values()]);
    }

    #[Computed]
    public function units(): int
    {
        return $this->staged->sum('quantity');
    }

    #[Computed]
    public function committable(): Collection
    {
        return $this->staged->filter(fn ($line) => $line->quantity > 0);
    }

    protected function finish(Collection $movements): void
    {
        $this->lines = [];
        $this->places = [];
        $this->asked = $this->askedFields()->defaults();
        $this->remember();
        $this->reset('reference', 'note', 'scanMessage', 'lastScanned');
        $this->forgetDraft();

        session(['last-batch' => $movements->first()?->batch]);
        $count = $movements->where('site_id', $this->site->id)->count();
        $units = abs($movements->sum('quantity'));
        $verb = $this->direction === 'in' ? 'check in' : 'check out';

        // Only admins may undo, and only after confirming.
        $this->toast(($this->direction === 'in' ? 'Checked in ' : 'Checked out ').$units.' '.str('unit')->plural($units)." across {$count} ".str('item')->plural($count).'.', action: Gate::allows('undo') ? [
            'label' => 'Undo',
            'method' => 'undo',
            'title' => "Undo this {$verb}?",
            'confirm' => 'Every line just saved is put back as it was. The undo is logged too; nothing is deleted.',
        ] : null);
    }
}
