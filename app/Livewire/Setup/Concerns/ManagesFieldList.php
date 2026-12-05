<?php

namespace App\Livewire\Setup\Concerns;

use App\Enums\FieldType;
use App\Models\CustomField;
use App\Models\FieldGroupField;
use App\Models\ItemTypeField;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

/**
 * Editing an ordered field list with per-field rules. Item types and field
 * groups both use it; each says whose list it is and what may be added.
 */
trait ManagesFieldList
{
    public bool $showEntry = false;

    public ?int $editingEntry = null;

    public array $entryForm = [];

    /** The item type or field group being edited. */
    abstract protected function owner(): ?Model;

    /** Why a field cannot join this list, or null when it can. */
    abstract protected function conflict(CustomField $field): ?string;

    /** Fields another entry in this list may depend on for its show-when rule. */
    abstract protected function conditionCandidates(): Collection;

    abstract protected function forgetLists(): void;

    #[Computed]
    public function available()
    {
        return $this->owner()
            ? CustomField::where('describes', 'part')->orderBy('label')->get()->reject(fn ($field) => $this->conflict($field) !== null)->values()
            : collect();
    }

    public function addField(int $fieldId): void
    {
        $this->authorize('configure');
        $field = CustomField::where('describes', 'part')->findOrFail($fieldId);

        if ($message = $this->conflict($field)) {
            $this->toast($message, 'error');

            return;
        }

        $this->owner()->fieldList()->create([
            'custom_field_id' => $field->id,
            'position' => (int) $this->owner()->fieldList()->max('position') + 1,
        ]);
        $this->toast($field->label.' added.');
        $this->forgetLists();
    }

    #[On('field-saved')]
    public function fieldSaved(string $message): void
    {
        $this->toast($message);
        $this->forgetLists();
    }

    public function removeEntry(int $entryId): void
    {
        $this->authorize('configure');
        $entry = $this->entry($entryId);
        $label = $entry instanceof ItemTypeField && $entry->isGroup() ? 'The '.$entry->group->name.' group' : $entry->label();
        $entry->delete();
        $this->toast($label.' removed. Values already saved on items are kept until they are next edited.');
        $this->renumber();
    }

    /** Called by wire:sort when a row is dragged to a new position. */
    public function reorder(int $entryId, int $position): void
    {
        $this->authorize('configure');
        $ids = $this->owner()->fieldList()->pluck('id')->reject(fn ($id) => $id === $entryId)->values()->all();
        array_splice($ids, max(0, $position), 0, [$entryId]);
        $this->renumber($ids);
    }

    public function move(int $entryId, int $by): void
    {
        $ids = $this->owner()->fieldList()->pluck('id')->all();
        $from = array_search($entryId, $ids, true);
        $this->reorder($entryId, max(0, min(count($ids) - 1, $from + $by)));
    }

    private function renumber(?array $ids = null): void
    {
        $model = $this->owner()->fieldList()->getRelated();
        $ids ??= $this->owner()->fieldList()->pluck('id')->all();

        DB::transaction(function () use ($ids, $model) {
            foreach (array_values($ids) as $position => $id) {
                $model->newQuery()->whereKey($id)->update(['position' => $position]);
            }
        });

        $this->forgetLists();
    }

    public function editEntry(int $entryId): void
    {
        $this->authorize('configure');
        $entry = $this->entry($entryId);
        abort_if($entry instanceof ItemTypeField && $entry->isGroup(), 404);

        $this->editingEntry = $entry->id;
        $this->entryForm = [
            'label_override' => (string) $entry->label_override,
            'hint_override' => (string) $entry->hint_override,
            'mandatory' => $entry->mandatory,
            'unique_per_type' => $entry->unique_per_type,
            'hidden_if_empty' => $entry->hidden_if_empty,
            'visible_when_field_id' => (string) $entry->visible_when_field_id,
            'visible_when_operator' => $entry->visible_when_operator ?? 'equals',
            'visible_when_value' => (string) $entry->visible_when_value,
        ];
        $this->resetValidation();
        $this->showEntry = true;
    }

    public function saveEntry(): void
    {
        $this->authorize('configure');
        $entry = $this->entry($this->editingEntry);
        $conditional = $this->entryForm['visible_when_field_id'] !== '';
        $needsValue = $conditional && in_array($this->entryForm['visible_when_operator'], ['equals', 'not_equals'], true);

        $this->validate([
            'entryForm.label_override' => 'nullable|string|max:80',
            'entryForm.hint_override' => 'nullable|string|max:200',
            'entryForm.visible_when_field_id' => ['nullable', Rule::in($this->conditionCandidates()->pluck('custom_field_id')->reject(fn ($id) => $id === $entry->custom_field_id))],
            'entryForm.visible_when_operator' => ['required', Rule::in(array_keys(FieldType::OPERATORS))],
            'entryForm.visible_when_value' => $needsValue ? 'required|string|max:120' : 'nullable',
        ], ['entryForm.visible_when_value.required' => 'Enter the value to compare against.'], ['entryForm.visible_when_field_id' => 'field']);

        $entry->update([
            'label_override' => $this->entryForm['label_override'] ?: null,
            'hint_override' => $this->entryForm['hint_override'] ?: null,
            'mandatory' => (bool) $this->entryForm['mandatory'],
            'unique_per_type' => (bool) $this->entryForm['unique_per_type'],
            'hidden_if_empty' => (bool) $this->entryForm['hidden_if_empty'],
            'visible_when_field_id' => $conditional ? (int) $this->entryForm['visible_when_field_id'] : null,
            'visible_when_operator' => $conditional ? $this->entryForm['visible_when_operator'] : null,
            'visible_when_value' => $needsValue ? $this->entryForm['visible_when_value'] : null,
        ]);

        $this->showEntry = false;
        $this->toast('Saved the rules for '.$entry->field->label.'.');
        $this->forgetLists();
    }

    #[Computed]
    public function editedEntry(): ItemTypeField|FieldGroupField|null
    {
        return $this->editingEntry ? $this->owner()?->fieldList()->getRelated()->newQuery()->with('field')->find($this->editingEntry) : null;
    }

    /** The field chosen as the show-when condition, so the value box can offer its options. */
    #[Computed]
    public function conditionField(): ?CustomField
    {
        return ($id = $this->entryForm['visible_when_field_id'] ?? '') !== '' ? CustomField::find($id) : null;
    }

    /** Fields the edited entry may depend on, for the rules dialog. */
    public function conditionOptions(): Collection
    {
        $entry = $this->editedEntry;

        return $entry ? $this->conditionCandidates()->reject(fn ($candidate) => $candidate->custom_field_id === $entry->custom_field_id)->values() : collect();
    }

    private function entry(int $entryId): ItemTypeField|FieldGroupField
    {
        return $this->owner()->fieldList()->with('field')->findOrFail($entryId);
    }
}
