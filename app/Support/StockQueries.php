<?php

namespace App\Support;

use App\Models\Site;
use App\Models\StockLevel;
use Illuminate\Database\Eloquent\Builder;

/** Read-side queries shared by the dashboard, low stock and the digest mail. */
class StockQueries
{
    public static function levels(Site $site): Builder
    {
        return StockLevel::query()
            ->where('stock_levels.site_id', $site->id)
            ->with(['item.type', 'item.photos', 'room', 'shelf.room', 'container']);
    }

    /** At or below its low stock level, including out of stock. */
    public static function lowQuery(Site $site): Builder
    {
        return static::levels($site)
            ->where(fn ($query) => $query->where('on_hand', '<=', 0)
                ->orWhere(fn ($low) => $low->where('low_stock_at', '>', 0)->whereColumn('on_hand', '<=', 'low_stock_at')));
    }

    public static function lowStockCount(Site $site): int
    {
        return static::lowQuery($site)->count();
    }
}
