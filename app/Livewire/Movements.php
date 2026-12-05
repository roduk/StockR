<?php

namespace App\Livewire;

use App\Enums\MovementType;
use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\UsesWorkingSite;
use App\Models\Item;
use App\Models\Movement;
use App\Services\StockLedger;
use App\Support\Settings;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Movement Log')]
class Movements extends Component
{
    use ReportsFailures, Toasts, UsesWorkingSite, WithPagination;

    public const RANGES = [
        'today' => ['label' => 'Today', 'days' => 0],
        '7' => ['label' => 'Last 7 days', 'days' => 7],
        '30' => ['label' => 'Last 30 days', 'days' => 30],
        '90' => ['label' => 'Last 90 days', 'days' => 90],
    ];

    public const KINDS = ['' => 'All', 'in' => 'In', 'out' => 'Out', 'adjust' => 'Count', 'move' => 'Move', 'reversal' => 'Undo'];

    #[Url(except: '')]
    public string $kind = '';

    #[Url(except: '7')]
    public string $range = '7';

    /** Who moved it, by the name kept on each movement, so people whose user is deleted can still be picked. */
    #[Url(except: null)]
    public ?string $by = null;

    #[Url(except: null)]
    public ?int $item = null;

    public ?int $openId = null;

    public bool $showMovement = false;

    public function updated(string $property): void
    {
        if (in_array($property, ['kind', 'range', 'by', 'item'], true)) {
            $this->resetPage();
        }
    }

    public function open(int $id): void
    {
        $this->openId = $id;
        $this->resetErrorBag();
        $this->showMovement = true;
    }

    public function reverse(StockLedger $ledger): void
    {
        $this->authorize('undo');
        $movement = Movement::where('site_id', $this->site->id)->findOrFail($this->openId);
        // A move is two movements, off one place and onto another; undo puts both back.
        $movement->type === MovementType::Move
            ? $ledger->reverseBatch($movement->batch, auth()->user())
            : $ledger->reverse($movement, auth()->user());

        $this->showMovement = false;
        $this->toast($movement->number().' undone.');
    }

    #[Computed]
    public function opened(): ?Movement
    {
        return $this->openId ? Movement::with(['item', 'reverses', 'reversal', 'stockLevel'])->where('site_id', $this->site->id)->find($this->openId) : null;
    }

    #[Computed]
    public function people()
    {
        return Movement::where('site_id', $this->site->id)->whereNotNull('user_name')->distinct()->orderBy('user_name')->pluck('user_name');
    }

    #[Computed]
    public function parts()
    {
        return Item::whereIn('id', Movement::where('site_id', $this->site->id)->select('item_id')->distinct())->orderBy('name')->get(['id', 'name']);
    }

    private function since()
    {
        return $this->range === 'today' ? today() : now()->subDays(self::RANGES[$this->range]['days'] ?? 7);
    }

    public function render()
    {
        $query = Movement::with('item.photos')
            ->where('site_id', $this->site->id)
            ->where('created_at', '>=', $this->since())
            ->when($this->kind !== '', fn ($query) => $query->where('type', MovementType::tryFrom($this->kind) ?? $this->kind))
            ->when($this->by, fn ($query) => $query->where('user_name', $this->by))
            ->when($this->item, fn ($query) => $query->where('item_id', $this->item))
            ->latest('created_at')
            ->latest('id');

        return view('livewire.movements', [
            'movements' => $query->paginate(Settings::get('page_size')),
            'monthCount' => Movement::where('site_id', $this->site->id)->where('created_at', '>=', now()->subDays(30))->count(),
            'filtered' => $this->kind !== '' || $this->by || $this->item || $this->range !== '7',
        ]);
    }
}
