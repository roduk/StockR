<?php

namespace App\Support;

/** Parts of StockR switched on or off in .env. */
class Features
{
    /** Barcodes and scanning: barcode fields, scan boxes, the phone scanner and printed barcodes. */
    public static function barcodes(): bool
    {
        return (bool) config('stockr.barcodes', true);
    }

    /** Tags on items: the Setup list, the tag picker, tag filters and tags in the API. */
    public static function tags(): bool
    {
        return (bool) config('stockr.tags', true);
    }
}
