<?php

namespace App\Livewire\Stock;

use App\Services\StockLedger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

#[Layout('layouts.app')]
#[Title('Check in')]
class CheckIn extends StockRun
{
    protected string $direction = 'in';

    public function commitRun(StockLedger $ledger): void
    {
        $this->validateRun();

        if ($this->committable->isEmpty()) {
            $this->addError('lines', 'Add at least one item with a quantity above zero.');

            return;
        }

        $unplaced = $this->committable->filter(fn ($line) => ! $line->target);

        if ($unplaced->isNotEmpty()) {
            foreach ($unplaced as $itemId => $line) {
                $this->addError("places.{$itemId}", "Choose where {$line->item->name} goes.");
            }
            $this->addError('lines', 'Choose a place for '.$unplaced->map(fn ($line) => $line->item->name)->join(', ', ' and ').' before checking in.');

            return;
        }

        $movements = $ledger->checkIn(
            $this->site,
            auth()->user(),
            $this->committable->mapWithKeys(fn ($line) => [$line->item->id => ['quantity' => $line->quantity, 'place' => $line->target->token()]])->all(),
            $this->reference ?: null,
            $this->note ?: null,
            $this->askedFields(),
            $this->asked,
        );

        $this->finish($movements);
    }

    public function render()
    {
        return view('livewire.stock.check-in');
    }
}
