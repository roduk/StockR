<?php

namespace App\Support;

use App\Models\Item;

/**
 * Stock codes StockR makes up when nobody types one: the prefix set on the
 * Settings page (STOCKR_SKU_PREFIX until an admin changes it) followed by a five-digit number, one above the highest
 * already used with that prefix. Codes people type themselves are left alone.
 */
class Sku
{
    public static function prefix(): string
    {
        return (string) Settings::get('sku_prefix');
    }

    public static function next(): string
    {
        $prefix = self::prefix();
        $pattern = '/^'.preg_quote($prefix, '/').'(\d+)$/i';

        $highest = Item::where('sku', 'like', addcslashes($prefix, '%_\\').'%')
            ->pluck('sku')
            ->map(fn (string $sku) => preg_match($pattern, $sku, $match) ? (int) $match[1] : 0)
            ->max() ?? 0;

        return $prefix.str_pad((string) ($highest + 1), 5, '0', STR_PAD_LEFT);
    }

    public static function isGenerated(string $sku): bool
    {
        return (bool) preg_match('/^'.preg_quote(self::prefix(), '/').'\d+$/i', $sku);
    }
}
