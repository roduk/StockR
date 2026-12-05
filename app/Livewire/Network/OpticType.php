<?php

namespace App\Livewire\Network;

use App\Enums\NetworkCategory;
use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\UsesWorkingSite;
use App\Livewire\Network\Concerns\AddsOptics;
use App\Livewire\Network\Concerns\EditsNetworkParts;
use App\Livewire\Network\Concerns\NetworkScreen;
use App\Models\NetworkPart;
use App\Models\NetworkStock;
use App\Models\OpticUnit;
use App\Services\NetworkLedger;
use App\Support\AskedFields;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * One optic type: how many are in stock here and elsewhere, then every
 * optic at this site by serial. Tick optics to remove or move them; scan
 * serials to add or remove; open a row to change one optic.
 */
#[Layout('layouts.app')]
class OpticType extends Component
{
    use AddsOptics, EditsNetworkParts, NetworkScreen, ReportsFailures, Toasts, UsesWorkingSite, WithPagination;

    #[Locked]
    public int $partId;

    /** A shelf id, "loose", or null for everywhere at this site. */
    #[Url(except: null)]
    public ?string $shelf = null;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** @var list<int> optic ids ticked in the list */
    public array $ticked = [];

    public bool $showRemove = false;

    /** @var list<string> */
    public array $removeSerials = [];

    public array $removeForm = ['serial' => '', 'reference' => '', 'note' => ''];

    public array $removeAsked = [];

    public bool $showRelocate = false;

    public string $relocateTo = '';

    public bool $showUnit = false;

    public ?int $unitId = null;

    public string $unitSerial = '';

    public array $unitValues = [];

    public function mount(string $part): void
    {
        $match = NetworkPart::where('category', NetworkCategory::Optic)->with('kind', 'speed', 'reach', 'manufacturer')->get()
            ->first(fn ($each) => $each->slug() === $part || (string) $each->id === $part);
        abort_unless($match, 404);
        $this->partId = $match->id;
    }

    public function category(): NetworkCategory
    {
        return NetworkCategory::Optic;
    }

    #[Computed]
    public function part(): NetworkPart
    {
        return NetworkPart::with('kind', 'speed', 'reach', 'manufacturer')->findOrFail($this->partId);
    }

    /** This type's stock on every shelf at every site. */
    #[Computed]
    public function stocks(): Collection
    {
        return NetworkStock::with('site', 'shelf.room')->where('network_part_id', $this->partId)->where('on_hand', '>', 0)->get();
    }

    #[Computed]
    public function opticFields(): Collection
    {
        return AskedFields::forOptics()->fields;
    }

    /** The optics shown: in stock at this site, on the chosen shelf, matching the search. */
    #[Computed]
    public function units()
    {
        $search = OpticUnit::normalise($this->search);

        return OpticUnit::with('shelf', 'fieldEntries')
            ->inStock()
            ->where('network_part_id', $this->partId)
            ->where('site_id', $this->site->id)
            ->when($this->shelf === 'loose', fn ($query) => $query->whereNull('shelf_id'))
            ->when($this->shelf && $this->shelf !== 'loose', fn ($query) => $query->where('shelf_id', (int) $this->shelf))
            ->when($search !== '', fn ($query) => $query->where('serial', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('shelf_id')->orderBy('serial')
            ->paginate(50);
    }

    public function updatedShelf(): void
    {
        $this->resetPage();
        unset($this->units);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        unset($this->units);
    }

    public function clearTicks(): void
    {
        $this->ticked = [];
    }

    protected function defaultAddPart(): ?int
    {
        return $this->partId;
    }

    protected function opticsAdded(NetworkPart $part, int $count, string $shelf): mixed
    {
        if ($part->id !== $this->partId) {
            $this->toast("Added {$count} ".str('optic')->plural($count)." to {$shelf}.");

            return $this->redirectRoute('network.optics.type', ['part' => $part->slug()], navigate: true);
        }

        $this->toast("Added {$count} ".str('optic')->plural($count)." to {$shelf}.");
        $this->refreshScreen();

        return null;
    }

    protected function partChanged(?NetworkPart $part, string $message): mixed
    {
        $this->toast($message);

        return $part
            ? $this->redirectRoute('network.optics.type', ['part' => $part->slug()], navigate: true)
            : $this->redirectRoute('network.optics', navigate: true);
    }

    /** Optics of this type in stock at this site, by id. */
    private function siteUnits(array $ids): Collection
    {
        return OpticUnit::with('part', 'site', 'shelf.room')->inStock()
            ->where('network_part_id', $this->partId)->where('site_id', $this->site->id)
            ->whereKey($ids)->get();
    }

    public function openRemove(): void
    {
        $this->authorize('move-stock');
        $this->resetErrorBag();
        $this->removeSerials = $this->siteUnits($this->ticked)->pluck('serial')->sort()->values()->all();
        $this->removeForm = ['serial' => '', 'reference' => '', 'note' => ''];
        $this->removeAsked = $this->removeFields()->defaults();
        $this->showRemove = true;
    }

    /** A serial scanned into the remove dialog; it must be one of this type here. */
    public function addRemoveSerial(): void
    {
        foreach (preg_split('/[\s,;]+/', (string) $this->removeForm['serial'], -1, PREG_SPLIT_NO_EMPTY) as $serial) {
            $serial = OpticUnit::normalise($serial);
            $unit = OpticUnit::with('part.kind', 'part.speed', 'part.reach', 'part.manufacturer', 'site')->where('serial', $serial)->first();

            $problem = match (true) {
                ! $unit || $unit->removed_at !== null => "{$serial} is not in stock.",
                $unit->network_part_id !== $this->partId => "{$serial} is a {$unit->part->label()}. Remove it from that type's page.",
                $unit->site_id !== $this->site->id => "{$serial} is at {$unit->site->name}.",
                default => null,
            };

            if ($problem) {
                $this->addError('removeSerials', $problem);
            } elseif (! in_array($serial, $this->removeSerials, true)) {
                $this->removeSerials[] = $serial;
            }
        }

        $this->removeForm['serial'] = '';
    }

    public function dropRemoveSerial(string $serial): void
    {
        $this->removeSerials = array_values(array_diff($this->removeSerials, [$serial]));
    }

    public function removeFields(): AskedFields
    {
        return AskedFields::on('optics.out', 'removeAsked');
    }

    public function saveRemove(NetworkLedger $ledger): void
    {
        $this->authorize('move-stock');
        $fields = $this->removeFields();

        $this->validate([
            'removeSerials' => 'required|array|min:1',
            'removeForm.reference' => 'nullable|string|max:160',
            'removeForm.note' => 'nullable|string|max:1000',
            ...$fields->rules(),
        ], ['removeSerials.required' => 'Scan or tick at least one optic.'], $fields->attributes());

        $units = OpticUnit::with('part', 'site', 'shelf')->inStock()->where('network_part_id', $this->partId)->where('site_id', $this->site->id)->whereIn('serial', $this->removeSerials)->get();
        $ledger->removeOptics($units, auth()->user(), $this->removeForm['reference'] ?: null, $this->removeForm['note'] ?: null, $fields, $this->removeAsked);

        $this->showRemove = false;
        $this->ticked = [];
        $this->toast('Removed '.$units->count().' '.str('optic')->plural($units->count()).': '.$units->pluck('serial')->join(', ').'.');
        $this->refreshScreen();
    }

    public function openRelocate(): void
    {
        $this->authorize('move-stock');
        $this->resetErrorBag();
        $this->relocateTo = '';
        $this->showRelocate = true;
    }

    public function saveRelocate(NetworkLedger $ledger): void
    {
        $this->authorize('move-stock');
        $this->validate(['relocateTo' => 'required'], ['relocateTo.required' => 'Choose the shelf they are now on.']);
        $shelf = $this->siteShelf($this->relocateTo);
        $units = $this->siteUnits($this->ticked);
        $moved = $ledger->moveOptics($units, $shelf, auth()->user())->count() / 2;

        $this->showRelocate = false;
        $this->ticked = [];
        $this->toast("Moved {$moved} ".str('optic')->plural($moved).' to '.($shelf?->code ?? 'loose').'.');
        $this->refreshScreen();
    }

    public function openUnit(int $id): void
    {
        $this->authorize('edit-items');
        $unit = $this->siteUnits([$id])->firstOrFail();
        $this->resetErrorBag();
        $this->unitId = $unit->id;
        $this->unitSerial = $unit->serial;
        $this->unitValues = AskedFields::forOptics('unitValues')->valuesOf($unit);
        $this->showUnit = true;
    }

    /** Corrects one optic's serial or its own fields. Where it is changes through Move. */
    public function saveUnit(): void
    {
        $this->authorize('edit-items');
        $unit = $this->siteUnits([$this->unitId])->firstOrFail();
        $fields = AskedFields::forOptics('unitValues');
        $this->unitSerial = OpticUnit::normalise($this->unitSerial);

        $this->validate([
            'unitSerial' => ['required', 'string', 'max:80', Rule::unique('optic_units', 'serial')->ignore($unit->id)],
            ...$fields->rules(),
        ], ['unitSerial.unique' => 'Another optic, in stock or removed, already has this serial.'], ['unitSerial' => 'serial', ...$fields->attributes()]);

        $unit->update(['serial' => $this->unitSerial]);
        $fields->store([$unit], $this->unitValues);

        $this->showUnit = false;
        $this->toast("Saved optic {$unit->serial}.");
        $this->refreshScreen();
    }

    /** Field values of the listed optics, by optic id then field id. */
    public function valueOf(OpticUnit $unit, int $fieldId): string
    {
        $entry = $unit->fieldEntries->firstWhere('custom_field_id', $fieldId);

        return $entry ? $this->opticFields->firstWhere('id', $fieldId)->present($entry->value) : '';
    }

    protected function refreshScreen(): void
    {
        unset($this->part, $this->stocks, $this->units, $this->takenSerials, $this->opticTypes);
    }

    public function render()
    {
        $part = $this->part;

        return view('livewire.network.optic-type', [
            ...$this->partDialogData(),
            'history' => $this->recentChanges($this->partId),
            'here' => $this->stocks->where('site_id', $this->site->id),
            // Each site holding some, this site first, then most first.
            'locations' => $this->stocks->groupBy('site_id')
                ->sortBy(fn ($stocks, $siteId) => [$siteId === $this->site->id ? 0 : 1, -$stocks->sum('on_hand')]),
        ])->title($part->label());
    }
}
