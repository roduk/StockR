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
}
