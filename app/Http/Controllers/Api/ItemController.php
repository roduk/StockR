<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Support\Sku;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Items with their stock per site. Only name, SKU and description can be changed through the API. */
class ItemController extends Controller
{
    private const PER_PAGE = 100;

    /** Items changed since a time, oldest change first, a page at a time. */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'updatedSince' => ['nullable', 'date'],
        ]);

        // On or after, not after: two items saved in the same second must both be sent.
        $page = Item::with('stockLevels')
            ->when($filters['updatedSince'] ?? null, fn ($query, $since) => $query->where('updated_at', '>=', now()->parse($since)))
            ->orderBy('updated_at')
            ->orderBy('id')
            ->paginate(self::PER_PAGE, page: $filters['page'] ?? 1);

        return response()->json([
            'data' => collect($page->items())->map(fn (Item $item) => $this->present($item)),
            'nextPage' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    public function show(Item $item): JsonResponse
    {
        return response()->json(['data' => $this->present($item->load('stockLevels'))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:255', Rule::unique('items', 'sku')],
            'description' => ['nullable', 'string', 'max:10000'],
        ]);

        $item = Item::create([
            'name' => $data['name'],
            'sku' => filled($data['sku'] ?? null) ? $data['sku'] : Sku::next(),
            'description' => $data['description'] ?? null,
            'created_by_name' => $request->attributes->get('apiKey')->actorLabel(),
        ]);

        return response()->json(['data' => $this->present($item->load('stockLevels'))], 201);
    }

    public function update(Request $request, Item $item): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ]);

        $item->update($data);

        return response()->json(['data' => $this->present($item->load('stockLevels'))]);
    }

    private function present(Item $item): array
    {
        return [
            'id' => $item->id,
            'sku' => $item->sku,
            'name' => $item->name,
            'description' => $item->description,
            'updatedAt' => $item->updated_at->toIso8601String(),
            'stock' => $item->stockLevels->map(fn ($level) => ['siteId' => $level->site_id, 'onHand' => (int) $level->on_hand])->values(),
        ];
    }
}
