<?php

namespace App\Livewire;

use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\UsesWorkingSite;
use App\Support\StockQueries;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Everything at or below its low stock level, out of stock first. */
#[Layout('layouts.app')]
#[Title('Low stock')]
class LowStock extends Component
{
    use ReportsFailures, Toasts, UsesWorkingSite;

    public bool $showRules = false;

    public array $rules = [];

    public function mount(): void
    {
        $this->fillRules();
    }

    private function fillRules(): void
    {
        $site = $this->site;
        $this->rules = [
            'digest_enabled' => $site->digest_enabled,
            'digest_time' => $site->digest_time,
            'zero_alert_enabled' => $site->zero_alert_enabled,
            'count_interval_days' => (string) $site->count_interval_days,
        ];
    }

    public function openRules(): void
    {
        $this->authorize('manage');
        $this->fillRules();
        $this->resetValidation();
        $this->showRules = true;
    }

    public function saveRules(): void
    {
        $this->authorize('manage');
        $data = $this->validate([
            'rules.digest_enabled' => 'boolean',
            'rules.digest_time' => 'required|date_format:H:i',
            'rules.zero_alert_enabled' => 'boolean',
            'rules.count_interval_days' => 'required|integer|min:1|max:365',
        ], ['rules.digest_time.date_format' => 'Use a 24-hour time like 07:00.'], [
            'rules.digest_time' => 'digest time',
            'rules.count_interval_days' => 'stock check interval',
        ])['rules'];

        $this->site->update($data);
        $this->showRules = false;
        $this->toast('Alert rules saved for '.$this->site->name.'.');
    }

    public function render()
    {
        $levels = StockQueries::lowQuery($this->site)->get()
            ->sortBy(fn ($level) => [$level->on_hand > 0 ? 1 : 0, $level->item->name])
            ->values();

        return view('livewire.low-stock', [
            'levels' => $levels,
            'outCount' => $levels->filter->isZero()->count(),
        ]);
    }
}
