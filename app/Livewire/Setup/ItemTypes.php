<?php

namespace App\Livewire\Setup;

use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Setup\Concerns\ManagesFieldList;
use App\Models\CustomField;
use App\Models\FieldGroup;
use App\Models\ItemType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Item types and their field lists. A type's list holds loose fields from
 * the library and whole field groups, in order, each field with its rules.
 */
#[Layout('layouts.app')]
#[Title('Item types')]
class ItemTypes extends Component
{
    use ManagesFieldList, ReportsFailures, Toasts;

    #[Url(as: 'type', except: null)]
    public ?int $selected = null;

    public bool $showType = false;

    public ?int $editingType = null;

    public array $typeForm = ['name' => '', 'description' => ''];

    public function mount(): void
    {
        $this->selected ??= ItemType::orderBy('name')->value('id');
    }

    #[Computed]
    public function types()
    {
        return ItemType::withCount('items')->with('fieldList')->orderBy('name')->get();
    }

    #[Computed]
    public function current(): ?ItemType
    {
        return $this->selected ? ItemType::with('fieldList')->find($this->selected) : null;
    }

    protected function owner(): ?Model
    {
        return $this->current;
    }

    protected function conflict(CustomField $field): ?string
    {
        $entry = $this->current->placements()->firstWhere('custom_field_id', $field->id);

        return match (true) {
            $entry === null => null,
            $entry->section !== null => "{$field->label} is already on {$this->current->name} through the {$entry->section->name} group.",
            default => "{$field->label} is already on {$this->current->name}.",
        };
    }

    protected function conditionCandidates(): Collection
    {
        return $this->current->placements();
    }

    protected function forgetLists(): void
    {
        unset($this->current, $this->available, $this->types, $this->availableGroups, $this->editedEntry);
    }

    /** Groups not yet on this type, each with the fields that would clash, if any. */
    #[Computed]
    public function availableGroups()
    {
        if (! $this->current) {
            return collect();
        }

        $onType = $this->current->fieldIds();
        $used = $this->current->fieldList->pluck('field_group_id')->filter();

        return FieldGroup::with('fieldList')->whereNotIn('id', $used)->orderBy('name')->get()
            ->each(fn ($group) => $group->clashes = $group->fieldList->filter(fn ($entry) => $onType->contains($entry->custom_field_id))->map(fn ($entry) => $entry->field->label)->values());
    }

    public function addGroup(int $groupId): void
    {
        $this->authorize('configure');
        $group = $this->availableGroups->firstWhere('id', $groupId) ?? abort(404);

        if ($group->clashes->isNotEmpty()) {
            $this->toast("{$group->name} cannot be added: {$this->current->name} already has ".$group->clashes->join(', ', ' and ').'. Remove '.($group->clashes->count() === 1 ? 'it' : 'them').' from the type first.', 'error');

            return;
        }

        $this->current->fieldList()->create([
            'field_group_id' => $group->id,
            'position' => (int) $this->current->fieldList()->max('position') + 1,
        ]);
        $this->toast("The {$group->name} group was added to {$this->current->name}.");
        $this->forgetLists();
    }

    public function choose(int $id): void
    {
        $this->selected = $id;
        $this->forgetLists();
    }

    public function newType(): void
    {
        $this->authorize('configure');
        $this->editingType = null;
        $this->typeForm = ['name' => '', 'description' => ''];
        $this->resetValidation();
        $this->showType = true;
    }

    public function editType(): void
    {
        $this->authorize('configure');
        $this->editingType = $this->current->id;
        $this->typeForm = ['name' => $this->current->name, 'description' => (string) $this->current->description];
        $this->resetValidation();
        $this->showType = true;
    }

    public function saveType(): void
    {
        $this->authorize('configure');
        $this->validate([
            'typeForm.name' => ['required', 'string', 'max:60', Rule::unique('item_types', 'name')->ignore($this->editingType)],
            'typeForm.description' => 'nullable|string|max:200',
        ], ['typeForm.name.unique' => 'Another type already has this name.'], ['typeForm.name' => 'name']);

        $type = ItemType::updateOrCreate(['id' => $this->editingType], [
            'name' => trim($this->typeForm['name']),
            'description' => $this->typeForm['description'] ?: null,
        ]);

        $this->selected = $type->id;
        $this->showType = false;
        $this->toast($this->editingType ? 'Type renamed.' : "{$type->name} created. Add its fields or groups below.");
        $this->forgetLists();
    }

    public function deleteType(): void
    {
        $this->authorize('configure');
        $type = $this->current;
        $type->delete();
        $this->selected = ItemType::orderBy('name')->value('id');
        $this->toast("{$type->name} deleted. Its items now have no type.");
        $this->forgetLists();
    }

    public function render()
    {
        return view('livewire.setup.item-types');
    }
}
