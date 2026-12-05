<?php

namespace App\Livewire;

use App\Livewire\Concerns\KeepsDraft;
use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\UsesWorkingSite;
use App\Models\Item;
use App\Models\Room;
use App\Models\Shelf;
use App\Models\StockPlace;
use App\Services\StockLedger;
use App\Support\Place;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Stocktake, one shelf at a time: pick the shelf, type what is physically
 * there, save. Differences are logged as Count movements. Stock kept
 * straight in a room, on no shelf, is counted the same way per room.
 */
#[Layout('layouts.app')]
#[Title('Stock check')]
class StockCheck extends Component
{
    use KeepsDraft, ReportsFailures, Toasts, UsesWorkingSite;

    #[Url(except: null)]
    public ?int $shelf = null;

    /** A room whose shelf-less stock is being counted, when no shelf is open. */
    #[Url(except: null)]
    public ?int $room = null;

    /** @var array<int, string> stock place id => counted */
    public array $counts = [];

    /** @var array<int, string> item id => counted, for parts found here but listed elsewhere or nowhere */
    public array $found = [];

    public string $code = '';

    public string $search = '';

    public string $note = '';

    public function mount(): void
    {
        if ($this->shelf) {
            $this->choose($this->shelf);
        } elseif ($this->room) {
            $this->chooseRoom($this->room);
        }
    }

    public function draftFields(): array
    {
        return ['shelf', 'room', 'counts', 'found', 'note'];
    }

    protected function draftName(): string
    {
        return 'stock-check:'.$this->site->id;
    }

    /** A kept count only comes back for a shelf or room still at this site. */
    protected function draftRestored(): void
    {
        unset($this->current, $this->floor, $this->lines, $this->foundItems, $this->results);

        if (! $this->current && ! $this->floor) {
            $this->reset('shelf', 'room', 'counts', 'found', 'note');
        }
    }

    #[Computed]
    public function rooms()
    {
        return $this->site->rooms()
            ->with(['shelves' => fn ($shelves) => $shelves->withCount(['places' => fn ($places) => $places->where('on_hand', '>', 0)])])
            ->withCount(['places' => fn ($places) => $places->where('on_hand', '>', 0)])
            ->withMin('places as floor_counted_at', 'last_counted_at')
            ->orderBy('name')->get();
    }

    #[Computed]
    public function current(): ?Shelf
    {
        return $this->shelf ? Shelf::with('room', 'containers')->whereHas('room', fn ($room) => $room->where('site_id', $this->site->id))->find($this->shelf) : null;
    }

    /** The room being counted for its shelf-less stock. */
    #[Computed]
    public function floor(): ?Room
    {
        return ! $this->shelf && $this->room ? $this->site->rooms()->find($this->room) : null;
    }

    #[Computed]
    public function lines()
    {
        $query = match (true) {
            $this->current !== null => StockPlace::where('shelf_id', $this->current->id),
            $this->floor !== null => StockPlace::where('room_id', $this->floor->id)->whereNull('shelf_id'),
            default => null,
        };

        return $query
            ? $query->with('level.item', 'container')
                ->where(fn ($places) => $places->where('on_hand', '>', 0)->orWhereNull('last_counted_at'))
                ->get()->sortBy(fn ($place) => $place->code().' '.$place->level->item->name)->values()
            : collect();
    }

    #[Computed]
    public function foundItems()
    {
        return Item::with(['stockLevels' => fn ($levels) => $levels->where('site_id', $this->site->id)->with(['places' => fn ($places) => $places->where('on_hand', '>', 0)->with('room', 'shelf', 'container')])])->whereIn('id', array_keys($this->found))->get();
    }

    #[Computed]
    public function results()
    {
        return Item::topMatches($this->search, 5, fn ($query) => $query
            ->whereNotIn('items.id', $this->lines->map(fn ($place) => $place->level->item_id)->merge(array_keys($this->found))));
    }

    public function choose(int $shelfId): void
    {
        $this->shelf = $shelfId;
        $this->room = null;
        $this->start();
        abort_unless($this->current, 404);
        $this->expect();
    }

    /** Counts what is kept in a room on no shelf. */
    public function chooseRoom(int $roomId): void
    {
        $this->shelf = null;
        $this->room = $roomId;
        $this->start();
        abort_unless($this->floor, 404);
        $this->expect();
    }

    private function start(): void
    {
        $this->reset('found', 'search', 'note');
        unset($this->current, $this->floor, $this->lines);
    }

    /** Start each line at what the system expects, so only differences need typing. */
    private function expect(): void
    {
        $this->counts = $this->lines->mapWithKeys(fn ($place) => [$place->id => (string) $place->on_hand])->all();
    }

    /** A shelf or container label scanned or typed opens that shelf. */
    public function open(): void
    {
        $code = trim($this->code);
        $this->code = '';
        $shelf = Place::fromCode($code, $this->site)?->shelf;

        if (! $shelf) {
            $this->addError('code', "No shelf or container at {$this->site->name} has the code {$code}.");

            return;
        }

        $this->choose($shelf->id);
    }

    public function addFound(int $itemId): void
    {
        $this->found[$itemId] = '1';
        $this->search = '';
        unset($this->foundItems, $this->results);
    }

    public function dropFound(int $itemId): void
    {
        unset($this->found[$itemId]);
        unset($this->foundItems);
    }

    /** Leaves the shelf; counts typed so far are dropped. */
    public function finishLater(): void
    {
        $this->reset('shelf', 'room', 'counts', 'found', 'search', 'note');
        $this->forgetDraft();
    }

    public function save(StockLedger $ledger): void
    {
        $this->authorize('count-stock');
        $shelf = $this->current;
        $room = $this->floor;
        abort_unless($shelf || $room, 404);

        $this->validate([
            'counts.*' => 'required|integer|min:0',
            'found.*' => 'required|integer|min:0',
            'note' => 'nullable|string|max:200',
        ], [
            'counts.*.required' => 'Enter a count for every line, 0 if it is not there.',
            'found.*.required' => 'Enter how many you found.',
        ], ['counts.*' => 'count', 'found.*' => 'count']);

        $changed = DB::transaction(function () use ($ledger, $shelf, $room) {
            $counts = collect($this->counts)->only($this->lines->pluck('id'))->map(fn ($value) => (int) $value)->all();

            // Parts found here get a place here, then are counted like the rest.
            foreach ($this->found as $itemId => $value) {
                $place = $ledger->placeFor($ledger->levelFor(Item::findOrFail($itemId), $this->site), new Place($shelf, null, $room));
                $counts[$place->id] = (int) $value;
            }

            $movements = $ledger->stockCheck(auth()->user(), $counts, $this->note ?: null);

            if ($shelf) {
                $shelf->update(['last_counted_at' => now()]);
                $shelf->containers()->update(['last_counted_at' => now()]);
            }

            return $movements->count();
        });

        $lines = count($this->counts) + count($this->found);
        $this->toast(($shelf ? "Shelf {$shelf->code}" : $room->name.', no shelf,')." checked: {$lines} ".str('line')->plural($lines).', '.($changed ? "{$changed} ".str('count')->plural($changed).' corrected.' : 'everything matched.'));
        $this->reset('shelf', 'room', 'counts', 'found', 'search', 'note');
        $this->forgetDraft();
        unset($this->current, $this->floor, $this->lines, $this->rooms);
    }

    public function isDue($countedAt): bool
    {
        return ! $countedAt || $countedAt->lt(now()->subDays($this->site->count_interval_days));
    }

    public function render()
    {
        return view('livewire.stock-check');
    }
}
