<?php

namespace App\Livewire\Setup;

use App\Enums\NetworkList;
use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Models\NetworkOption;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The dropdown lists behind cables and optics, kept by stock managers. */
#[Layout('layouts.app')]
#[Title('Cable and optic lists')]
class NetworkLists extends Component
{
    use ReportsFailures, Toasts;

    /** New entry per list, keyed by list. */
    public array $names = [];

    public array $mediums = [];

    public ?int $renaming = null;

    public string $rename = '';

    public string $renameMedium = '';

    public function add(string $list): void
    {
        $this->authorize('configure');
        $list = NetworkList::from($list);
        $this->names[$list->value] = trim($this->names[$list->value] ?? '');

        $this->validate([
            "names.{$list->value}" => ['required', 'string', 'max:60', Rule::unique('network_options', 'name')->where('list', $list->value)],
            "mediums.{$list->value}" => ['nullable', Rule::in(array_keys(NetworkOption::MEDIUMS))],
        ], [
            "names.{$list->value}.required" => 'Type a name to add.',
            "names.{$list->value}.unique" => 'That is already on the list.',
        ], ["names.{$list->value}" => 'name']);

        $option = NetworkOption::create([
            'list' => $list,
            'name' => $this->names[$list->value],
            'medium' => $list->hasMedium() ? ($this->mediums[$list->value] ?? null) ?: ($list === NetworkList::CableKind ? 'copper' : null) : null,
        ]);
        $this->toast("{$option->name} added to {$list->label()}.");
        $this->names[$list->value] = '';
    }

    /** Fills an empty list with the common values in one go. */
    public function addStarter(string $list): void
    {
        $this->authorize('configure');
        $list = NetworkList::from($list);

        foreach ($list->starter() as $name => $medium) {
            NetworkOption::firstOrCreate(['list' => $list, 'name' => $name], ['medium' => $medium]);
        }

        $this->toast(count($list->starter()).' '.strtolower($list->label()).' added. Rename or remove any you do not stock.');
    }

    public function startRename(int $id): void
    {
        $option = NetworkOption::findOrFail($id);
        $this->renaming = $option->id;
        $this->rename = $option->name;
        $this->renameMedium = (string) $option->medium;
        $this->resetValidation();
    }

    public function saveRename(): void
    {
        $this->authorize('configure');
        $option = NetworkOption::findOrFail($this->renaming);
        $this->rename = trim($this->rename);

        $this->validate([
            'rename' => ['required', 'string', 'max:60', Rule::unique('network_options', 'name')->where('list', $option->list->value)->ignore($option->id)],
            'renameMedium' => ['nullable', Rule::in(array_keys(NetworkOption::MEDIUMS))],
        ], ['rename.unique' => 'That is already on the list.'], ['rename' => 'name']);

        $option->update([
            'name' => $this->rename,
            'medium' => $option->list->hasMedium() ? ($this->renameMedium ?: ($option->list === NetworkList::CableKind ? $option->medium : null)) : null,
        ]);
        $this->toast("Saved {$option->name}.");
        $this->reset('renaming', 'rename', 'renameMedium');
    }

    public function remove(int $id): void
    {
        $this->authorize('configure');
        $option = NetworkOption::findOrFail($id);

        if ($used = $option->usage()) {
            $this->addError("remove.{$option->id}", "{$option->name} is used by {$used} ".str('line')->plural($used).'. Change or delete those first.');

            return;
        }

        $option->delete();
        $this->toast("{$option->name} removed.");
    }

    public function render()
    {
        $lists = collect(NetworkList::cases())->mapWithKeys(function (NetworkList $list) {
            $options = NetworkOption::ofList($list)->each(fn ($option) => $option->used = $option->usage());

            return [$list->value => $options];
        });

        return view('livewire.setup.network-lists', ['lists' => $lists]);
    }
}
