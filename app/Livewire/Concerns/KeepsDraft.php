<?php

namespace App\Livewire\Concerns;

use ReflectionProperty;

/**
 * Unsaved work kept in the browser (resources/js/draft.js). The page names
 * the properties worth keeping; this takes them back on the next visit and
 * clears the browser copy once the work is saved.
 */
trait KeepsDraft
{
    /** @return list<string> */
    abstract public function draftFields(): array;

    /** Unique per person and per thing being worked on. */
    abstract protected function draftName(): string;

    public function draftKey(): string
    {
        return auth()->id().':'.$this->draftName();
    }

    /** Takes back kept fields, of the same shape only. Saving still validates them. */
    public function restoreDraft(array $data): void
    {
        foreach ($this->draftFields() as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = $data[$field];
            $type = (new ReflectionProperty($this, $field))->getType();
            $fits = $value === null ? $type->allowsNull() : get_debug_type($value) === $type->getName();

            if (! $fits) {
                continue;
            }

            // A form array keeps its own keys; an id-keyed list is taken whole.
            $current = $this->{$field};
            $isForm = is_array($current) && $current !== [] && array_filter(array_keys($current), 'is_string') === array_keys($current);
            $this->{$field} = $isForm ? array_replace($current, array_intersect_key($value, $current)) : $value;
        }

        $this->draftRestored();
    }

    public function discardDraft()
    {
        return $this->redirect(request()->header('Referer') ?? url()->current());
    }

    protected function draftRestored(): void
    {
        //
    }

    protected function forgetDraft(): void
    {
        $this->dispatch('draft-clear', key: $this->draftKey());
    }
}
