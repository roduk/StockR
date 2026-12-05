<?php

namespace App\Livewire\Network\Concerns;

use App\Enums\NetworkCategory;
use App\Models\NetworkPart;
use App\Models\OpticUnit;
use App\Services\NetworkLedger;
use App\Support\AskedFields;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/**
 * The add optics dialog: an optic type, a shelf, serials scanned or typed
 * one after another (or pasted as a list), each optic's own fields, and the
 * fields asked for optics coming in.
 */
trait AddsOptics
{
    public bool $showAdd = false;

    public array $addForm = ['part' => '', 'shelf' => '', 'serial' => '', 'reference' => '', 'note' => ''];

    /** @var list<string> */
    public array $serials = [];

    /** Each optic's own fields, applied to every optic in the list. */
    public array $unitFields = [];

    /** Fields asked for optics coming in. */
    public array $addAsked = [];

    public function openAdd(?int $partId = null, ?string $shelf = null, ?string $serial = null): void
    {
        $this->authorize('move-stock');
        $this->resetErrorBag();
        $partId ??= $this->defaultAddPart();
        $this->addForm = [
            'part' => (string) ($partId ?? ''),
            'shelf' => $shelf ?? $this->busiestShelf($partId),
            'serial' => '', 'reference' => '', 'note' => '',
        ];
        $this->serials = $serial ? [OpticUnit::normalise($serial)] : [];
        $this->unitFields = AskedFields::forOptics('unitFields')->defaults();
        $this->addAsked = $this->addFields()->defaults();
        unset($this->takenSerials);
        $this->showAdd = true;
    }

    /** The optic type a page starts the dialog on; none on the overview. */
    protected function defaultAddPart(): ?int
    {
        return null;
    }

    /** The shelf holding most of a type here, or loose on a site without rooms. */
    private function busiestShelf(?int $partId): string
    {
        if ($this->site->is_mobile) {
            return 'loose';
        }

        $shelf = $partId ? OpticUnit::inStock()->where('network_part_id', $partId)->where('site_id', $this->site->id)
            ->selectRaw('shelf_id, count(*) as held')->groupBy('shelf_id')->orderByDesc('held')->value('shelf_id') : null;

        return (string) ($shelf ?? '');
    }

    /** Enter in the serial box adds what was typed; a pasted list adds every line. */
    public function addSerial(): void
    {
        $typed = preg_split('/[\s,;]+/', (string) $this->addForm['serial'], -1, PREG_SPLIT_NO_EMPTY);

        foreach ($typed as $serial) {
            $serial = OpticUnit::normalise($serial);

            if (strlen($serial) > 80) {
                $this->addError('serials', 'Serials are 80 characters or fewer.');

                continue;
            }

            if (! in_array($serial, $this->serials, true)) {
                $this->serials[] = $serial;
            }
        }

        $this->addForm['serial'] = '';
        $this->resetErrorBag('serials');
        unset($this->takenSerials);
    }

    public function dropSerial(string $serial): void
    {
        $this->serials = array_values(array_diff($this->serials, [$serial]));
        unset($this->takenSerials);
    }

    /** Serials in the list that are already in stock somewhere, with where. */
    #[Computed]
    public function takenSerials(): Collection
    {
        return OpticUnit::with('site', 'shelf')->inStock()->whereIn('serial', $this->serials)->get()->keyBy('serial');
    }

    #[Computed]
    public function opticTypes(): Collection
    {
        return NetworkPart::where('category', NetworkCategory::Optic)->with('kind', 'speed', 'reach', 'manufacturer')->get()
            ->sort(fn ($a, $b) => strnatcasecmp($a->sortKey(), $b->sortKey()))->values();
    }

    public function addFields(): AskedFields
    {
        return AskedFields::on('optics.in', 'addAsked');
    }

    public function saveAdd(NetworkLedger $ledger): mixed
    {
        $this->authorize('move-stock');

        if (trim((string) $this->addForm['serial']) !== '') {
            $this->addSerial();
        }

        $unitFields = AskedFields::forOptics('unitFields');
        $fields = $this->addFields();

        $this->validate([
            'addForm.part' => 'required|integer',
            'addForm.shelf' => $this->site->is_mobile ? 'nullable' : 'required',
            'addForm.reference' => 'nullable|string|max:160',
            'addForm.note' => 'nullable|string|max:1000',
            'serials' => 'required|array|min:1',
            ...$unitFields->rules(),
            ...$fields->rules(),
        ], [
            'addForm.part.required' => 'Choose the optic type.',
            'addForm.shelf.required' => 'Choose the shelf they go on.',
            'serials.required' => 'Scan or type at least one serial.',
        ], [...$unitFields->attributes(), ...$fields->attributes()]);

        if ($this->takenSerials->isNotEmpty()) {
            $this->addError('serials', 'Take out the serials already in stock first.');

            return null;
        }

        $part = NetworkPart::where('category', NetworkCategory::Optic)->with('kind', 'speed', 'reach', 'manufacturer')->findOrFail((int) $this->addForm['part']);
        $shelf = $this->siteShelf($this->addForm['shelf']);

        try {
            $movements = $ledger->addOptics($part, $this->site, $shelf, $this->serials, auth()->user(),
                $this->addForm['reference'] ?: null, $this->addForm['note'] ?: null, $unitFields, $this->unitFields, $fields, $this->addAsked);
        } catch (ValidationException $exception) {
            $this->addError('serials', collect($exception->errors())->flatten()->first());

            return null;
        }

        $this->showAdd = false;
        $this->serials = [];

        return $this->opticsAdded($part, $movements->count(), $shelf?->code ?? 'loose');
    }

    /** After optics are added: a notice, or a visit to the type's page. */
    abstract protected function opticsAdded(NetworkPart $part, int $count, string $shelf): mixed;
}
