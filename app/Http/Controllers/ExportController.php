<?php

namespace App\Http\Controllers;

use App\Enums\FieldType;
use App\Livewire\Movements;
use App\Models\CustomField;
use App\Models\Movement;
use App\Support\Csv;
use App\Support\ItemFilters;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV downloads. Both respect the filters the page was showing, so the file
 * matches what was on screen.
 */
class ExportController extends Controller
{
    public function items(Request $request): StreamedResponse
    {
        $site = $request->user()->workingSite();
        $query = ItemFilters::query($site, (string) $request->query('search', ''), (string) $request->query('view', 'all'), $request->integer('type') ?: null, $request->integer('manufacturer') ?: null, tag: $request->integer('tag') ?: null)
            ->with('fieldValues');
        $fields = CustomField::orderBy('label')->get();

        // Custom fields export under their names, so the file can be imported back.
        return $this->stream('items-'.str($site->name)->slug().'-'.now()->format('Y-m-d').'.csv',
            ['sku', 'name', 'type', 'manufacturer', 'barcode', 'description', 'low_stock_at', 'where', 'in_stock', ...$fields->pluck('name')],
            function ($write) use ($query, $fields) {
                $query->chunk(500, function ($items) use ($write, $fields) {
                    foreach ($items as $item) {
                        $level = $item->stockLevels->first();
                        $values = $item->fieldValueMap();
                        $write([
                            $item->sku, $item->name, $item->type?->name, $item->manufacturer?->name, $item->barcode, $item->description,
                            $level?->low_stock_at ?? $item->low_stock_at, $level?->code(), $level?->on_hand ?? 0,
                            ...$fields->map(fn ($field) => $field->type === FieldType::Multiple
                                ? implode('|', json_decode($values[$field->id] ?? '[]', true) ?: [])
                                : ($values[$field->id] ?? '')),
                        ]);
                    }
                });
            });
    }

    public function movements(Request $request): StreamedResponse
    {
        $site = $request->user()->workingSite();
        $query = Movement::query()->with('item')->where('site_id', $site->id)->orderBy('created_at');

        $range = $request->query('range', '30');
        $query->where('created_at', '>=', $range === 'today' ? today() : now()->subDays(Movements::RANGES[$range]['days'] ?? 30));

        if ($kind = $request->query('kind')) {
            $query->where('type', $kind);
        }

        if ($by = $request->query('by')) {
            $query->where('user_name', $by);
        }

        if ($item = $request->integer('item')) {
            $query->where('item_id', $item);
        }

        return $this->stream('movements-'.str($site->name)->slug().'-'.now()->format('Y-m-d').'.csv',
            ['Movement', 'When', 'SKU', 'Item', 'Move', 'Quantity', 'In stock after', 'Where', 'Reference', 'Note', 'User'],
            function ($write) use ($query) {
                $query->chunk(500, function ($movements) use ($write) {
                    foreach ($movements as $movement) {
                        $write([
                            $movement->number(), $movement->created_at->format('Y-m-d H:i'), $movement->item->sku, $movement->item->name,
                            $movement->type->label(), $movement->quantity, $movement->on_hand_after, $movement->whereLabel(),
                            $movement->reference, $movement->note, $movement->actorName(),
                        ]);
                    }
                });
            });
    }

    private function stream(string $filename, array $header, callable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $header);
            $rows(fn (array $row) => fputcsv($out, array_map(Csv::escape(...), $row)));
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
