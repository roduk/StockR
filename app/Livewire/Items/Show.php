<?php

namespace App\Livewire\Items;

use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\UsesWorkingSite;
use App\Models\Item;
use App\Models\Movement;
use App\Models\Site;
use App\Models\StockPlace;
use App\Services\Reservations;
use App\Services\StockLedger;
use App\Support\Place;
use App\Support\Settings;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Show extends Component
{
    use ReportsFailures, Toasts, UsesWorkingSite;

    public Item $item;

    public ?int $photoId = null;

    public bool $showMove = false;

    /** from: a stock place id; to: a place token at toSite (see App\Support\Place). */
    public array $moveForm = ['from' => '', 'quantity' => '', 'toSite' => '', 'to' => '', 'ticket' => '', 'reason' => ''];

    public bool $showDuplicate = false;

    public bool $showReserve = false;

    public array $reserveForm = ['site' => '', 'quantity' => '', 'note' => ''];

    public string $copyName = '';

    public function mount(Item $item): void
    {
        $this->item = $item;
        $this->photoId = $item->photos()->value('id');
    }

    public function openMove(?int $from = null): void
    {
        $this->authorize('move-stock');
        $source = $this->sources->firstWhere('id', $from) ?? $this->sources->first();

        $this->moveForm = [
            'from' => (string) ($source?->id ?? ''),
            'quantity' => $source ? (string) $source->on_hand : '',
            'toSite' => (string) ($source?->level->site_id ?? $this->site->id),
            'to' => '',
            'ticket' => '',
            'reason' => '',
        ];
        $this->resetValidation();
        $this->showMove = true;
    }

    public function updatedMoveForm($value, string $key): void
    {
        if ($key === 'from' && ($source = $this->sources->firstWhere('id', (int) $value))) {
            $this->moveForm['quantity'] = (string) $source->on_hand;
        }

        if ($key === 'toSite') {
            $this->moveForm['to'] = '';
        }
    }

    public function move(StockLedger $ledger): void
    {
        $this->authorize('move-stock');
        $source = $this->sources->firstWhere('id', (int) $this->moveForm['from']);

        $this->validate([
            'moveForm.from' => ['required', Rule::in($this->sources->pluck('id'))],
            'moveForm.quantity' => ['required', 'integer', 'min:1', 'max:'.($source?->on_hand ?? 0)],
            'moveForm.toSite' => ['required', Rule::in($this->moveSites->pluck('id'))],
            'moveForm.to' => 'required|string',
            'moveForm.ticket' => [Settings::get('move_requires_ticket') ? 'required' : 'nullable', 'string', 'max:60'],
            'moveForm.reason' => [Settings::get('move_requires_reason') ? 'required' : 'nullable', 'string', 'max:500'],
        ], [
            'moveForm.from.required' => 'Choose where the stock is now.',
            'moveForm.quantity.max' => 'Only '.($source?->on_hand ?? 0).' there to move.',
            'moveForm.to.required' => 'Choose where it is going.',
            'moveForm.ticket.required' => 'Add the ticket this move is for.',
            'moveForm.reason.required' => 'Say why it is moving.',
        ]);

        $toSite = Site::findOrFail($this->moveForm['toSite']);
        $movements = $ledger->transfer(
            $source,
            $toSite,
            Place::fromToken($this->moveForm['to'], $toSite),
            (int) $this->moveForm['quantity'],
            auth()->user(),
            trim($this->moveForm['ticket']) ?: null,
            trim($this->moveForm['reason']) ?: null,
        );

        $this->showMove = false;
        unset($this->sources);
        $this->toast('Moved '.$this->moveForm['quantity'].' from '.$movements->first()->from_label.' to '.$movements->last()->to_label.'.');
    }

    /** Places holding some of this item, at sites this person works at. */
    #[Computed]
    public function sources()
    {
        return StockPlace::with('level.site', 'room', 'shelf.room', 'container')
            ->where('on_hand', '>', 0)
            ->whereHas('level', fn ($level) => $level->where('item_id', $this->item->id)->whereIn('site_id', $this->moveSites->pluck('id')))
            ->get()
            ->sortBy(fn ($place) => [$place->level->site_id === $this->site->id ? 0 : 1, $place->level->site->name, $place->path()])
            ->values();
    }

    #[Computed]
    public function moveSites()
    {
        return auth()->user()->accessibleSites();
    }

    /** Rooms, shelves and containers at the site stock is moving to. */
    #[Computed]
    public function destinations(): array
    {
        $site = $this->moveSites->firstWhere('id', (int) $this->moveForm['toSite']);

        return $site ? ['site' => $site, 'rooms' => Place::tree($site)] : ['site' => null, 'rooms' => []];
    }

    /** Sites this person works at with some of this item free to reserve, and how many. */
    #[Computed]
    public function reservable()
    {
        $reserved = $this->item->reservations()->selectRaw('site_id, sum(quantity) as held')->groupBy('site_id')->pluck('held', 'site_id');

        return $this->item->stockLevels()->with('site')->whereIn('site_id', $this->moveSites->pluck('id'))->get()
            ->map(fn ($level) => (object) ['site' => $level->site, 'free' => $level->on_hand - (int) ($reserved[$level->site_id] ?? 0)])
            ->filter(fn ($row) => $row->free > 0)
            ->sortBy(fn ($row) => [$row->site->id === $this->site->id ? 0 : 1, $row->site->name])
            ->values();
    }

    public function openReserve(): void
    {
        $this->authorize('move-stock');
        $first = $this->reservable->first();
        $this->reserveForm = ['site' => (string) ($first?->site->id ?? ''), 'quantity' => '1', 'note' => ''];
        $this->resetValidation();
        $this->showReserve = true;
    }

    public function reserve(Reservations $reservations): void
    {
        $this->authorize('move-stock');
        $data = $this->validate([
            'reserveForm.site' => ['required', Rule::in($this->reservable->pluck('site.id'))],
            'reserveForm.quantity' => 'required|integer|min:1',
            'reserveForm.note' => 'nullable|string|max:500',
        ], [
            'reserveForm.site.required' => 'Choose the site the stock is held at.',
            'reserveForm.site.in' => 'Nothing is free to reserve at that site.',
        ])['reserveForm'];

        $site = Site::findOrFail($data['site']);
        $reservation = $reservations->reserve($this->item, $site, auth()->user(), (int) $data['quantity'], $data['note'], 'reserveForm.quantity');

        $this->showReserve = false;
        unset($this->reservable);
        $this->toast($reservation->quantity.' reserved at '.$site->name.'. It stays in stock but cannot be checked out until the reservation is removed.');
    }

    public function releaseReservation(int $id, Reservations $reservations): void
    {
        $this->authorize('move-stock');
        $reservation = $this->item->reservations()->whereIn('site_id', $this->moveSites->pluck('id'))->findOrFail($id);
        $reservations->release($reservation);
        unset($this->reservable);
        $this->toast('Reservation of '.$reservation->quantity.' removed. That stock is free to check out again.');
    }

    public function openDuplicate(): void
    {
        $this->authorize('edit-items');
        $this->copyName = $this->item->name.' (Copy)';
        $this->resetValidation();
        $this->showDuplicate = true;
    }

    public function duplicate()
    {
        $this->authorize('edit-items');
        $this->copyName = trim($this->copyName);
        $this->validate(['copyName' => 'required|string|max:160'], ['copyName.required' => 'Give the copy a name.'], ['copyName' => 'name']);

        $copy = $this->item->duplicate($this->copyName, auth()->user());
        $this->toast(Str::limit($copy->name, 60).' created as '.$copy->sku.'. No stock was copied.');

        return $this->redirectRoute('items.edit', $copy);
    }

    public function render()
    {
        $site = $this->site;
        $item = $this->item->load(['type.fieldList', 'manufacturer', 'photos', 'tags', 'fieldValues', 'stockLevels' => fn ($levels) => $levels->with([
            'site', 'room', 'shelf.room', 'container',
            'places' => fn ($places) => $places->where('on_hand', '>', 0)->with('room', 'shelf.room', 'container'),
        ])]);
        $here = $item->stockLevels->firstWhere('site_id', $site->id);

        // Every site holding some, this site first, then most first; each with its places, most first.
        $sites = $item->stockLevels
            ->filter(fn ($level) => $level->site_id === $site->id || $level->on_hand > 0)
            ->sortBy(fn ($level) => [$level->site_id === $site->id ? 0 : 1, -$level->on_hand])
            ->values();

        return view('livewire.items.show', [
            'here' => $here,
            'breakdown' => $sites,
            'photo' => $item->photos->firstWhere('id', $this->photoId) ?? $item->photos->first(),
            'details' => $item->presentedFields(),
            'reservations' => $item->reservations()->with('site')->latest()->get(),
            'history' => Movement::with('fieldEntries.field')->where('item_id', $item->id)->where('site_id', $site->id)->latest('created_at')->latest('id')->limit(8)->get(),
        ])->title($item->name);
    }

    protected function validationAttributes(): array
    {
        return [
            'moveForm.from' => 'from', 'moveForm.quantity' => 'how many', 'moveForm.toSite' => 'site',
            'moveForm.to' => 'new place', 'moveForm.ticket' => 'ticket ID', 'moveForm.reason' => 'reason',
            'reserveForm.site' => 'site', 'reserveForm.quantity' => 'how many', 'reserveForm.note' => 'note',
        ];
    }
}
