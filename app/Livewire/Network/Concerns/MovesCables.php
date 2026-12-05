<?php

namespace App\Livewire\Network\Concerns;

use App\Enums\MovementType;
use App\Enums\NetworkCategory;
use App\Models\NetworkPart;
use App\Models\NetworkStock;
use App\Services\NetworkLedger;
use App\Support\AskedFields;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/**
 * The add or remove cables dialog: the cable chosen by kind, length, colour
 * and connector, one shelf, how many, and the movement fields set up for
 * cables going in or out.
 */
trait MovesCables
{
    public bool $showMove = false;

    public array $moveForm = [
        'part' => '', 'kind' => '', 'length' => '', 'colour' => '', 'connector' => '',
        'direction' => 'out', 'shelf' => '', 'quantity' => '1', 'reference' => '', 'note' => '',
    ];

    /** The order the dialog narrows a cable down by. */
    private const CABLE_STEPS = ['kind', 'length', 'colour', 'connector'];

    public array $asked = [];

    public function openMove(?int $partId = null, string $direction = 'out'): void
    {
        $this->authorize('move-stock');
        $this->resetErrorBag();
        $part = $partId ? $this->cableLines->firstWhere('id', $partId) : null;
        $this->moveForm = [
            'part' => '', 'kind' => (string) ($part?->kind_id ?? $this->defaultMoveKind() ?? ''), 'length' => '', 'colour' => '', 'connector' => '',
            'direction' => $direction === 'in' ? 'in' : 'out', 'shelf' => '', 'quantity' => '1', 'reference' => '', 'note' => '',
        ];

        if ($part) {
            $this->moveForm = array_replace($this->moveForm, $this->stepValues($part), ['part' => (string) $part->id]);
        } else {
            $this->narrowCable();
        }

        $this->moveForm['shelf'] = $this->suggestedShelf();
        $this->asked = $this->cableFields()->defaults();
        $this->showMove = true;
    }

    /** The kind a page starts the dialog on; none on the overview. */
    protected function defaultMoveKind(): ?int
    {
        return null;
    }

    public function updatedMoveForm($value, string $key): void
    {
        // Changing one step clears the steps after it, then narrows again.
        if (in_array($key, self::CABLE_STEPS, true)) {
            foreach (array_slice(self::CABLE_STEPS, array_search($key, self::CABLE_STEPS, true) + 1) as $later) {
                $this->moveForm[$later] = '';
            }

            $this->narrowCable();
            $key = 'part';
        }

        if (in_array($key, ['part', 'direction'], true)) {
            $this->moveForm['shelf'] = $this->suggestedShelf();
            $this->asked = array_replace($this->cableFields()->defaults(), array_intersect_key($this->asked, $this->cableFields()->defaults()));
        }

        unset($this->moveSources, $this->cableChoices);
    }

    /** Going out, the shelf holding most of the line; going in, that too, or the site's only option. */
    private function suggestedShelf(): string
    {
        unset($this->moveSources);
        $best = $this->moveSources->first();

        return $best ? (string) ($best->shelf_id ?? 'loose') : ($this->site->is_mobile ? 'loose' : '');
    }

    /** Shelves at this site holding the chosen line, most first. */
    #[Computed]
    public function moveSources(): Collection
    {
        if (! $this->moveForm['part']) {
            return collect();
        }

        return NetworkStock::with('shelf.room')
            ->where('network_part_id', (int) $this->moveForm['part'])
            ->where('site_id', $this->site->id)
            ->where('on_hand', '>', 0)
            ->orderByDesc('on_hand')
            ->get();
    }

    /** A line's value at each step: "4" for an option id, "2.5" for a length, "none" for no colour. */
    private function stepValues(NetworkPart $part): array
    {
        return [
            'kind' => (string) $part->kind_id,
            'length' => rtrim(rtrim((string) $part->length_m, '0'), '.'),
            'colour' => (string) ($part->colour_id ?? 'none'),
            'connector' => (string) $part->connector_id,
        ];
    }

    /** Lines matching the steps chosen so far, up to (not including) one step. */
    private function linesMatching(?string $until = null): Collection
    {
        $chosen = [];

        foreach (self::CABLE_STEPS as $step) {
            if ($step === $until) {
                break;
            }

            if ($this->moveForm[$step] !== '') {
                $chosen[$step] = $this->moveForm[$step];
            }
        }

        return $this->cableLines->filter(fn ($part) => array_intersect_assoc($chosen, $this->stepValues($part)) === $chosen)->values();
    }

    /** Fills any step left with one choice, and settles on a line once only one matches. */
    private function narrowCable(): void
    {
        foreach (array_slice(self::CABLE_STEPS, 1) as $step) {
            if ($this->moveForm[$step] === '') {
                $options = $this->linesMatching($step)->map(fn ($part) => $this->stepValues($part)[$step])->unique();

                if ($options->count() === 1) {
                    $this->moveForm[$step] = $options->first();
                }
            }
        }

        $matches = $this->linesMatching();
        $complete = collect(self::CABLE_STEPS)->every(fn ($step) => $this->moveForm[$step] !== '');
        $this->moveForm['part'] = $complete && $matches->count() === 1 ? (string) $matches->first()->id : '';
    }

    /**
     * The choices at each step, given the steps before it.
     *
     * @return array<string, Collection<int, array{value: string, label: string}>>
     */
    #[Computed]
    public function cableChoices(): array
    {
        $choices = [];

        foreach (self::CABLE_STEPS as $step) {
            $choices[$step] = $this->linesMatching($step)
                ->map(fn ($part) => ['value' => $this->stepValues($part)[$step], 'label' => match ($step) {
                    'kind' => $part->kind->name,
                    'length' => $part->lengthLabel(),
                    'colour' => $part->colour?->name ?? 'No colour',
                    'connector' => $part->connector?->name,
                }])
                ->unique('value')
                ->sortBy(fn ($choice) => $step === 'length' ? sprintf('%09.2f', (float) $choice['value']) : $choice['label'], SORT_NATURAL | SORT_FLAG_CASE)
                ->values();
        }

        return $choices;
    }

    #[Computed]
    public function cableLines(): Collection
    {
        return NetworkPart::where('category', NetworkCategory::Cable)
            ->with('kind', 'colour', 'connector')
            ->get()
            ->sort(fn ($a, $b) => strnatcasecmp($a->sortKey(), $b->sortKey()))
            ->values();
    }

    public function cableFields(): AskedFields
    {
        return AskedFields::on('cables.'.($this->moveForm['direction'] === 'in' ? 'in' : 'out'));
    }

    public function saveMove(NetworkLedger $ledger): void
    {
        $this->authorize('move-stock');
        $fields = $this->cableFields();

        $this->validate([
            'moveForm.part' => 'required|integer',
            'moveForm.direction' => 'required|in:in,out',
            'moveForm.shelf' => $this->site->is_mobile ? 'nullable' : 'required',
            'moveForm.quantity' => 'required|integer|min:1|max:100000',
            'moveForm.reference' => 'nullable|string|max:160',
            'moveForm.note' => 'nullable|string|max:1000',
            ...$fields->rules(),
        ], [
            'moveForm.part.required' => 'Choose the kind, length, colour and connector.',
            'moveForm.shelf.required' => 'Choose a shelf.',
        ], [
            'moveForm.quantity' => 'how many', 'moveForm.reference' => 'reference', 'moveForm.note' => 'note',
            ...$fields->attributes(),
        ]);

        $part = NetworkPart::where('category', NetworkCategory::Cable)->with('kind', 'colour', 'connector')->findOrFail((int) $this->moveForm['part']);
        $shelf = $this->siteShelf($this->moveForm['shelf']);
        $type = $this->moveForm['direction'] === 'in' ? MovementType::In : MovementType::Out;

        try {
            $movement = $ledger->moveCables($part, $this->site, $shelf, $type, (int) $this->moveForm['quantity'], auth()->user(),
                $this->moveForm['reference'] ?: null, $this->moveForm['note'] ?: null, $fields, $this->asked);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $this->addError('moveForm.'.($key === 'quantity' ? 'quantity' : 'shelf'), $messages[0]);
            }

            return;
        }

        $this->showMove = false;
        $this->toast(($type === MovementType::In ? 'Added ' : 'Removed ').abs($movement->quantity).' × '.$part->label().($type === MovementType::In ? ' to ' : ' from ').$movement->shelf_label.'. Now '.$movement->on_hand_after.' there.');
        $this->refreshScreen();
    }
}
