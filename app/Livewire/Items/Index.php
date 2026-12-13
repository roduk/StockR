<?php

namespace App\Livewire\Items;

use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\UsesWorkingSite;
use App\Models\Item;
use App\Models\ItemType;
use App\Models\Manufacturer;
use App\Models\StockLevel;
use App\Models\Tag;
use App\Services\ItemImporter;
use App\Services\StockLedger;
use App\Support\Features;
use App\Support\ItemFilters;
use App\Support\Place;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Items')]
class Index extends Component
{
    use ReportsFailures, Toasts, UsesWorkingSite, WithFileUploads, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $view = 'all';

    #[Url(except: null)]
    public ?int $type = null;

    #[Url(except: null)]
    public ?int $manufacturer = null;

    #[Url(except: null)]
    public ?int $tag = null;

    #[Url(except: 'name')]
    public string $sort = 'name';

    /** @var list<int> */
    public array $selected = [];

    public bool $showImport = false;

    public bool $showMove = false;

    public bool $showRules = false;

    public $csv;

    public ?array $importResult = null;

    public string $moveTarget = '';

    public string $lowStockAt = '';

    /** A hand-edited or old link with an unknown sort or view falls back to the default. */
    public function mount(): void
    {
        $this->sort = array_key_exists($this->sort, ItemFilters::SORTS) ? $this->sort : 'name';
        $this->view = array_key_exists($this->view, ItemFilters::VIEWS) ? $this->view : 'all';
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'view', 'type', 'manufacturer', 'tag', 'sort'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'view', 'type', 'manufacturer', 'tag');
        $this->resetPage();
    }

    public function togglePage(array $ids): void
    {
        $ids = array_map('intval', $ids);
        $this->selected = count(array_diff($ids, $this->selected)) === 0
            ? array_values(array_diff($this->selected, $ids))
            : array_values(array_unique([...$this->selected, ...$ids]));
    }

    public function deselect(): void
    {
        $this->selected = [];
    }

    public function stage(string $direction)
    {
        $this->authorize('move-stock');

        return $this->redirectRoute($direction === 'in' ? 'stock.in' : 'stock.out', ['add' => implode(',', $this->selected)]);
    }

    public function openMove(): void
    {
        $this->authorize('edit-items');
        $this->moveTarget = '';
        $this->resetValidation();
        $this->showMove = true;
    }

    public function move(): void
    {
        $this->authorize('edit-items');
        $this->validate(['moveTarget' => 'required|string'], ['moveTarget.required' => 'Choose where the stock now lives.']);

        $where = Place::fromToken($this->moveTarget, $this->site);

        DB::transaction(function () use ($where) {
            $ledger = app(StockLedger::class);

            // Everything at this site goes to the one place; site totals do not change.
            foreach (Item::whereIn('id', $this->selected)->get() as $item) {
                $ledger->relocate($ledger->levelFor($item, $this->site), $where);
            }
        });

        $this->showMove = false;
        $this->toast(count($this->selected).' '.str('item')->plural(count($this->selected)).' now at '.$where->code().'.');
    }

    public function openRules(): void
    {
        $this->authorize('edit-items');
        $this->lowStockAt = '';
        $this->resetValidation();
        $this->showRules = true;
    }

    public function saveRules(): void
    {
        $this->authorize('edit-items');
        $this->validate(['lowStockAt' => 'required|integer|min:0'], [], ['lowStockAt' => 'low stock level']);

        foreach (Item::whereIn('id', $this->selected)->get() as $item) {
            app(StockLedger::class)->levelFor($item, $this->site)->update(['low_stock_at' => (int) $this->lowStockAt]);
        }

        $this->showRules = false;
        $this->toast('Low stock level set to '.$this->lowStockAt.' for '.count($this->selected).' '.str('item')->plural(count($this->selected)).' at '.$this->site->name.'.');
    }

    public function openImport(): void
    {
        $this->authorize('edit-items');
        $this->reset('csv', 'importResult');
        $this->resetValidation();
        $this->showImport = true;
    }

    public function import(ItemImporter $importer): void
    {
        $this->authorize('edit-items');
        $this->validate(['csv' => 'required|file|mimes:csv,txt|max:5120'], ['csv.required' => 'Choose a CSV file to import.']);

        $this->importResult = $importer->import($this->csv->getRealPath(), auth()->user());
        $this->reset('csv');
    }

    #[Computed]
    public function types()
    {
        return ItemType::orderBy('name')->get();
    }

    #[Computed]
    public function manufacturers()
    {
        return Manufacturer::orderBy('name')->get();
    }

    #[Computed]
    public function tags()
    {
        return Features::tags() ? Tag::orderBy('name')->get() : collect();
    }

    #[Computed]
    public function storagePoints()
    {
        return $this->site->rooms()->with('shelves.containers')->orderBy('name')->get();
    }

    public function query(): Builder
    {
        return ItemFilters::query($this->site, $this->search, $this->view, $this->type, $this->manufacturer, $this->sort, $this->tag);
    }

    protected function validationAttributes(): array
    {
        return ['csv' => 'CSV file', 'moveTarget' => 'new location', 'lowStockAt' => 'low stock level'];
    }

    public function render()
    {
        $items = $this->query()->paginate(Settings::get('page_size'));
        $totals = StockLevel::where('site_id', $this->site->id)->selectRaw('count(*) as skus, coalesce(sum(on_hand), 0) as units')->first();

        return view('livewire.items.index', [
            'items' => $items,
            'pageIds' => $items->pluck('id')->all(),
            'skus' => (int) $totals->skus,
            'units' => (int) $totals->units,
            'filtered' => $this->search !== '' || $this->view !== 'all' || $this->type || $this->manufacturer || ($this->tag && Features::tags()),
        ]);
    }
}
