<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Movement;
use App\Models\Site;
use App\Services\StockLedger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Movement Log as a feed, and stock changes from other systems. Changes
 * go through StockLedger like any other and are recorded under the key's name.
 */
class MovementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'after' => ['nullable', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $limit = $data['limit'] ?? 200;

        $movements = Movement::where('id', '>', $data['after'] ?? 0)->orderBy('id')->limit($limit + 1)->get();

        return response()->json([
            'data' => $movements->take($limit)->map(fn (Movement $movement) => $this->present($movement))->values(),
            'hasMore' => $movements->count() > $limit,
        ]);
    }

    /**
     * Applies one stock change from another system: a positive quantity books stock
     * in, a negative one takes it out. Sending the same externalKey again
     * returns the movement already made, so retries never count twice.
     */
    public function store(Request $request, StockLedger $ledger): JsonResponse
    {
        $data = $request->validate([
            'externalKey' => ['required', 'string', 'max:64'],
            'itemId' => ['required', 'integer', 'exists:items,id'],
            'siteId' => ['required', 'integer', 'exists:sites,id'],
            'quantity' => ['required', 'integer', 'not_in:0', 'between:-1000000,1000000'],
            'place' => ['nullable', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], ['quantity.not_in' => 'A movement needs a quantity other than zero.']);

        if ($existing = Movement::where('external_key', $data['externalKey'])->first()) {
            return response()->json(['data' => $this->present($existing)]);
        }

        $site = Site::findOrFail($data['siteId']);
        $item = Item::findOrFail($data['itemId']);
        $quantity = abs($data['quantity']);
        $reference = $data['reference'] ?? null;
        $note = $data['note'] ?? null;
        $actor = $request->attributes->get('apiKey')->actor();

        $movement = $data['quantity'] > 0
            ? $ledger->checkIn($site, $actor, [$item->id => ['quantity' => $quantity, 'place' => $data['place'] ?? null]], $reference, $note)->first()
            : $ledger->checkOut($site, $actor, [$item->id => $quantity], $reference, $note)->first();

        try {
            $movement->forceFill(['external_key' => $data['externalKey']])->save();
        } catch (UniqueConstraintViolationException) {
            // The same change arrived twice at once and the other request won. Undo ours and answer with theirs.
            $ledger->reverse($movement, $actor);

            return response()->json(['data' => $this->present(Movement::where('external_key', $data['externalKey'])->firstOrFail())]);
        }

        return response()->json(['data' => $this->present($movement)], 201);
    }

    private function present(Movement $movement): array
    {
        return [
            'id' => $movement->id,
            'itemId' => $movement->item_id,
            'siteId' => $movement->site_id,
            'type' => $movement->type->label(),
            'quantity' => (int) $movement->quantity,
            'onHandAfter' => (int) $movement->on_hand_after,
            'userName' => $movement->actorName(),
            'reference' => $movement->reference,
            'note' => $movement->note,
            'externalKey' => $movement->external_key,
            'createdAt' => $movement->created_at->toIso8601String(),
        ];
    }
}
