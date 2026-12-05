<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\NetworkCategory;
use App\Models\NetworkMovement;
use App\Models\NetworkPart;
use App\Models\NetworkStock;
use App\Models\OpticUnit;
use App\Models\Shelf;
use App\Models\Site;
use App\Models\User;
use App\Support\AskedFields;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The only writer of network_stocks.on_hand, the cable and optic counterpart
 * of StockLedger. Every change is a movement with an author; movements are
 * undone, never deleted.
 *
 * Cables are counted per shelf. Optics are recorded one by one by serial in
 * optic_units, and a shelf's optic count is the number of optics on it.
 */
class NetworkLedger
{
    /** Adds cables to a shelf, or takes them off it. */
    public function moveCables(NetworkPart $part, Site $site, ?Shelf $shelf, MovementType $type, int $quantity, User $user, ?string $reference = null, ?string $note = null, ?AskedFields $fields = null, array $values = []): NetworkMovement
    {
        $this->assertCable($part);
        $this->assertShelf($site, $shelf);

        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'Enter how many, 1 or more.']);
        }

        return DB::transaction(function () use ($part, $site, $shelf, $type, $quantity, $user, $reference, $note, $fields, $values) {
            $stock = $this->stockFor($part, $site, $shelf);
            $change = $type === MovementType::Out ? -$quantity : $quantity;

            if ($stock->on_hand + $change < 0) {
                throw ValidationException::withMessages(['quantity' => "Only {$stock->on_hand} on {$stock->shelfLabel()}."]);
            }

            $stock->on_hand += $change;
            $stock->save();

            $movement = $this->record((string) Str::uuid(), $stock, $user, $type, $change, ['reference' => $reference, 'note' => $note]);
            $fields?->store([$movement], $values);

            return $movement;
        });
    }

    /** A cable stock check: sets the count on one shelf. Returns null when it already matched. */
    public function countCables(NetworkPart $part, Site $site, ?Shelf $shelf, int $count, User $user, ?string $note = null, ?string $batch = null): ?NetworkMovement
    {
        $this->assertCable($part);
        $this->assertShelf($site, $shelf);

        if ($count < 0) {
            throw ValidationException::withMessages(['count' => 'A count cannot be below zero.']);
        }

        return DB::transaction(function () use ($part, $site, $shelf, $count, $user, $note, $batch) {
            $stock = $this->stockFor($part, $site, $shelf);
            $difference = $count - $stock->on_hand;
            $stock->forceFill(['on_hand' => $count, 'last_counted_at' => now()])->save();

            return $difference === 0 ? null : $this->record($batch ?? (string) Str::uuid(), $stock, $user, MovementType::Adjust, $difference, [
                'reference' => 'Stock check',
                'note' => $note,
            ]);
        });
    }

    /**
     * Records optics by serial on one shelf. A serial seen before and since
     * removed comes back as the same optic.
     *
     * @param  list<string>  $serials
     * @return Collection<int, NetworkMovement>
     */
    public function addOptics(NetworkPart $part, Site $site, ?Shelf $shelf, array $serials, User $user, ?string $reference = null, ?string $note = null, ?AskedFields $unitFields = null, array $unitValues = [], ?AskedFields $fields = null, array $values = []): Collection
    {
        $this->assertOptic($part);
        $this->assertShelf($site, $shelf);
        $serials = collect($serials)->map(fn ($serial) => OpticUnit::normalise((string) $serial))->filter()->unique()->values();

        if ($serials->isEmpty()) {
            throw ValidationException::withMessages(['serials' => 'Scan or type at least one serial.']);
        }

        return DB::transaction(function () use ($part, $site, $shelf, $serials, $user, $reference, $note, $unitFields, $unitValues, $fields, $values) {
            $taken = OpticUnit::with('shelf', 'site')->inStock()->whereIn('serial', $serials)->get();

            if ($taken->isNotEmpty()) {
                throw ValidationException::withMessages(['serials' => $taken->map(fn ($unit) => "{$unit->serial} is already recorded at {$unit->site->name} on {$unit->shelfLabel()}.")->join(' ')]);
            }

            $batch = (string) Str::uuid();
            $units = $serials->map(function (string $serial) use ($part, $site, $shelf, $user) {
                $unit = OpticUnit::firstOrNew(['serial' => $serial]);
                $unit->forceFill([
                    'network_part_id' => $part->id, 'site_id' => $site->id, 'shelf_id' => $shelf?->id,
                    'removed_at' => null, 'last_seen_at' => now(),
                ]);

                // An optic coming back keeps whoever first added it.
                if (! $unit->exists) {
                    $unit->forceFill(['created_by' => $user->id, 'created_by_name' => $user->name]);
                }

                $unit->save();

                return $unit;
            });

            $unitFields?->store($units, $unitValues);
            $stock = $this->recount($part, $site, $shelf);
            $after = $stock->on_hand - $units->count();

            $movements = $units->map(fn (OpticUnit $unit) => $this->record($batch, $stock, $user, MovementType::In, 1, [
                'optic_unit_id' => $unit->id, 'serial' => $unit->serial, 'reference' => $reference, 'note' => $note,
            ], ++$after));

            $fields?->store($movements, $values);

            return $movements;
        });
    }

    /**
     * Takes optics out of stock: checked out, or not found in a stock check.
     *
     * @param  Collection<int, OpticUnit>  $units
     * @return Collection<int, NetworkMovement>
     */
    public function removeOptics(Collection $units, User $user, ?string $reference = null, ?string $note = null, ?AskedFields $fields = null, array $values = [], MovementType $type = MovementType::Out, ?string $batch = null): Collection
    {
        if ($units->isEmpty()) {
            throw ValidationException::withMessages(['serials' => 'Choose at least one optic.']);
        }

        return DB::transaction(function () use ($units, $user, $reference, $note, $fields, $values, $type, $batch) {
            $batch ??= (string) Str::uuid();
            $movements = collect();

            foreach ($units->groupBy(fn ($unit) => $unit->network_part_id.'-'.$unit->site_id.'-'.$unit->shelf_id) as $group) {
                $first = $group->first();
                OpticUnit::whereKey($group->pluck('id'))->inStock()->update(['removed_at' => now()]);
                $stock = $this->recount($first->part, $first->site, $first->shelf);
                $after = $stock->on_hand + $group->count();

                foreach ($group as $unit) {
                    $movements->push($this->record($batch, $stock, $user, $type, -1, [
                        'optic_unit_id' => $unit->id, 'serial' => $unit->serial, 'reference' => $reference, 'note' => $note,
                    ], --$after));
                }
            }

            $fields?->store($movements, $values);

            return $movements;
        });
    }

    /**
     * Moves optics to another shelf at their site.
     *
     * @param  Collection<int, OpticUnit>  $units
     * @return Collection<int, NetworkMovement>
     */
    public function moveOptics(Collection $units, ?Shelf $shelf, User $user, ?string $note = null, ?string $batch = null): Collection
    {
        return DB::transaction(function () use ($units, $shelf, $user, $note, $batch) {
            $batch ??= (string) Str::uuid();
            $movements = collect();

            foreach ($units->filter(fn ($unit) => $unit->shelf_id !== $shelf?->id) as $unit) {
                $this->assertShelf($unit->site, $shelf);
                $from = $unit->shelf;
                $unit->forceFill(['shelf_id' => $shelf?->id, 'last_seen_at' => now()])->save();

                $left = $this->recount($unit->part, $unit->site, $from);
                $movements->push($this->record($batch, $left, $user, MovementType::Move, -1, ['optic_unit_id' => $unit->id, 'serial' => $unit->serial, 'note' => $note]));
                $arrived = $this->recount($unit->part, $unit->site, $shelf);
                $movements->push($this->record($batch, $arrived, $user, MovementType::Move, 1, ['optic_unit_id' => $unit->id, 'serial' => $unit->serial, 'note' => $note]));
            }

            return $movements;
        });
    }

    /**
     * An optics stock check on one shelf. Optics expected here and not
     * scanned are marked missing; optics scanned here but recorded on
     * another shelf, or marked missing before, are put here.
     *
     * @param  list<string>  $scanned
     * @return array{seen: int, missing: int, moved: int, found: int}
     */
    public function checkOptics(Site $site, ?Shelf $shelf, array $scanned, User $user, ?string $note = null): array
    {
        $this->assertShelf($site, $shelf);
        $scanned = collect($scanned)->map(fn ($serial) => OpticUnit::normalise((string) $serial))->filter()->unique();

        return DB::transaction(function () use ($site, $shelf, $scanned, $user, $note) {
            $batch = (string) Str::uuid();
            $expected = OpticUnit::with('part', 'site', 'shelf')->inStock()->where('site_id', $site->id)->where('shelf_id', $shelf?->id)->get();
            $known = OpticUnit::with('part', 'site', 'shelf')->whereIn('serial', $scanned)->get();

            $missing = $expected->reject(fn ($unit) => $scanned->contains($unit->serial));
            $seen = $expected->filter(fn ($unit) => $scanned->contains($unit->serial));
            $elsewhere = $known->filter(fn ($unit) => $unit->removed_at === null && ($unit->site_id !== $site->id || $unit->shelf_id !== $shelf?->id));
            $returned = $known->filter(fn ($unit) => $unit->removed_at !== null);

            if ($missing->isNotEmpty()) {
                $this->removeOptics($missing, $user, 'Stock check', $note ?? 'Not found on '.($shelf?->code ?? 'the site'), type: MovementType::Adjust, batch: $batch);
            }

            foreach ($elsewhere as $unit) {
                if ($unit->site_id !== $site->id) {
                    $this->removeOptics(collect([$unit]), $user, 'Stock check', 'Found at '.$site->name, type: MovementType::Adjust, batch: $batch);
                    $this->restore($unit->fresh(), $site, $shelf, $user, $batch);
                } else {
                    $this->moveOptics(collect([$unit]), $shelf, $user, 'Found in stock check', $batch);
                }
            }

            foreach ($returned as $unit) {
                $this->restore($unit, $site, $shelf, $user, $batch);
            }

            OpticUnit::whereKey($seen->pluck('id'))->update(['last_seen_at' => now()]);
            NetworkStock::where('site_id', $site->id)->where('shelf_id', $shelf?->id)
                ->whereHas('part', fn ($part) => $part->where('category', NetworkCategory::Optic))
                ->update(['last_counted_at' => now()]);

            return ['seen' => $seen->count(), 'missing' => $missing->count(), 'moved' => $elsewhere->count(), 'found' => $returned->count()];
        });
    }

    /** Puts back what a movement changed. Refused if it would take a shelf below zero. */
    public function reverse(NetworkMovement $movement, User $user): NetworkMovement
    {
        if (! $movement->isReversible()) {
            throw ValidationException::withMessages(['movement' => 'That change cannot be undone here.']);
        }

        return DB::transaction(function () use ($movement, $user) {
            $stock = NetworkStock::lockForUpdate()->findOrFail($movement->network_stock_id);

            if ($movement->optic_unit_id) {
                $unit = OpticUnit::findOrFail($movement->optic_unit_id);
                $here = $unit->site_id === $stock->site_id && $unit->shelf_id === $stock->shelf_id;

                if ($movement->quantity > 0 && ($unit->removed_at || ! $here)) {
                    throw ValidationException::withMessages(['movement' => "{$unit->serial} is no longer on {$stock->shelfLabel()}."]);
                }

                if ($movement->quantity < 0 && ! $unit->removed_at) {
                    throw ValidationException::withMessages(['movement' => "{$unit->serial} is back in stock already."]);
                }

                $unit->forceFill([
                    'removed_at' => $movement->quantity > 0 ? now() : null,
                    'site_id' => $stock->site_id,
                    'shelf_id' => $stock->shelf_id,
                ])->save();
                $stock = $this->recount($stock->part, $stock->site, $stock->shelf);
            } else {
                if ($stock->on_hand - $movement->quantity < 0) {
                    throw ValidationException::withMessages([
                        'movement' => 'Undoing that would take '.$movement->part->label().' on '.$movement->shelf_label.' below zero.',
                    ]);
                }

                $stock->on_hand -= $movement->quantity;
                $stock->save();
            }

            return $this->record((string) Str::uuid(), $stock, $user, MovementType::Reversal, -$movement->quantity, [
                'optic_unit_id' => $movement->optic_unit_id, 'serial' => $movement->serial, 'reverses_id' => $movement->id,
            ]);
        });
    }

    /** A removed optic, found again: back in stock on this shelf. */
    private function restore(OpticUnit $unit, Site $site, ?Shelf $shelf, User $user, string $batch): void
    {
        $unit->forceFill(['site_id' => $site->id, 'shelf_id' => $shelf?->id, 'removed_at' => null, 'last_seen_at' => now()])->save();
        $stock = $this->recount($unit->part, $site, $shelf);
        $this->record($batch, $stock, $user, MovementType::Adjust, 1, ['optic_unit_id' => $unit->id, 'serial' => $unit->serial, 'reference' => 'Stock check', 'note' => 'Found on '.($shelf?->code ?? 'the site')]);
    }

    private function stockFor(NetworkPart $part, Site $site, ?Shelf $shelf): NetworkStock
    {
        return NetworkStock::lockForUpdate()->firstOrCreate(
            ['network_part_id' => $part->id, 'site_id' => $site->id, 'shelf_id' => $shelf?->id],
        );
    }

    /** Sets a shelf's optic count from the optics on it. */
    private function recount(NetworkPart $part, Site $site, ?Shelf $shelf): NetworkStock
    {
        $stock = $this->stockFor($part, $site, $shelf);
        $stock->on_hand = OpticUnit::inStock()->where('network_part_id', $part->id)->where('site_id', $site->id)->where('shelf_id', $shelf?->id)->count();
        $stock->save();

        return $stock;
    }

    private function assertShelf(Site $site, ?Shelf $shelf): void
    {
        if ($shelf && $shelf->room->site_id !== $site->id) {
            throw ValidationException::withMessages(['shelf' => "Shelf {$shelf->code} is not at {$site->name}."]);
        }

        if (! $shelf && ! $site->is_mobile) {
            throw ValidationException::withMessages(['shelf' => "Choose a shelf at {$site->name}."]);
        }
    }

    private function assertCable(NetworkPart $part): void
    {
        abort_unless($part->category === NetworkCategory::Cable, 404);
    }

    private function assertOptic(NetworkPart $part): void
    {
        abort_unless($part->category === NetworkCategory::Optic, 404);
    }

    private function record(string $batch, NetworkStock $stock, User $user, MovementType $type, int $quantity, array $attributes = [], ?int $after = null): NetworkMovement
    {
        return NetworkMovement::create([
            'batch' => $batch,
            'network_part_id' => $stock->network_part_id,
            'network_stock_id' => $stock->id,
            'site_id' => $stock->site_id,
            'user_id' => $user->id,
            'user_name' => $user->name,
            'type' => $type,
            'quantity' => $quantity,
            'on_hand_after' => $after ?? $stock->on_hand,
            'shelf_label' => $stock->shelfLabel(),
            'created_at' => now(),
            ...$attributes,
        ]);
    }
}
