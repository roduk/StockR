<?php

namespace App\Livewire\Stock;

use App\Services\StockLedger;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

#[Layout('layouts.app')]
#[Title('Check out')]
class CheckOut extends StockRun
{
    protected string $direction = 'out';

    protected function forgetComputed(): void
    {
        parent::forgetComputed();
        unset($this->shortfalls);
    }

    /** Lowers a line to what is in the place it comes from and not reserved. */
    public function reduce(int $itemId): void
    {
        $line = $this->staged->get($itemId);

        if ($line) {
            $this->setQuantity($itemId, max(0, min($line->onHand, $line->free)));
        }
    }

    /** Takes a line from another place holding the part. */
    public function setSource(int $itemId, int $placeId): void
    {
        $line = $this->staged->get($itemId);
        abort_unless($line && $line->held->contains('id', $placeId), 404);
        $this->places[$itemId] = (string) $placeId;
        $this->remember();
    }

    #[Computed]
    public function shortfalls()
    {
        return $this->staged->filter(fn ($line) => $line->after < 0 || $line->quantity > $line->free);
    }

    public function commitRun(StockLedger $ledger): void
    {
        $this->validateRun();

        if ($this->committable->isEmpty()) {
            $this->addError('lines', 'Add at least one item with a quantity above zero.');

            return;
        }

        if ($this->shortfalls->isNotEmpty()) {
            $this->addError('lines', 'Some lines ask for more than is in stock or free of reservations. Reduce them first.');

            return;
        }

        $movements = $ledger->checkOut(
            $this->site,
            auth()->user(),
            $this->committable->mapWithKeys(fn ($line) => [$line->item->id => ['quantity' => $line->quantity, 'place' => $line->place->id]])->all(),
            $this->reference ?: null,
            $this->note ?: null,
            $this->askedFields(),
            $this->asked,
        );

        $this->finish($movements);
    }

    public function render()
    {
        return view('livewire.stock.check-out');
    }
}
