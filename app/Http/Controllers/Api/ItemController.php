<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Support\Features;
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
        $page = Item::with('stockLevels', 'tags', 'reservations')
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
        return response()->json(['data' => $this->present($item->load('stockLevels', 'tags', 'reservations'))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:255', Rule::unique('items', 'sku')],
            'description' => ['nullable', 'string', 'max:10000'],
            ...$this->tagRules(),
        ]);

        $item = Item::create([
            'name' => $data['name'],
            'sku' => filled($data['sku'] ?? null) ? $data['sku'] : Sku::next(),
            'description' => $data['description'] ?? null,
            'created_by_name' => $request->attributes->get('apiKey')->actorLabel(),
        ]);

        $this->syncTags($item, $data);

        return response()->json(['data' => $this->present($item->load('stockLevels', 'tags', 'reservations'))], 201);
    }

    public function update(Request $request, Item $item): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            ...$this->tagRules(),
        ]);

        $item->update(collect($data)->except('tags')->all());
        $this->syncTags($item, $data);

        return response()->json(['data' => $this->present($item->load('stockLevels', 'tags', 'reservations'))]);
    }

    /** Tags, when they are on: a list of tag ids that replaces the item's tags. */
    private function tagRules(): array
    {
        return Features::tags() ? ['tags' => ['sometimes', 'array'], 'tags.*' => ['integer', 'distinct', 'exists:tags,id']] : [];
    }

    private function syncTags(Item $item, array $data): void
    {
        if (Features::tags() && array_key_exists('tags', $data)) {
            $item->setTags($data['tags']);
        }
    }

    private function present(Item $item): array
    {
        return [
            'id' => $item->id,
            'sku' => $item->sku,
            'name' => $item->name,
            'description' => $item->description,
            'updatedAt' => $item->updated_at->toIso8601String(),
            'stock' => $item->stockLevels->map(fn ($level) => [
                'siteId' => $level->site_id,
                'onHand' => (int) $level->on_hand,
                'reserved' => $reserved = (int) $item->reservations->where('site_id', $level->site_id)->sum('quantity'),
                'free' => max(0, (int) $level->on_hand - $reserved),
            ])->values(),
            ...(Features::tags() ? ['tags' => $item->tags->map->present()->values()] : []),
        ];
    }
}
