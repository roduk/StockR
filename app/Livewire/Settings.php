<?php

namespace App\Livewire;

use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Support\Features;
use App\Support\Settings as Store;
use App\Support\Sku;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Admin settings for every site: email, items and stock controls. */
#[Layout('layouts.app')]
#[Title('Settings')]
class Settings extends Component
{
    use ReportsFailures, Toasts;

    public array $values = [];

    public function mount(): void
    {
        $this->authorize('manage');
        $this->values = $this->formValues();
    }

    public function save(): void
    {
        $this->authorize('manage');

        $rules = collect(Store::definitions())->mapWithKeys(fn ($definition, $key) => ["values.{$key}" => $definition['rules']])->all();
        $data = $this->validate($rules, [
            'values.sku_prefix.regex' => 'Use letters, numbers and dashes, with no spaces.',
            'values.page_size.in' => 'Choose 10, 25, 50 or 100.',
        ])['values'];

        Store::save($data);
        $this->values = $this->formValues();
        $this->toast('Settings saved.');
    }

    public function resetDefaults(): void
    {
        $this->authorize('manage');
        $this->values = collect(Store::definitions())->map(fn ($definition) => $this->forForm($definition['default'], $definition['type']))->all();
        $this->resetValidation();
        $this->toast('Defaults filled in. Save to keep them.', 'info');
    }

    protected function validationAttributes(): array
    {
        return [
            'values.mail_from_name' => 'sender name',
            'values.mail_reply_to' => 'reply-to address',
            'values.mail_footer' => 'email footer',
            'values.invite_days' => 'invite expiry',
            'values.sku_prefix' => 'SKU prefix',
            'values.default_low_stock_at' => 'default low stock level',
            'values.page_size' => 'rows per page',
            'values.draft_days' => 'draft keep time',
        ];
    }

    private function formValues(): array
    {
        return collect(Store::definitions())->map(fn ($definition, $key) => $this->forForm(Store::get($key), $definition['type']))->all();
    }

    /** Checkboxes take booleans; every other input takes text. */
    private function forForm(mixed $value, string $type): mixed
    {
        return $type === 'bool' ? (bool) $value : (string) ($value ?? '');
    }

    public function render()
    {
        return view('livewire.settings', [
            'barcodes' => Features::barcodes(),
            'tags' => Features::tags(),
            'nextSku' => Sku::next(),
        ]);
    }
}
