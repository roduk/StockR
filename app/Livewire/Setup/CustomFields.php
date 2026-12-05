<?php

namespace App\Livewire\Setup;

use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Models\CustomField;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The field library: every custom field, the types that use it, and how much data it holds. */
#[Layout('layouts.app')]
#[Title('Custom fields')]
class CustomFields extends Component
{
    use ReportsFailures, Toasts;

    #[On('field-saved')]
    public function saved(string $message): void
    {
        $this->toast($message);
    }

    public function delete(int $id): void
    {
        $this->authorize('configure');
        $field = CustomField::findOrFail($id);
        $field->delete();
        $this->toast("Deleted {$field->label} and every value stored in it.");
    }

    public function render()
    {
        return view('livewire.setup.custom-fields', [
            'fields' => CustomField::withCount(['placements', 'values', 'entries'])->with('placements.itemType', 'groupPlacements.fieldGroup')->orderBy('label')->get(),
        ]);
    }
}
