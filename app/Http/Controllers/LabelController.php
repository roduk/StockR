<?php

namespace App\Http\Controllers;

use App\Models\Container;
use App\Models\Item;
use App\Models\Shelf;
use App\Support\Features;
use Illuminate\Http\Request;
use Picqer\Barcode\Renderers\SvgRenderer;
use Picqer\Barcode\Types\TypeCode128;

/**
 * Printable labels for parts (by barcode, falling back to SKU) or for a
 * shelf and its containers (by location code).
 */
class LabelController extends Controller
{
    public function __invoke(Request $request)
    {
        $site = $request->user()->workingSite();
        $labels = collect();

        if ($request->filled('items')) {
            $ids = array_filter(array_map('intval', explode(',', $request->string('items'))));
            $items = Item::whereIn('id', $ids)->with(['stockLevels' => fn ($levels) => $levels->where('site_id', $site?->id)->with('shelf', 'container')])->get();

            $labels = $items->map(fn ($item) => [
                'code' => $item->sku,
                'name' => $item->name.(($level = $item->stockLevels->first()) ? ' · '.$level->code() : ''),
                'value' => $item->barcode ? str_replace(' ', '', $item->barcode) : $item->sku,
                'digits' => $item->barcode ?? $item->sku,
            ]);
        }

        if ($request->filled('shelf')) {
            $shelf = Shelf::with('room', 'containers')->findOrFail($request->integer('shelf'));
            abort_unless($site && $shelf->room->site_id === $site->id, 403);

            $labels = collect([$shelf])->concat($shelf->containers)->map(fn ($place) => [
                'code' => $place->code,
                'name' => $place instanceof Container ? ($place->holds ?? 'Container') : $shelf->room->label().' · shelf',
                'value' => $place->code,
                'digits' => $place->code,
            ]);
        }

        // With barcodes switched off a label is just the code and the name.
        if (! Features::barcodes()) {
            return view('labels', ['labels' => $labels]);
        }

        $renderer = (new SvgRenderer)->setSvgType(SvgRenderer::TYPE_SVG_INLINE);
        $type = new TypeCode128;

        $labels = $labels->map(fn ($label) => $label + [
            'svg' => $renderer->render($type->getBarcode($label['value']), 240, 46),
        ]);

        return view('labels', ['labels' => $labels]);
    }
}
