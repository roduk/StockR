<?php

namespace App\Livewire\Setup;

use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Models\Tag;
use App\Support\Features;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The tags items can carry, each with a colour and an optional icon. */
#[Layout('layouts.app')]
#[Title('Tags')]
class Tags extends Component
{
    use ReportsFailures, Toasts;

    public bool $showForm = false;

    public ?int $editing = null;

    public array $form = ['name' => '', 'colour' => 'grey', 'icon' => ''];

    public function mount(): void
    {
        abort_unless(Features::tags(), 404);
        $this->authorize('configure');
    }

    public function openNew(): void
    {
        $this->authorize('configure');
        $this->editing = null;
        $this->form = ['name' => '', 'colour' => 'grey', 'icon' => ''];
        $this->resetValidation();
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $this->authorize('configure');
        $tag = Tag::findOrFail($id);
        $this->editing = $tag->id;
        $this->form = ['name' => $tag->name, 'colour' => $tag->colour, 'icon' => (string) $tag->icon];
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('configure');
        $this->form['name'] = trim($this->form['name']);

        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:40', Rule::unique('tags', 'name')->ignore($this->editing)],
            'form.colour' => ['required', Rule::in(array_keys(Tag::COLOURS))],
            'form.icon' => ['nullable', Rule::in(array_keys(Tag::ICONS))],
        ], [
            'form.name.required' => 'Type the tag\'s name.',
            'form.name.unique' => 'That tag is already on the list.',
        ])['form'];

        $data['icon'] = $data['icon'] ?: null;
        $tag = $this->editing ? tap(Tag::findOrFail($this->editing))->update($data) : Tag::create($data);
        $tag->touchItems();

        $this->showForm = false;
        $this->toast($this->editing ? $tag->name.' saved.' : $tag->name.' added.');
    }

    public function delete(int $id): void
    {
        $this->authorize('configure');
        $tag = Tag::findOrFail($id);
        $tag->touchItems();
        $tag->items()->detach();
        $tag->delete();
        $this->toast("{$tag->name} removed.");
    }

    protected function validationAttributes(): array
    {
        return ['form.name' => 'name', 'form.colour' => 'colour', 'form.icon' => 'icon'];
    }

    public function render()
    {
        return view('livewire.setup.tags', [
            'tags' => Tag::withCount('items')->orderBy('name')->get(),
            'preview' => new Tag(['name' => $this->form['name'] ?: 'Preview', 'colour' => $this->form['colour'], 'icon' => $this->form['icon'] ?: null]),
        ]);
    }
}
