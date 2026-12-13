<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Mail\OutOfStockMail;
use App\Models\Item;
use App\Models\Movement;
use App\Models\Reservation;
use App\Models\Site;
use App\Models\StockLevel;
use App\Models\StockPlace;
use App\Models\User;
use App\Support\AskedFields;
use App\Support\Place;
use App\Support\Problems;
use App\Support\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Every change to an in-stock count goes through here, so each one leaves a
 * movement with an author. Movements are undone, never deleted.
 *
 * Stock sits in places (a shelf, a container or a room) and each place has its own
 * count. A part's stock level holds the site total, kept equal to the sum
 * of its places, and names the place holding the most.
 */
class StockLedger
{
    /** @var list<StockLevel> */
    private array $emptied = [];

    /**
     * @param  array<int, int|array{quantity: int, place?: ?string}>  $lines  item id => quantity, or quantity and a place token
     * @return Collection<int, Movement>
     */
    public function checkIn(Site $site, User $user, array $lines, ?string $reference, ?string $note, ?AskedFields $fields = null, array $values = []): Collection
    {
        return $this->run(function (string $batch) use ($site, $user, $lines, $reference, $note, $fields, $values) {
            $movements = collect($lines)
                ->map(fn ($line) => is_array($line) ? $line : ['quantity' => (int) $line])
                ->filter(fn ($line) => $line['quantity'] > 0)
                ->map(function ($line, $itemId) use ($site, $user, $batch, $reference, $note) {
                    $level = $this->levelFor(Item::findOrFail($itemId), $site);
                    $place = $this->placeFor($level, isset($line['place']) && $line['place'] !== null ? Place::fromToken($line['place'], $site) : $this->defaultPlace($level, $site));
                    $place->on_hand += $line['quantity'];
                    $place->save();
                    $this->sync($level);

                    return $this->record($batch, $level, $place, $user, MovementType::In, $line['quantity'], [
                        'to_label' => $place->code(),
                        'reference' => $reference,
                        'note' => $note,
                    ]);
                })->values();

            $fields?->store($movements, $values);

            return $movements;
        });
    }

    /**
     * @param  array<int, int|array{quantity: int, place?: ?int}>  $lines  item id => quantity, or quantity and a stock place id
     * @return Collection<int, Movement>
     */
    public function checkOut(Site $site, User $user, array $lines, ?string $reference, ?string $note, ?AskedFields $fields = null, array $values = []): Collection
    {
        return $this->run(function (string $batch) use ($site, $user, $lines, $reference, $note, $fields, $values) {
            $movements = collect($lines)
                ->map(fn ($line) => is_array($line) ? $line : ['quantity' => (int) $line])
                ->filter(fn ($line) => $line['quantity'] > 0)
                ->map(function ($line, $itemId) use ($site, $user, $batch, $reference, $note) {
                    $item = Item::findOrFail($itemId);
                    $level = $this->levelFor($item, $site);
                    $place = isset($line['place']) && $line['place']
                        ? $level->places()->lockForUpdate()->findOrFail($line['place'])
                        : $level->places()->lockForUpdate()->orderByDesc('on_hand')->orderBy('id')->first();

                    if (! $place || $line['quantity'] > $place->on_hand) {
                        throw ValidationException::withMessages([
                            "lines.{$itemId}" => 'Only '.($place?->on_hand ?? 0)." {$item->name} in stock at ".($place?->code() ?? $site->name).'.',
                        ]);
                    }

                    $this->refuseReserved($level, $line['quantity'], "lines.{$itemId}");

                    $place->on_hand -= $line['quantity'];
                    $place->save();
                    $this->sync($level);

                    return $this->record($batch, $level, $place, $user, MovementType::Out, -$line['quantity'], [
                        'from_label' => $place->code(),
                        'reference' => $reference,
                        'note' => $note,
                    ]);
                })->values();

            $fields?->store($movements, $values);

            return $movements;
        });
    }

    /**
     * Record counted quantities from a stock check. Each difference is
     * written as a Count movement; every place counted gets today's date.
     *
     * @param  array<int, int>  $counts  stock place id => counted quantity
     * @return Collection<int, Movement> the movements for places that changed
     */
    public function stockCheck(User $user, array $counts, ?string $note = null): Collection
    {
        return $this->run(function (string $batch) use ($user, $counts, $note) {
            $movements = collect();

            foreach ($counts as $placeId => $counted) {
                $place = StockPlace::lockForUpdate()->findOrFail($placeId);
                $level = $place->level;
                $difference = (int) $counted - $place->on_hand;
                $place->forceFill(['on_hand' => (int) $counted, 'last_counted_at' => now()])->save();
                $this->sync($level);

                if ($difference !== 0) {
                    $movements->push($this->record($batch, $level, $place, $user, MovementType::Adjust, $difference, [
                        'from_label' => $place->code(),
                        'reference' => 'Stock check',
                        'note' => $note,
                    ]));
                }
            }

            return $movements;
        });
    }

    /** Opening quantity for a new item, written as a Count so it has an author. */
    public function open(StockLevel $level, User $user, int $quantity, ?Place $where = null): ?Movement
    {
        if ($quantity <= 0) {
            return null;
        }

        return $this->run(function (string $batch) use ($level, $user, $quantity, $where) {
            $place = $this->placeFor($level, $where ?? $this->defaultPlace($level, $level->site));
            $place->forceFill(['on_hand' => $place->on_hand + $quantity, 'last_counted_at' => now()])->save();
            $this->sync($level);

            return $this->record($batch, $level, $place, $user, MovementType::Adjust, $quantity, [
                'to_label' => $place->code(),
                'reference' => 'Opening quantity',
            ]);
        });
    }

    /** Moves all of a site's stock of a part into one place. Totals do not change, so no movement is written. */
    public function relocate(StockLevel $level, Place $where): void
    {
        DB::transaction(function () use ($level, $where) {
            $target = $this->placeFor($level, $where);
            $others = $level->places()->whereKeyNot($target->id)->lockForUpdate()->get();
            $target->on_hand += (int) $others->sum('on_hand');
            $target->save();
            Movement::whereIn('stock_place_id', $others->pluck('id'))->update(['stock_place_id' => $target->id]);
            $others->each->delete();
            $this->sync($level);
        });
    }

    /**
     * Moves some stock from one place to another, at the same site or a
     * different one. Written as two Move movements in one batch: one taking
     * it off the old place, one putting it on the new. Undo puts both back.
     *
     * @return Collection<int, Movement> the movement off, then the movement on
     */
    public function transfer(StockPlace $from, Site $toSite, Place $to, int $quantity, User $user, ?string $ticket, ?string $reason): Collection
    {
        return $this->run(function (string $batch) use ($from, $toSite, $to, $quantity, $user, $ticket, $reason) {
            $source = StockPlace::lockForUpdate()->with('level.site', 'level.item')->findOrFail($from->id);
            $sourceLevel = $source->level;
            $item = $sourceLevel->item;

            if ($quantity < 1 || $quantity > $source->on_hand) {
                throw ValidationException::withMessages([
                    'moveForm.quantity' => 'Only '.$source->on_hand." {$item->name} at ".$source->code().'.',
                ]);
            }

            $targetLevel = $this->levelFor($item, $toSite);
            $target = $this->placeFor($targetLevel, $to);

            if ($target->id === $source->id) {
                throw ValidationException::withMessages(['moveForm.to' => 'Choose a different place from the one it is in now.']);
            }

            // Within a site reserved stock may move shelves; it may not leave the site.
            if ($sourceLevel->site_id !== $toSite->id) {
                $this->refuseReserved($sourceLevel, $quantity, 'moveForm.quantity');
            }

            // Labels name the site when stock changes site, so both ends read clearly.
            $crossSite = $sourceLevel->site_id !== $toSite->id;
            $fromLabel = ($crossSite ? $sourceLevel->site->name.' › ' : '').$source->code();
            $toLabel = ($crossSite ? $toSite->name.' › ' : '').$target->code();
            $attributes = ['from_label' => $fromLabel, 'to_label' => $toLabel, 'reference' => $ticket, 'note' => $reason];

            $source->on_hand -= $quantity;
            $source->save();
            $this->sync($sourceLevel);
            $off = $this->record($batch, $sourceLevel, $source, $user, MovementType::Move, -$quantity, $attributes);

            $target->on_hand += $quantity;
            $target->save();
            $this->sync($targetLevel->refresh());
            $on = $this->record($batch, $targetLevel, $target, $user, MovementType::Move, $quantity, $attributes);

            return collect([$off, $on]);
        });
    }

    /** Puts back what a movement changed. Refused if it would take stock below zero. */
    public function reverse(Movement $movement, User $user): Movement
    {
        if (! $movement->isReversible()) {
            throw ValidationException::withMessages(['movement' => $movement->number().' has already been undone.']);
        }

        return $this->run(function (string $batch) use ($movement, $user) {
            $level = StockLevel::lockForUpdate()->findOrFail($movement->stock_level_id);
            $place = $movement->stock_place_id
                ? StockPlace::lockForUpdate()->find($movement->stock_place_id)
                : null;
            $place ??= $level->places()->orderByDesc('on_hand')->first() ?? $this->placeFor($level, $this->defaultPlace($level, $level->site));

            if ($place->on_hand - $movement->quantity < 0) {
                throw ValidationException::withMessages([
                    'movement' => 'Undoing '.$movement->number().' would take '.$movement->item->name.' on '.$place->code().' below zero.',
                ]);
            }

            $place->on_hand -= $movement->quantity;
            $place->save();
            $this->sync($level);

            return $this->record($batch, $level, $place, $user, MovementType::Reversal, -$movement->quantity, [
                'from_label' => $movement->to_label,
                'to_label' => $movement->from_label,
                'reference' => 'Undoes '.$movement->number(),
                'reverses_id' => $movement->id,
            ]);
        });
    }

    /** Undo every movement in a batch, newest first. */
    public function reverseBatch(string $batch, User $user): int
    {
        $movements = Movement::where('batch', $batch)->orderByDesc('id')->get()->filter->isReversible();

        DB::transaction(fn () => $movements->each(fn ($movement) => $this->reverse($movement, $user)));

        return $movements->count();
    }

    /** Refuses to take reserved stock out of its site: only what is free can go. */
    private function refuseReserved(StockLevel $level, int $quantity, string $field): void
    {
        $reserved = Reservation::heldAt($level->item_id, $level->site_id);

        if ($reserved > 0 && $quantity > $level->on_hand - $reserved) {
            $free = max(0, $level->on_hand - $reserved);

            throw ValidationException::withMessages([
                $field => "{$reserved} {$level->item->name} reserved at {$level->site->name}, so only {$free} free to take. Remove a reservation on the item page to take more.",
            ]);
        }
    }

    public function levelFor(Item $item, Site $site): StockLevel
    {
        return StockLevel::lockForUpdate()->firstOrCreate(
            ['item_id' => $item->id, 'site_id' => $site->id],
            ['low_stock_at' => $item->low_stock_at],
        );
    }

    /** The place for a part at one shelf, container or room, made empty if it is new there. */
    public function placeFor(StockLevel $level, Place $where): StockPlace
    {
        $query = $level->places()->lockForUpdate();
        $where->shelf ? $query->where('shelf_id', $where->shelf->id) : $query->whereNull('shelf_id');
        $where->container ? $query->where('container_id', $where->container->id) : $query->whereNull('container_id');
        $where->room ? $query->where('room_id', $where->room->id) : $query->whereNull('room_id');

        return $query->first() ?? $level->places()->create([
            'room_id' => $where->room?->id,
            'shelf_id' => $where->shelf?->id,
            'container_id' => $where->container?->id,
            'on_hand' => 0,
        ]);
    }

    /** Where stock goes when no place is given: where most of it already is, else loose. */
    private function defaultPlace(StockLevel $level, Site $site): Place
    {
        $main = $level->places()->with('room', 'shelf.room', 'container')->orderByDesc('on_hand')->orderBy('id')->first();

        if ($main) {
            return new Place($main->shelf, $main->container, $main->room);
        }

        if ($level->shelf_id || $level->room_id) {
            return new Place($level->shelf, $level->container, $level->room);
        }

        if (! $site->is_mobile) {
            throw ValidationException::withMessages(['place' => 'Choose a room or shelf at '.$site->name.' for '.$level->item->name.'.']);
        }

        return new Place(null, null);
    }

    /**
     * Keeps a level in step with its places: the total, the place holding
     * the most, and the oldest count date (none if any place is uncounted).
     * Empty places stay, so their history keeps pointing somewhere; screens
     * show places holding stock.
     */
    private function sync(StockLevel $level): void
    {
        $places = $level->places()->orderByDesc('on_hand')->orderBy('id')->get();
        $main = $places->first();

        $level->forceFill([
            'on_hand' => (int) $places->sum('on_hand'),
            'room_id' => $main?->room_id,
            'shelf_id' => $main?->shelf_id,
            'container_id' => $main?->container_id,
            'last_counted_at' => $places->contains(fn ($place) => $place->last_counted_at === null) ? null : $places->min('last_counted_at'),
        ])->save();
    }

    private function run(callable $work): mixed
    {
        $this->emptied = [];
        $result = DB::transaction(fn () => $work((string) Str::uuid()));
        $this->sendZeroAlerts();

        return $result;
    }

    private function record(string $batch, StockLevel $level, StockPlace $place, User $user, MovementType $type, int $quantity, array $attributes): Movement
    {
        if ($level->on_hand <= 0 && $quantity < 0) {
            $this->emptied[] = $level;
        }

        return Movement::create([
            'batch' => $batch,
            'item_id' => $level->item_id,
            'site_id' => $level->site_id,
            'stock_level_id' => $level->id,
            'stock_place_id' => $place->id,
            'user_id' => $user->id,
            'user_name' => $user->name,
            'type' => $type,
            'quantity' => $quantity,
            'on_hand_after' => $level->on_hand,
            'created_at' => now(),
            ...$attributes,
        ]);
    }

    private function sendZeroAlerts(): void
    {
        $failed = [];

        foreach ($this->emptied as $level) {
            $site = $level->site;

            if (! Settings::get('alerts_enabled') || ! $site->zero_alert_enabled) {
                continue;
            }

            foreach ($site->alertRecipients() as $recipient) {
                // The stock is already saved; a mail fault is reported and shown, not thrown.
                try {
                    Mail::to($recipient)->send(new OutOfStockMail($level->fresh(['item.type', 'room', 'shelf.room', 'container', 'site']), $recipient));
                } catch (Throwable $e) {
                    report($e);
                    $failed[$recipient->email] = true;
                }
            }
        }

        $this->emptied = [];

        if ($failed) {
            $to = collect(array_keys($failed));
            app(Problems::class)->add('Stock was saved, but the out of stock email to '.($to->count() > 2 ? $to->count().' people' : $to->join(' and ')).' could not be sent. Check the mail settings.');
        }
    }
}
