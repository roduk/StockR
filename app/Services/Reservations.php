<?php

namespace App\Services;

use App\Models\Item;
use App\Models\Reservation;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Makes and removes reservations. A reservation never changes what is in
 * stock; StockLedger refuses to take reserved stock out of its site.
 */
class Reservations
{
    public function __construct(private StockLedger $ledger) {}

    public function reserve(Item $item, Site $site, User $user, int $quantity, ?string $note, string $field = 'quantity'): Reservation
    {
        return DB::transaction(function () use ($item, $site, $user, $quantity, $note, $field) {
            // Locking the level makes a reservation wait for a check out in progress, and the other way round.
            $level = $this->ledger->levelFor($item, $site);
            $free = $level->on_hand - Reservation::heldAt($item->id, $site->id);

            if ($quantity < 1 || $quantity > $free) {
                throw ValidationException::withMessages([
                    $field => $free > 0
                        ? "Only {$free} {$item->name} free to reserve at {$site->name}."
                        : "No {$item->name} free to reserve at {$site->name}.",
                ]);
            }

            return Reservation::create([
                'item_id' => $item->id,
                'site_id' => $site->id,
                'quantity' => $quantity,
                'note' => filled($note) ? trim($note) : null,
                'user_id' => $user->id,
                'user_name' => $user->name,
            ]);
        });
    }

    public function release(Reservation $reservation): void
    {
        $reservation->delete();
    }
}
