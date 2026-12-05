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
 * Field groups: named, reusable sets of fields. Add a group to several item
 * types and it shows as its own section on their item form; edit the group
 * once and every type that uses it follows.
 */
#[Layout('layouts.app')]
#[Title('Field groups')]
class FieldGroups extends Component
{
    use ManagesFieldList, ReportsFailures, Toasts;

    #[Url(as: 'group', except: null)]
    public ?int $selected = null;

    public bool $showGroup = false;

    public ?int $editingGroup = null;

    public array $groupForm = ['name' => '', 'header' => '', 'description' => ''];

    public function mount(): void
    {
        $this->selected ??= FieldGroup::orderBy('name')->value('id');
    }

    #[Computed]
    public function groups()
    {
        return FieldGroup::withCount(['fieldList', 'itemTypes'])->orderBy('name')->get();
    }

    #[Computed]
    public function current(): ?FieldGroup
    {
        return $this->selected ? FieldGroup::with(['fieldList', 'itemTypes'])->find($this->selected) : null;
    }

    protected function owner(): ?Model
    {
        return $this->current;
    }

    /** A field may join the group only if no type using the group already has it. */
    protected function conflict(CustomField $field): ?string
    {
        if ($this->current->fieldList->contains('custom_field_id', $field->id)) {
            return "{$field->label} is already in {$this->current->name}.";
        }

        $clash = $this->current->itemTypes->first(fn (ItemType $type) => $type->load('fieldList')->fieldIds()->contains($field->id));

        return $clash ? "{$field->label} is already on {$clash->name}, which uses this group. Remove it from {$clash->name} first." : null;
    }

    /** Within a group, a field may only depend on another field of the same group. */
    protected function conditionCandidates(): Collection
    {
        return $this->current->fieldList;
    }

    protected function forgetLists(): void
    {
        unset($this->current, $this->available, $this->groups, $this->editedEntry);
    }

    public function choose(int $id): void
    {
        $this->selected = $id;
        $this->forgetLists();
    }

    public function newGroup(): void
    {
        $this->authorize('configure');
        $this->editingGroup = null;
        $this->groupForm = ['name' => '', 'header' => '', 'description' => ''];
        $this->resetValidation();
        $this->showGroup = true;
    }

    public function editGroup(): void
    {
        $this->authorize('configure');
        $this->editingGroup = $this->current->id;
        $this->groupForm = [
            'name' => $this->current->name,
            'header' => (string) $this->current->header,
            'description' => (string) $this->current->description,
        ];
        $this->resetValidation();
        $this->showGroup = true;
    }

    public function saveGroup(): void
    {
        $this->authorize('configure');
        $this->validate([
            'groupForm.name' => ['required', 'string', 'max:60', Rule::unique('field_groups', 'name')->ignore($this->editingGroup)],
            'groupForm.header' => 'nullable|string|max:80',
            'groupForm.description' => 'nullable|string|max:200',
        ], ['groupForm.name.unique' => 'Another group already has this name.'], [
            'groupForm.name' => 'name', 'groupForm.header' => 'header', 'groupForm.description' => 'description',
        ]);

        $group = FieldGroup::updateOrCreate(['id' => $this->editingGroup], [
            'name' => trim($this->groupForm['name']),
            'header' => $this->groupForm['header'] ?: null,
            'description' => $this->groupForm['description'] ?: null,
        ]);

        $this->selected = $group->id;
        $this->showGroup = false;
        $this->toast($this->editingGroup ? 'Group saved.' : "{$group->name} created. Add its fields below, then add the group to item types.");
        $this->forgetLists();
    }

    public function deleteGroup(): void
    {
        $this->authorize('configure');
        $group = $this->current;
        $group->delete();
        $this->selected = FieldGroup::orderBy('name')->value('id');
        $this->toast("{$group->name} deleted and removed from every item type.");
        $this->forgetLists();
    }

    public function render()
    {
        return view('livewire.setup.field-groups');
    }
}
