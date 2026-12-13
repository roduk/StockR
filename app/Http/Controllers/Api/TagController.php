<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use App\Support\Features;
use Illuminate\Http\JsonResponse;

/** The tags items can carry, for setting them by id. */
class TagController extends Controller
{
    public function __invoke(): JsonResponse
    {
        abort_unless(Features::tags(), 404);

        return response()->json(['data' => Tag::orderBy('name')->get()->map->present()]);
    }
}
