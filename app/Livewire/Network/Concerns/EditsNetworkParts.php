<?php

namespace App\Livewire\Network\Concerns;

use App\Enums\NetworkCategory;
use App\Enums\NetworkList;
use App\Models\Manufacturer;
use App\Models\NetworkOption;
use App\Models\NetworkPart;
use App\Models\NetworkStock;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * The add and edit dialog for one cable line or optic type, shared by the
 * overview and detail pages. The using component names its category and
 * says what happens after a save or delete.
 */
trait EditsNetworkParts
{
    public bool $showPart = false;

    public ?int $editing = null;

    public array $partForm = [];

    abstract public function category(): NetworkCategory;

    /** After a save or delete: show a notice, refresh, or go somewhere. */
    abstract protected function partChanged(?NetworkPart $part, string $message): mixed;

    public function openPart(?int $id = null, ?int $kind = null): void
    {
        $this->authorize('edit-items');
        $part = $id ? NetworkPart::where('category', $this->category())->findOrFail($id) : null;
        $this->editing = $part?->id;
        $this->partForm = [
            'kind_id' => (string) ($part?->kind_id ?? $kind ?? ''),
            'length_m' => (string) ($part?->lengthLabel() ? rtrim(rtrim((string) $part->length_m, '0'), '.') : ''),
            'colour_id' => (string) ($part?->colour_id ?? ''),
            'connector_id' => (string) ($part?->connector_id ?? ''),
            'speed_id' => (string) ($part?->speed_id ?? ''),
            'reach_id' => (string) ($part?->reach_id ?? ''),
            'manufacturer_id' => (string) ($part?->manufacturer_id ?? ''),
            'low_stock_at' => (string) ($part?->low_stock_at ?? '0'),
        ];
        $this->resetErrorBag();
        $this->showPart = true;
    }

    public function updatedPartForm($value, string $key): void
    {
        // Fibre takes no colour, and a connector of the other medium no longer fits.
        if ($key === 'kind_id') {
            if ($this->chosenKind?->isFibre()) {
                $this->partForm['colour_id'] = '';
            }

            if (! $this->connectors->contains('id', (int) $this->partForm['connector_id'])) {
                $this->partForm['connector_id'] = '';
            }
        }
    }

    public function savePart(): mixed
    {
        $this->authorize('edit-items');
        $cable = $this->category() === NetworkCategory::Cable;
        $option = fn (NetworkList $list) => 'exists:network_options,id,list,'.$list->value;

        $data = $this->validate($cable ? [
            'partForm.kind_id' => ['required', $option(NetworkList::CableKind)],
            'partForm.length_m' => 'required|numeric|min:0.1|max:9999',
            'partForm.colour_id' => ['nullable', $option(NetworkList::Colour)],
            'partForm.connector_id' => ['required', $option(NetworkList::Connector)],
            'partForm.low_stock_at' => 'nullable|integer|min:0',
        ] : [
            'partForm.kind_id' => ['required', $option(NetworkList::FormFactor)],
            'partForm.speed_id' => ['required', $option(NetworkList::Speed)],
            'partForm.reach_id' => ['required', $option(NetworkList::Reach)],
            'partForm.manufacturer_id' => 'nullable|exists:manufacturers,id',
            'partForm.low_stock_at' => 'nullable|integer|min:0',
        ], [
            'partForm.length_m.required' => 'Give the length in metres.',
            'partForm.length_m.numeric' => 'Give the length in metres, like 2 or 0.5.',
        ], $this->partAttributes())['partForm'];

        $part = $this->editing ? NetworkPart::findOrFail($this->editing) : new NetworkPart(['category' => $this->category(), 'created_by' => auth()->id(), 'created_by_name' => auth()->user()->name]);
        $part->fill($cable ? [
            'kind_id' => (int) $data['kind_id'],
            'length_m' => round((float) $data['length_m'], 2),
            'colour_id' => $this->chosenKind?->isFibre() ? null : ((int) $data['colour_id'] ?: null),
            'connector_id' => (int) $data['connector_id'],
        ] : [
            'kind_id' => (int) $data['kind_id'],
            'speed_id' => (int) $data['speed_id'],
            'reach_id' => (int) $data['reach_id'],
            'manufacturer_id' => (int) $data['manufacturer_id'] ?: null,
        ]);
        $part->low_stock_at = (int) ($data['low_stock_at'] ?: 0);

        $twin = NetworkPart::where('category', $this->category())->whereKeyNot($part->id)
            ->where(fn ($query) => collect($part->identity())->each(fn ($value, $column) => $value === null ? $query->whereNull($column) : $query->where($column, $value)))
            ->exists();

        if ($twin) {
            $this->addError('partForm.kind_id', 'There is already a '.($cable ? 'cable line' : 'optic type').' with exactly these details.');

            return null;
        }

        $created = ! $part->exists;
        $part->save();
        $this->showPart = false;
        $part->load('kind', 'colour', 'connector', 'speed', 'reach', 'manufacturer');

        return $this->partChanged($part, $part->label().($created ? ' added.' : ' saved.'));
    }

    /** Why the part being edited cannot be deleted, or null when it can. */
    public function partDeleteBlocker(): ?string
    {
        $held = (int) NetworkStock::where('network_part_id', $this->editing)->sum('on_hand');

        return $held > 0 ? 'There are '.number_format($held).' of these in stock across all sites. Remove them, or count them down to 0 in a stock check, before deleting it.' : null;
    }

    public function deletePart(): mixed
    {
        $this->authorize('edit-items');
        $part = NetworkPart::where('category', $this->category())->findOrFail($this->editing);

        if ($blocker = $this->partDeleteBlocker()) {
            $this->addError('partForm.delete', $blocker);

            return null;
        }

        $label = $part->label();
        $part->delete();
        $this->showPart = false;

        return $this->partChanged(null, "{$label} deleted.");
    }

    #[Computed]
    public function kinds(): Collection
    {
        return NetworkOption::ofList($this->category()->groupList());
    }

    #[Computed]
    public function chosenKind(): ?NetworkOption
    {
        return $this->kinds->firstWhere('id', (int) ($this->partForm['kind_id'] ?? 0));
    }

    /** Connectors that suit the chosen kind's medium, plus those marked for either. */
    #[Computed]
    public function connectors(): Collection
    {
        $medium = $this->chosenKind?->medium;

        return NetworkOption::ofList(NetworkList::Connector)
            ->filter(fn ($connector) => ! $medium || ! $connector->medium || $connector->medium === $medium)
            ->values();
    }

    /** What the part dialog needs to draw its lists. */
    protected function partDialogData(): array
    {
        $category = $this->category();

        return [
            'category' => $category,
            'lists' => collect(NetworkList::forCategory($category))->mapWithKeys(fn (NetworkList $list) => [$list->value => NetworkOption::ofList($list)]),
            'manufacturers' => Manufacturer::orderBy('name')->get(),
        ];
    }

    protected function partAttributes(): array
    {
        return [
            'partForm.kind_id' => $this->category() === NetworkCategory::Cable ? 'cable kind' : 'form factor',
            'partForm.length_m' => 'length', 'partForm.colour_id' => 'colour', 'partForm.connector_id' => 'connector',
            'partForm.speed_id' => 'speed', 'partForm.reach_id' => 'reach', 'partForm.manufacturer_id' => 'vendor',
            'partForm.low_stock_at' => 'low stock level',
        ];
    }
}
