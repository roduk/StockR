<?php

namespace App\Http\Controllers\MaintainDc;

use App\Http\Controllers\Controller;
use App\Models\Movement;
use App\Models\Site;
use Illuminate\Http\JsonResponse;

/** What MaintainDC needs before it syncs: the sites with their places, and where the movement feed is up to. */
class StatusController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $sites = Site::with('rooms.shelves.containers')->orderBy('name')->get()->map(fn (Site $site) => [
            'id' => $site->id,
            'name' => $site->name,
            'places' => $this->places($site),
        ]);

        return response()->json([
            'sites' => $sites,
            'latestMovementId' => (int) Movement::max('id'),
        ]);
    }

    /** Every place stock can be put at a site, as the tokens StockLedger reads. */
    private function places(Site $site): array
    {
        if ($site->is_mobile) {
            return [['token' => 'loose', 'label' => 'Loose in the vehicle']];
        }

        $places = [];

        foreach ($site->rooms->sortBy('name') as $room) {
            $places[] = ['token' => 'room-'.$room->id, 'label' => $room->name];

            foreach ($room->shelves->sortBy('code') as $shelf) {
                $places[] = ['token' => 'shelf-'.$shelf->id, 'label' => $room->name.' › '.$shelf->code];

                foreach ($shelf->containers->sortBy('code') as $container) {
                    $places[] = ['token' => 'container-'.$container->id, 'label' => $room->name.' › '.$shelf->code.' › '.$container->code];
                }
            }
        }

        return $places;
    }
}
