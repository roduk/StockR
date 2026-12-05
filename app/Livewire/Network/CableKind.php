<?php

namespace App\Livewire\Network;

use App\Enums\NetworkCategory;
use App\Enums\NetworkList;
use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\UsesWorkingSite;
use App\Livewire\Network\Concerns\EditsNetworkParts;
use App\Livewire\Network\Concerns\MovesCables;
use App\Livewire\Network\Concerns\NetworkScreen;
use App\Models\NetworkOption;
use App\Models\NetworkPart;
use App\Models\NetworkStock;
use App\Models\Room;
use App\Models\Shelf;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * One cable kind: each line with its total at this site and in the chosen
 * room, and its count on each shelf of that room. Shelf figures change by
 * adding or removing cables, or by a stock check.
 */
#[Layout('layouts.app')]
class CableKind extends Component
{
    use EditsNetworkParts, MovesCables, NetworkScreen, ReportsFailures, Toasts, UsesWorkingSite;

    #[Locked]
    public int $kindId;

    #[Url(except: null)]
    public ?int $room = null;

    #[Url(except: false)]
    public bool $low = false;

    public function mount(string $kind): void
    {
        $option = NetworkOption::ofList(NetworkList::CableKind)->first(fn ($each) => Str::slug($each->name) === $kind || (string) $each->id === $kind);
        abort_unless($option, 404);
        $this->kindId = $option->id;
    }

    public function category(): NetworkCategory
    {
        return NetworkCategory::Cable;
    }

    #[Computed]
    public function kind(): NetworkOption
    {
        return NetworkOption::findOrFail($this->kindId);
    }

    #[Computed]
    public function lines(): Collection
    {
        return $this->partsWithStock($this->kindId)
            ->when($this->low, fn ($parts) => $parts->filter(fn ($part) => $part->siteTotal <= $part->low_stock_at))
            ->values();
    }

    /** Rooms at this site, each with how many of this kind it holds. */
    #[Computed]
    public function rooms(): Collection
    {
        return Room::where('site_id', $this->site->id)->orderBy('name')->get()
            ->each(fn (Room $room) => $room->held = (int) NetworkStock::whereIn('shelf_id', Shelf::where('room_id', $room->id)->select('id'))
                ->whereHas('part', fn ($part) => $part->where('kind_id', $this->kindId))->sum('on_hand'));
    }

    /** The chosen room, else the one holding most of this kind, else the first. */
    #[Computed]
    public function currentRoom(): ?Room
    {
        return $this->rooms->firstWhere('id', $this->room) ?? $this->rooms->sortByDesc('held')->first();
    }

    /** Grid columns: the room's shelves, or one "loose" column on a site without rooms. */
    #[Computed]
    public function columns(): Collection
    {
        if ($this->site->is_mobile) {
            return collect([null]);
        }

        return $this->currentRoom ? Shelf::where('room_id', $this->currentRoom->id)->orderBy('code')->get() : collect();
    }

    protected function defaultMoveKind(): ?int
    {
        return $this->kindId;
    }

    public function chooseRoom(int $id): void
    {
        $this->room = $id;
        $this->refreshScreen();
    }

    protected function partChanged(?NetworkPart $part, string $message): mixed
    {
        // A line moved to another kind goes with it.
        if ($part && $part->kind_id !== $this->kindId) {
            $this->toast($message);

            return $this->redirectRoute('network.cables.kind', ['kind' => Str::slug($part->kind->name)], navigate: true);
        }

        if (! $part && ! NetworkPart::where('kind_id', $this->kindId)->exists()) {
            return $this->redirectRoute('network.cables', navigate: true);
        }

        $this->toast($message);
        $this->refreshScreen();

        return null;
    }

    protected function refreshScreen(): void
    {
        unset($this->lines, $this->rooms, $this->currentRoom, $this->columns, $this->moveSources, $this->cableLines);
    }

    public function render()
    {
        return view('livewire.network.cable-kind', [
            ...$this->partDialogData(),
            'history' => $this->recentChanges(kindId: $this->kindId),
        ])->title($this->kind->name.' cables');
    }
}
