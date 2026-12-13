<?php

namespace App\Support;

use App\Models\Item;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;

/** The items list query, shared by the page and its CSV export. */
class ItemFilters
{
    public const VIEWS = ['all' => 'All', 'in-stock' => 'In stock', 'low' => 'Low stock', 'out' => 'Out of stock'];

    public const SORTS = [
        'name' => 'name, A to Z',
        'low' => 'in stock, lowest first',
        'high' => 'in stock, highest first',
        'sku' => 'SKU',
    ];

    public static function query(Site $site, string $search = '', string $view = 'all', ?int $type = null, ?int $manufacturer = null, string $sort = 'name', ?int $tag = null): Builder
    {
        $query = Item::query()
            ->matching($search)
            ->leftJoin('stock_levels as level', fn ($join) => $join->on('level.item_id', '=', 'items.id')->where('level.site_id', $site->id))
            ->select('items.*')
            ->with(['type', 'manufacturer', 'photos', 'tags', 'reservations' => fn ($held) => $held->where('site_id', $site->id), 'stockLevels' => fn ($levels) => $levels->where('site_id', $site->id)->with('room', 'shelf', 'container')]);

        match ($view) {
            'in-stock' => $query->where('level.on_hand', '>', 0)->whereColumn('level.on_hand', '>', 'level.low_stock_at'),
            'low' => $query->where('level.on_hand', '>', 0)->where('level.low_stock_at', '>', 0)->whereColumn('level.on_hand', '<=', 'level.low_stock_at'),
            'out' => $query->where(fn ($out) => $out->whereNull('level.id')->orWhere('level.on_hand', '<=', 0)),
            default => null,
        };

        if ($type) {
            $query->where('items.item_type_id', $type);
        }

        if ($manufacturer) {
            $query->where('items.manufacturer_id', $manufacturer);
        }

        if ($tag && Features::tags()) {
            $query->whereHas('tags', fn ($tags) => $tags->where('tags.id', $tag));
        }

        return match ($sort) {
            'low' => $query->orderByRaw('coalesce(level.on_hand, 0) asc')->orderBy('items.name'),
            'high' => $query->orderByRaw('coalesce(level.on_hand, 0) desc')->orderBy('items.name'),
            'sku' => $query->orderBy('items.sku'),
            default => $query->orderBy('items.name'),
        };
    }
}
