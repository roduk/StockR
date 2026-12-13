<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Reservation;
use App\Models\Site;
use App\Services\Reservations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Reservations: stock held back at a site, made and removed by other systems as well as people. */
class ReservationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'itemId' => ['nullable', 'integer'],
            'siteId' => ['nullable', 'integer'],
        ]);

        $reservations = Reservation::query()
            ->when($filters['itemId'] ?? null, fn ($query, $id) => $query->where('item_id', $id))
            ->when($filters['siteId'] ?? null, fn ($query, $id) => $query->where('site_id', $id))
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $reservations->map->present()->values()]);
    }

    public function store(Request $request, Reservations $reservations): JsonResponse
    {
        $data = $request->validate([
            'itemId' => ['required', 'integer', 'exists:items,id'],
            'siteId' => ['required', 'integer', 'exists:sites,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $reservation = $reservations->reserve(
            Item::findOrFail($data['itemId']),
            Site::findOrFail($data['siteId']),
            $request->attributes->get('apiKey')->actor(),
            $data['quantity'],
            $data['note'] ?? null,
        );

        return response()->json(['data' => $reservation->present()], 201);
    }

    public function destroy(Reservation $reservation, Reservations $reservations): Response
    {
        $reservations->release($reservation);

        return response()->noContent();
    }
}
