<?php

namespace App\Livewire;

use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Models\ApiKey;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Admins make the keys other systems use for the API, and choose what each one may do. */
#[Layout('layouts.app')]
#[Title('API keys')]
class ApiKeys extends Component
{
    use ReportsFailures, Toasts;

    public bool $showForm = false;

    public ?int $editing = null;

    public string $name = '';

    /** @var array<string, string> permission => allow or deny */
    public array $access = [];

    public bool $showSecret = false;

    public ?string $secret = null;

    public function mount(): void
    {
        $this->authorize('manage');
    }

    public function openNew(): void
    {
        $this->authorize('manage');
        $this->editing = null;
        $this->name = '';
        $this->access = $this->accessFor([]);
        $this->resetValidation();
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $this->authorize('manage');
        $key = ApiKey::findOrFail($id);
        $this->editing = $key->id;
        $this->name = $key->name;
        $this->access = $this->accessFor($key->permissions);
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('manage');
        $this->name = trim($this->name);

        $this->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('api_keys', 'name')->ignore($this->editing)],
            'access' => ['array'],
            'access.*' => [Rule::in(['allow', 'deny'])],
        ], [
            'name.required' => 'Name the key after the system that will use it.',
            'name.unique' => 'Another key already has that name.',
        ]);

        $allowed = array_keys(array_filter($this->access, fn ($choice) => $choice === 'allow'));

        if ($this->editing) {
            $key = ApiKey::findOrFail($this->editing);
            $key->update(['name' => $this->name]);
            $key->grant($allowed);
            $this->showForm = false;
            $this->toast($key->name.' saved.');

            return;
        }

        [$key, $secret] = ApiKey::issue($this->name, $allowed, auth()->user());
        $this->showForm = false;
        $this->secret = $secret;
        $this->showSecret = true;
        $this->toast($key->name.' made.');
    }

    public function closeSecret(): void
    {
        $this->secret = null;
        $this->showSecret = false;
    }

    public function delete(int $id): void
    {
        $this->authorize('manage');
        $key = ApiKey::findOrFail($id);
        $key->delete();
        $this->toast($key->name.' deleted. Systems using it are refused from now on.');
    }

    protected function validationAttributes(): array
    {
        return collect(ApiKey::PERMISSIONS)->mapWithKeys(fn ($label, $permission) => ["access.{$permission}" => strtolower($label)])->all();
    }

    /** @return array<string, string> */
    private function accessFor(array $allowed): array
    {
        return collect(ApiKey::PERMISSIONS)->map(fn ($label, $permission) => in_array($permission, $allowed, true) ? 'allow' : 'deny')->all();
    }

    public function render()
    {
        return view('livewire.api-keys', [
            'keys' => ApiKey::orderBy('name')->get(),
            'permissions' => ApiKey::PERMISSIONS,
        ]);
    }
}
