<?php

namespace App\Livewire\Setup;

use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Models\Manufacturer;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The list behind the manufacturer dropdown on items. */
#[Layout('layouts.app')]
#[Title('Manufacturers')]
class Manufacturers extends Component
{
    use ReportsFailures, Toasts;

    public string $name = '';

    public ?int $renaming = null;

    public string $rename = '';

    public function add(): void
    {
        $this->authorize('configure');
        $this->name = trim($this->name);
        $this->validate(['name' => ['required', 'string', 'max:80', Rule::unique('manufacturers', 'name')]], [
            'name.required' => 'Type the manufacturer\'s name.',
            'name.unique' => 'That manufacturer is already on the list.',
        ]);

        Manufacturer::create(['name' => $this->name]);
        $this->toast("{$this->name} added.");
        $this->reset('name');
    }

    public function startRename(int $id): void
    {
        $this->renaming = $id;
        $this->rename = Manufacturer::findOrFail($id)->name;
        $this->resetValidation();
    }

    public function saveRename(): void
    {
        $this->authorize('configure');
        $this->rename = trim($this->rename);
        $this->validate(['rename' => ['required', 'string', 'max:80', Rule::unique('manufacturers', 'name')->ignore($this->renaming)]], [
            'rename.unique' => 'That manufacturer is already on the list.',
        ]);

        Manufacturer::findOrFail($this->renaming)->update(['name' => $this->rename]);
        $this->toast('Renamed to '.$this->rename.'.');
        $this->reset('renaming', 'rename');
    }

    public function delete(int $id): void
    {
        $this->authorize('configure');
        $manufacturer = Manufacturer::findOrFail($id);
        $manufacturer->items()->update(['manufacturer_id' => null]);
        $manufacturer->delete();
        $this->toast("{$manufacturer->name} removed.");
    }

    public function render()
    {
        return view('livewire.setup.manufacturers', [
            'manufacturers' => Manufacturer::withCount('items')->orderBy('name')->get(),
        ]);
    }
}
