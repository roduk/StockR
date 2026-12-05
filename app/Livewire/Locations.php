<?php

namespace App\Livewire;

use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Models\Container;
use App\Models\FieldEntry;
use App\Models\Movement;
use App\Models\NetworkMovement;
use App\Models\NetworkStock;
use App\Models\OpticUnit;
use App\Models\Room;
use App\Models\Shelf;
use App\Models\Site;
use App\Models\StockPlace;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Locations')]
class Locations extends Component
{
    use ReportsFailures, Toasts;

    #[Url(except: null)]
    public ?int $site = null;

    #[Url(except: null)]
    public ?int $room = null;

    #[Url(except: null)]
    public ?int $shelf = null;

    public bool $showCreate = false;

    public bool $showPlace = false;

    public bool $showSite = false;

    public array $siteForm = ['name' => '', 'city' => '', 'mobile' => false];

    public array $create = ['type' => 'site', 'name' => '', 'detail' => '', 'mobile' => false, 'parent' => ''];

    /** The room, shelf or container being edited. */
    public array $placeForm = ['type' => 'room', 'id' => null, 'name' => '', 'detail' => ''];

    public function mount(): void
    {
        if ($this->room && $room = Room::find($this->room)) {
            $this->site = $room->site_id;
        }

        $this->site ??= $this->workingSiteId();
    }

    private function workingSiteId(): int
    {
        return auth()->user()->workingSite()->id;
    }

    public function chooseSite(int $id): void
    {
        $this->site = $id;
        $this->room = null;
        $this->shelf = null;
    }

    public function chooseRoom(int $id): void
    {
        $this->room = $id;
        $this->shelf = null;
    }

    public function chooseShelf(int $id): void
    {
        $this->shelf = $id;
    }

    #[Computed]
    public function sites()
    {
        return Site::withCount('rooms', 'stockLevels', 'movements')->withSum('stockLevels as units', 'on_hand')->orderBy('id')->get();
    }

    #[Computed]
    public function currentSite(): Site
    {
        return $this->sites->firstWhere('id', $this->site) ?? $this->sites->first();
    }

    #[Computed]
    public function rooms()
    {
        return Room::where('site_id', $this->currentSite->id)
            ->with('shelves')
            ->withCount('shelves', 'containers')
            ->orderBy('name')
            ->get()
            ->each(function ($room) {
                $room->sku_count = StockPlace::where(fn ($places) => $places->whereIn('shelf_id', $room->shelves->pluck('id'))->orWhere('room_id', $room->id))
                    ->where('on_hand', '>', 0)->distinct()->count('stock_level_id');
            });
    }

    #[Computed]
    public function currentRoom(): ?Room
    {
        return $this->rooms->firstWhere('id', $this->room) ?? $this->rooms->first();
    }

    #[Computed]
    public function shelves()
    {
        if (! $this->currentRoom) {
            return collect();
        }

        return Shelf::where('room_id', $this->currentRoom->id)
            ->with(['containers' => fn ($containers) => $containers->withCount(['places as stock_levels_count' => fn ($places) => $places->where('on_hand', '>', 0)])->withSum('places as units', 'on_hand')])
            ->withCount(['places as stock_levels_count' => fn ($places) => $places->where('on_hand', '>', 0)])
            ->withSum('places as units', 'on_hand')
            ->orderBy('code')
            ->get();
    }

    #[Computed]
    public function currentShelf(): ?Shelf
    {
        return $this->shelves->firstWhere('id', $this->shelf) ?? $this->shelves->first();
    }

    public function openCreate(string $type): void
    {
        $this->create = [
            'type' => $type,
            'name' => '',
            'detail' => '',
            'mobile' => false,
            'parent' => (string) match ($type) {
                'room' => $this->currentSite->id,
                'shelf' => $this->currentRoom?->id,
                'container' => $this->currentShelf?->id,
                default => '',
            },
        ];
        $this->resetValidation();
        $this->showCreate = true;
    }

    public function saveCreate(): void
    {
        $type = $this->create['type'];
        $this->validate([
            'create.type' => 'required|in:site,room,shelf,container',
            'create.name' => ['required', 'string', 'max:80', ...match ($type) {
                'site' => [Rule::unique('sites', 'name')],
                'shelf' => [$this->uniqueCode('shelves', 'room_id', (int) $this->create['parent'])],
                'container' => [$this->uniqueCode('containers', 'shelf_id', (int) $this->create['parent'])],
                default => [],
            }],
            'create.detail' => 'nullable|string|max:120',
            'create.parent' => $type === 'site' ? 'nullable' : 'required|integer',
        ], [
            'create.name.required' => $type === 'site' || $type === 'room' ? 'Give it a name.' : 'Give it a code, like A-06.',
            'create.parent.required' => 'Choose where it sits.',
            'create.name.unique' => 'Another site already has this name.',
        ]);

        $name = trim($this->create['name']);
        $detail = trim($this->create['detail']) ?: null;

        $created = match ($type) {
            'site' => Site::create(['name' => $name, 'city' => $detail, 'is_mobile' => (bool) $this->create['mobile']]),
            'room' => Room::create(['site_id' => Site::findOrFail($this->create['parent'])->id, 'name' => $name, 'purpose' => $detail]),
            'shelf' => Shelf::create(['room_id' => Room::findOrFail($this->create['parent'])->id, 'code' => $name, 'holds' => $detail]),
            'container' => Container::create(['shelf_id' => Shelf::findOrFail($this->create['parent'])->id, 'code' => $name, 'holds' => $detail]),
        };

        match ($type) {
            'site' => $this->chooseSite($created->id),
            'room' => $this->chooseRoom($created->id),
            'shelf' => $this->chooseShelf($created->id),
            default => null,
        };

        $this->showCreate = false;
        unset($this->sites, $this->rooms, $this->shelves);
        $this->toast(($type === 'site' ? $created->name : ucfirst($type).' '.($created->code ?? $created->name)).' added.');
    }

    /** Edits the given site, choosing it first, or the chosen one. */
    public function openSite(?int $id = null): void
    {
        if ($id !== null && $id !== $this->currentSite->id) {
            $this->chooseSite($id);
            unset($this->currentSite);
        }

        $site = $this->currentSite;
        $this->siteForm = ['name' => $site->name, 'city' => (string) $site->city, 'mobile' => $site->is_mobile];
        $this->resetValidation();
        $this->showSite = true;
    }

    public function saveSite(): void
    {
        $site = $this->currentSite;
        $this->validate([
            'siteForm.name' => ['required', 'string', 'max:80', Rule::unique('sites', 'name')->ignore($site->id)],
            'siteForm.city' => 'nullable|string|max:120',
        ], [
            'siteForm.name.required' => 'Give the site a name.',
            'siteForm.name.unique' => 'Another site already has this name.',
        ]);

        // A site with rooms keeps its rooms; only an empty site can become mobile.
        $mobile = $site->rooms_count ? $site->is_mobile : (bool) $this->siteForm['mobile'];

        $site->update(['name' => trim($this->siteForm['name']), 'city' => trim($this->siteForm['city']) ?: null, 'is_mobile' => $mobile]);

        $this->showSite = false;
        unset($this->sites, $this->currentSite);
        $this->toast($site->name.' saved.');
    }

    /** Why the current site cannot be deleted, or null when it can. */
    public function siteDeleteBlocker(): ?string
    {
        $site = $this->currentSite;

        return match (true) {
            $this->sites->count() === 1 => 'This is the only site. Add another site before deleting it.',
            (int) $site->units > 0 => $site->name.' still holds '.number_format($site->units).' '.str('unit')->plural((int) $site->units).'. Check out its stock before deleting it.',
            ($network = (int) NetworkStock::where('site_id', $site->id)->sum('on_hand')) > 0 => $site->name.' still has '.number_format($network).' cables and optics on its shelves. Count them down to 0 before deleting it.',
            default => null,
        };
    }

    public function deleteSite(): void
    {
        $site = $this->currentSite;

        if ($blocker = $this->siteDeleteBlocker()) {
            $this->addError('siteForm.delete', $blocker);

            return;
        }

        User::where('current_site_id', $site->id)->update(['current_site_id' => null]);

        DB::transaction(function () use ($site) {
            // Fields asked on its movements and optics have no foreign key, so they go by hand.
            foreach ([Movement::class, NetworkMovement::class, OpticUnit::class] as $model) {
                FieldEntry::where('subject_type', (new $model)->getMorphClass())
                    ->whereIn('subject_id', $model::where('site_id', $site->id)->select('id'))
                    ->delete();
            }

            $site->delete();
        });

        $this->showSite = false;
        $this->room = null;
        $this->shelf = null;
        $this->site = Site::orderBy('id')->value('id');
        unset($this->sites, $this->currentSite, $this->rooms, $this->shelves);
        $this->toast($site->name.' deleted.');
    }

    public function openPlace(string $type, int $id): void
    {
        $place = $this->findPlace($type, $id);
        $this->placeForm = [
            'type' => $type,
            'id' => $place->id,
            'name' => $type === 'room' ? $place->name : $place->code,
            'detail' => (string) ($type === 'room' ? $place->purpose : $place->holds),
        ];
        $this->resetValidation();
        $this->showPlace = true;
    }

    public function savePlace(): void
    {
        ['type' => $type, 'id' => $id] = $this->placeForm;
        $place = $this->findPlace($type, $id);
        $room = $type === 'room';
        $this->placeForm['name'] = trim($this->placeForm['name']);

        // Codes are unique among their siblings, the way they are printed on labels.
        $unique = match ($type) {
            'room' => Rule::unique('rooms', 'name')->where('site_id', $place->site_id)->ignore($place->id),
            'shelf' => $this->uniqueCode('shelves', 'room_id', $place->room_id, $place->id),
            'container' => $this->uniqueCode('containers', 'shelf_id', $place->shelf_id, $place->id),
        };

        $this->validate([
            'placeForm.name' => ['required', 'string', 'max:80', $unique],
            'placeForm.detail' => 'nullable|string|max:120',
        ], [
            'placeForm.name.required' => $room ? 'Give it a name.' : 'Give it a code, like A-06.',
            'placeForm.name.unique' => $room ? 'Another room at this site has this name.' : 'Another '.$type.' here already uses that code.',
        ]);

        $name = $this->placeForm['name'];
        $detail = trim($this->placeForm['detail']) ?: null;
        $place->update($room ? ['name' => $name, 'purpose' => $detail] : ['code' => $name, 'holds' => $detail]);

        $this->showPlace = false;
        unset($this->rooms, $this->currentRoom, $this->shelves, $this->currentShelf);
        $this->toast($this->placeLabel($type, $place).' saved.'.($room ? '' : ' Reprint its labels if the code changed.'));
    }

    /** Why the place being edited cannot be deleted, or null when it can. */
    public function placeDeleteBlocker(): ?string
    {
        ['type' => $type, 'id' => $id] = $this->placeForm;

        if ($type === 'container' || ! $id) {
            return null;
        }

        $shelves = $type === 'room' ? Shelf::where('room_id', $id)->pluck('id') : collect([$id]);
        $parts = StockPlace::where(fn ($places) => $places->whereIn('shelf_id', $shelves)->when($type === 'room', fn ($places) => $places->orWhere('room_id', $id)))
            ->where('on_hand', '>', 0)->count();
        $network = (int) NetworkStock::whereIn('shelf_id', $shelves)->sum('on_hand');
        $where = $type === 'room' ? 'in this room' : 'on this shelf';

        return match (true) {
            $parts > 0 => $parts.' '.str('item')->plural($parts)." {$where}. Move them somewhere else from Items first.",
            $network > 0 => number_format($network)." cables and optics {$where}. Count them down to 0 on Cables or Optics first.",
            default => null,
        };
    }

    public function deletePlace(): void
    {
        ['type' => $type, 'id' => $id] = $this->placeForm;
        $place = $this->findPlace($type, $id);

        if ($blocker = $this->placeDeleteBlocker()) {
            $this->addError('placeForm.delete', $blocker);

            return;
        }

        $label = $this->placeLabel($type, $place);
        $place->delete();

        $this->showPlace = false;
        match ($type) {
            'room' => [$this->room, $this->shelf] = [null, null],
            'shelf' => $this->shelf = null,
            default => null,
        };
        unset($this->sites, $this->rooms, $this->currentRoom, $this->shelves, $this->currentShelf);
        $this->toast("{$label} deleted.");
    }

    /** A room, shelf or container at the site on screen. */
    private function findPlace(string $type, ?int $id): Room|Shelf|Container
    {
        $site = $this->currentSite->id;

        return match ($type) {
            'room' => Room::where('site_id', $site)->findOrFail($id),
            'shelf' => Shelf::whereHas('room', fn ($room) => $room->where('site_id', $site))->findOrFail($id),
            'container' => Container::whereHas('shelf.room', fn ($room) => $room->where('site_id', $site))->findOrFail($id),
            default => abort(404),
        };
    }

    /**
     * A code must not match a sibling's, ignoring case: A-04 and a-04 would
     * print as different labels but be read as the same shelf.
     */
    private function uniqueCode(string $table, string $parentColumn, ?int $parentId, ?int $ignore = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($table, $parentColumn, $parentId, $ignore) {
            $taken = DB::table($table)
                ->where($parentColumn, $parentId)
                ->whereRaw('lower(code) = ?', [mb_strtolower(trim((string) $value))])
                ->when($ignore, fn ($query) => $query->where('id', '!=', $ignore))
                ->exists();

            if ($taken) {
                $fail('Another '.($table === 'shelves' ? 'shelf' : 'container').' here already uses that code.');
            }
        };
    }

    private function placeLabel(string $type, Room|Shelf|Container $place): string
    {
        return $type === 'room' ? $place->name : ucfirst($type).' '.$place->code;
    }

    protected function validationAttributes(): array
    {
        return [
            'create.name' => 'name',
            'create.detail' => 'detail',
            'create.parent' => 'parent',
            'placeForm.name' => $this->placeForm['type'] === 'room' ? 'name' : 'code',
            'placeForm.detail' => $this->placeForm['type'] === 'room' ? 'purpose' : 'holds',
            'siteForm.name' => 'name',
            'siteForm.city' => 'city',
        ];
    }

    public function render()
    {
        return view('livewire.locations', [
            'workingSiteId' => $this->workingSiteId(),
        ]);
    }
}
