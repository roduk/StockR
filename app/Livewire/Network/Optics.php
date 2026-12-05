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
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Optics at this site by type, grouped by form factor. Each type opens a page listing every optic by serial. */
#[Layout('layouts.app')]
#[Title('Optics')]
class Optics extends Component
{
    use AddsOptics, EditsNetworkParts, NetworkScreen, ReportsFailures, Toasts, UsesWorkingSite;

    #[Url(except: null)]
    public ?int $group = null;

    #[Url(except: null)]
    public ?int $speed = null;

    #[Url(except: null)]
    public ?int $reach = null;

    /** A manufacturer id, or 0 for generic optics. */
    #[Url(except: null)]
    public ?int $vendor = null;

    #[Url(except: false)]
    public bool $low = false;

    public function category(): NetworkCategory
    {
        return NetworkCategory::Optic;
    }

    #[Computed]
    public function allTypes(): Collection
    {
        return $this->partsWithStock();
    }

    #[Computed]
    public function types(): Collection
    {
        return $this->allTypes
            ->when($this->group, fn ($parts) => $parts->where('kind_id', $this->group))
            ->when($this->speed, fn ($parts) => $parts->where('speed_id', $this->speed))
            ->when($this->reach, fn ($parts) => $parts->where('reach_id', $this->reach))
            ->when($this->vendor !== null, fn ($parts) => $parts->filter(fn ($part) => (int) $part->manufacturer_id === $this->vendor))
            ->when($this->low, fn ($parts) => $parts->filter(fn ($part) => $part->siteTotal <= $part->low_stock_at))
            ->values();
    }

    /** Form factors that have types, for the filter. */
    #[Computed]
    public function groups(): Collection
    {
        return $this->allTypes->pluck('kind')->unique('id')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** Speeds, reaches and vendors in use, for the filters. */
    #[Computed]
    public function filterOptions(): array
    {
        $natural = fn ($options) => $options->filter()->unique('id')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return [
            'speed' => $natural($this->allTypes->pluck('speed')),
            'reach' => $natural($this->allTypes->pluck('reach')),
            'vendor' => $natural($this->allTypes->pluck('manufacturer')),
            'generic' => $this->allTypes->contains(fn ($part) => $part->manufacturer_id === null),
        ];
    }

    public function clearFilters(): void
    {
        $this->reset('group', 'speed', 'reach', 'vendor', 'low');
        unset($this->types);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['group', 'speed', 'reach', 'vendor', 'low'], true)) {
            unset($this->types);
        }
    }

    protected function partChanged(?NetworkPart $part, string $message): mixed
    {
        if ($part) {
            return $this->redirectRoute('network.optics.type', ['part' => $part->slug()], navigate: true);
        }

        $this->toast($message);
        $this->refreshScreen();

        return null;
    }

    protected function opticsAdded(NetworkPart $part, int $count, string $shelf): mixed
    {
        $this->toast("Added {$count} ".str('optic')->plural($count)." to {$shelf}.");

        return $this->redirectRoute('network.optics.type', ['part' => $part->slug()], navigate: true);
    }

    protected function refreshScreen(): void
    {
        unset($this->allTypes, $this->types, $this->groups, $this->opticTypes, $this->filterOptions);
    }

    public function render()
    {
        return view('livewire.network.optics', [
            ...$this->partDialogData(),
            'history' => $this->recentChanges(limit: 8),
        ]);
    }
}
