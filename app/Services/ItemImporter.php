<?php

namespace App\Services;

use App\Enums\FieldType;
use App\Models\CustomField;
use App\Models\Item;
use App\Models\ItemType;
use App\Models\Manufacturer;
use App\Models\User;
use App\Support\Csv;
use App\Support\Sku;
use Illuminate\Support\Str;
use SplFileObject;

/**
 * Creates or updates items from a CSV with a header row, matched on SKU.
 * A row with a blank SKU is a new item and gets the next generated one.
 * Columns named after a custom field fill that field. A row without a name
 * is skipped and reported by line number.
 */
class ItemImporter
{
    private const COLUMNS = ['name', 'sku', 'type', 'manufacturer', 'barcode', 'low_stock_at', 'description'];

    /** @return array{created: int, updated: int, errors: list<string>} */
    public function import(string $path, User $user): array
    {
        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);

        $fields = CustomField::all()->keyBy('name');
        $header = null;
        $result = ['created' => 0, 'updated' => 0, 'errors' => []];

        foreach ($file as $index => $row) {
            if ($row === [null] || $row === false) {
                continue;
            }

            if ($header === null) {
                $header = array_map(fn ($cell) => Str::of((string) $cell)->trim()->lower()->replace(' ', '_')->toString(), $row);

                if (! in_array('name', $header, true)) {
                    $result['errors'][] = 'The first row must name the columns, including name.';

                    return $result;
                }

                continue;
            }

            $line = $index + 1;
            $values = array_map(fn ($value) => is_string($value) ? Csv::unescape(trim($value, " \n\r\0\x0B")) : $value, array_combine($header, array_pad($row, count($header), null)) ?: []);

            if (empty($values['name'])) {
                $result['errors'][] = "Line {$line}: name is required.";

                continue;
            }

            if (($values['low_stock_at'] ?? '') !== '' && ! ctype_digit((string) $values['low_stock_at'])) {
                $result['errors'][] = "Line {$line}: low_stock_at must be a whole number.";

                continue;
            }

            $item = Item::firstOrNew(['sku' => empty($values['sku']) ? Sku::next() : trim($values['sku'])]);
            $exists = $item->exists;
            $item->fill(array_filter([
                'name' => $values['name'],
                'barcode' => $values['barcode'] ?? null,
                'description' => $values['description'] ?? null,
                'low_stock_at' => $values['low_stock_at'] ?? null,
                'item_type_id' => ! empty($values['type']) ? ItemType::firstOrCreate(['name' => $values['type']])->id : null,
                'manufacturer_id' => ! empty($values['manufacturer']) ? Manufacturer::firstOrCreate(['name' => $values['manufacturer']])->id : null,
            ], fn ($value) => $value !== null && $value !== ''));
            if (! $item->exists) {
                $item->forceFill(['created_by' => $user->id, 'created_by_name' => $user->name]);
            }
            $item->save();

            foreach (array_diff_key($values, array_flip(self::COLUMNS)) as $column => $value) {
                if ($value === null || $value === '' || ! $fields->has($column)) {
                    continue;
                }

                $field = $fields[$column];
                $stored = match ($field->type) {
                    FieldType::Multiple => json_encode(array_map('trim', explode('|', $value))),
                    FieldType::Checkbox => in_array(Str::lower($value), ['1', 'yes', 'true', 'y'], true) ? '1' : '0',
                    default => $value,
                };
                $item->fieldValues()->updateOrCreate(['custom_field_id' => $field->id], ['value' => $stored]);
            }

            $item->unsetRelation('fieldValues')->searchable();
            $exists ? $result['updated']++ : $result['created']++;
        }

        return $result;
    }
}
