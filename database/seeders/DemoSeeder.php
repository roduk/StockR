<?php

namespace Database\Seeders;

use App\Enums\FieldType;
use App\Enums\MovementType;
use App\Enums\NetworkCategory;
use App\Enums\NetworkList;
use App\Enums\Role;
use App\Models\Container;
use App\Models\CustomField;
use App\Models\FieldEntry;
use App\Models\FieldGroup;
use App\Models\Item;
use App\Models\ItemType;
use App\Models\Manufacturer;
use App\Models\Movement;
use App\Models\NetworkMovement;
use App\Models\NetworkOption;
use App\Models\NetworkPart;
use App\Models\NetworkStock;
use App\Models\OpticUnit;
use App\Models\Room;
use App\Models\Shelf;
use App\Models\Site;
use App\Models\StockLevel;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Optional sample data from the StockR mockups, layered on top of the
 * initial admin. Run with `php artisan db:seed --class=DemoSeeder`.
 * Not for production.
 */
class DemoSeeder extends Seeder
{
    private User $admin;

    private array $shelves = [];

    private array $containers = [];

    public function run(): void
    {
        $this->call(InitialSeeder::class);
        $this->admin = User::where('role', Role::Admin)->orderBy('id')->firstOrFail();

        if (Site::where('name', 'Southbank DC')->exists()) {
            $this->command?->info('Demo data already present; skipped.');

            return;
        }

        $sites = $this->sites();
        $this->admin->update(['current_site_id' => $sites['northgate']->id]);
        $types = $this->types();
        $items = $this->items($types);
        $levels = $this->stock($items, $sites);
        $this->history($levels);
        $this->askedFields();
        $this->network($sites);
    }

    /** Fields asked as stock moves, and fields kept on each optic. */
    private function askedFields(): void
    {
        CustomField::create([
            'name' => 'ticket', 'label' => 'Ticket', 'type' => FieldType::Text, 'describes' => 'movement',
            'asked_on' => ['items.out', 'cables.out', 'optics.out'], 'hint' => 'Like INC-48211',
        ]);
        CustomField::create([
            'name' => 'condition', 'label' => 'Condition', 'type' => FieldType::Single, 'describes' => 'movement',
            'asked_on' => ['items.in', 'optics.in'], 'options' => ['New', 'Refurbished', 'Returned from site'], 'default_value' => 'New',
        ]);
        CustomField::create(['name' => 'firmware', 'label' => 'Firmware', 'type' => FieldType::Text, 'describes' => 'optic']);
        CustomField::create([
            'name' => 'codedfor', 'label' => 'Coded for', 'type' => FieldType::Single, 'describes' => 'optic',
            'options' => ['Generic', 'Cisco', 'Arista', 'Juniper', 'Finisar'],
        ]);
    }

    private function sites(): array
    {
        // The initial site becomes Northgate so the admin keeps their working site.
        $northgate = $this->admin->currentSite ?? Site::orderBy('id')->first();
        $northgate->update(['name' => 'Northgate DC', 'city' => 'Manchester']);
        $southbank = Site::create(['name' => 'Southbank DC', 'city' => 'London']);
        $coldstore = Site::create(['name' => 'Coldstore spares', 'city' => 'Manchester']);
        $van = Site::create(['name' => 'Van 4 (field)', 'is_mobile' => true, 'digest_enabled' => false]);

        // Hall A holds cables and optics, counted shelf by shelf on their own screens.
        $this->room($northgate, 'Hall A', 'network', 4, [
            'A-01' => ['Copper patch cable', []],
            'A-02' => ['Fibre and twinax', []],
            'A-03' => ['Long patch leads', []],
            'A-04' => ['Optics', []],
            'A-05' => ['Bulk boxes', []],
        ]);
        $this->room($northgate, 'Hall B', 'compute', 9, [
            'B-01' => ['Memory', ['B-01-6' => 'DDR4 RDIMM', 'B-01-7' => 'DDR5 RDIMM']],
            'B-03' => ['Storage', ['B-03-1' => 'SATA SSD', 'B-03-2' => 'U.2 NVMe', 'B-03-3' => '3.5in HDD']],
        ]);
        $this->room($northgate, 'Store room C', null, 61, [
            'C-01' => ['Power supplies', ['C-01-4' => '1600W', 'C-01-5' => '2000W']],
            'C-02' => ['Mounting hardware', ['C-02-1' => 'Rail kits', 'C-02-2' => 'Blanking panels', 'C-02-4' => 'Cage nuts']],
            'C-03' => ['Cooling', []],
        ]);
        $this->room($southbank, 'Hall D', 'network', 9, ['D-01' => ['Cables and optics', []]]);
        $this->room($southbank, 'Hall E', 'compute', 9, [
            'E-02' => ['Memory', ['E-02-1' => 'DDR5 RDIMM']],
            'E-03' => ['Spares', []],
        ]);
        $this->room($coldstore, 'Cage 1', null, 20, ['K-01' => ['Spare parts', []]]);

        return compact('northgate', 'southbank', 'coldstore', 'van');
    }

    private function room(Site $site, string $name, ?string $purpose, int $countedDaysAgo, array $shelves): void
    {
        $room = Room::create(['site_id' => $site->id, 'name' => $name, 'purpose' => $purpose]);
        $counted = now()->subDays($countedDaysAgo)->setTime(16, 0);

        foreach ($shelves as $code => [$holds, $containers]) {
            $shelf = Shelf::create(['room_id' => $room->id, 'code' => $code, 'holds' => $holds, 'last_counted_at' => $counted]);
            $this->shelves[$code] = $shelf;

            foreach ($containers as $containerCode => $containerHolds) {
                $this->containers[$containerCode] = Container::create([
                    'shelf_id' => $shelf->id, 'code' => $containerCode, 'holds' => $containerHolds, 'last_counted_at' => $counted,
                ]);
            }
        }
    }

    /** Item types and the custom fields bound to them, the way a stock manager would set them up. */
    private function types(): array
    {
        $field = fn (string $name, string $label, FieldType $type, array $extra = []) => CustomField::create([
            'name' => $name, 'label' => $label, 'type' => $type, ...$extra,
        ]);

        $mpn = $field('mpn', 'Manufacturer part no.', FieldType::Text, ['input_type' => 'alphanumeric', 'hint' => 'As printed on the label, without spaces']);
        $interface = $field('interface', 'Interface', FieldType::Single, ['options' => ['SATA', 'SAS', 'NVMe'], 'display' => 'radio']);
        $endurance = $field('endurance', 'Endurance (DWPD)', FieldType::Text, ['input_type' => 'decimal', 'hint' => 'Drive writes per day, from the datasheet', 'hint_display' => 'below']);
        $efficiency = $field('efficiency', 'Efficiency', FieldType::Single, ['options' => ['Gold', 'Platinum', 'Titanium']]);
        $capacity = $field('capacitygb', 'Capacity (GB)', FieldType::Text, ['input_type' => 'integer']);
        $serialised = $field('serialrecorded', 'Serial numbers recorded', FieldType::Checkbox);
        $warranty = $field('warrantyend', 'Warranty ends', FieldType::Date);
        $wattage = $field('wattage', 'Wattage', FieldType::Text, ['input_type' => 'integer']);

        // A group shared by every serialised type, set up once.
        $tracking = FieldGroup::create(['name' => 'Serials and warranty', 'description' => 'For parts tracked one by one']);
        $tracking->fieldList()->create(['custom_field_id' => $serialised->id, 'position' => 0]);
        $tracking->fieldList()->create(['custom_field_id' => $warranty->id, 'position' => 1, 'hidden_if_empty' => true]);

        $type = function (string $name, string $description, array $entries) {
            $itemType = ItemType::create(['name' => $name, 'description' => $description]);

            foreach (array_values($entries) as $position => $entry) {
                if ($entry instanceof FieldGroup) {
                    $itemType->fieldList()->create(['field_group_id' => $entry->id, 'position' => $position]);

                    continue;
                }

                [$customField, $rules] = is_array($entry) ? $entry : [$entry, []];
                $itemType->fieldList()->create(['custom_field_id' => $customField->id, 'position' => $position, ...$rules]);
            }

            return $itemType;
        };

        // Cables and optics are not item types: they have their own lists and screens.
        return [
            'memory' => $type('Memory', 'Server DIMMs', [[$capacity, ['mandatory' => true]], $mpn, $tracking]),
            'storage' => $type('Storage', 'Drives', [
                [$capacity, ['mandatory' => true]], [$interface, ['mandatory' => true]],
                [$endurance, ['visible_when_field_id' => $interface->id, 'visible_when_operator' => 'equals', 'visible_when_value' => 'NVMe']],
                [$mpn, ['unique_per_type' => true]], $tracking,
            ]),
            'power' => $type('Power supply', 'Hot-swap PSUs', [[$wattage, ['mandatory' => true]], [$efficiency, ['mandatory' => true]], $mpn]),
            'cooling' => $type('Cooling', 'Fans and fan trays', [$mpn]),
            'mounting' => $type('Mounting', 'Rails and fixings', [$mpn]),
        ];
    }

    private function items(array $types): array
    {
        $maker = fn (string $name) => Manufacturer::firstOrCreate(['name' => $name]);

        // key => name, SKU, type, manufacturer, barcode, thumb, low stock at, description, custom values by field name
        $rows = [
            'ddr5' => ['DDR5 64GB RDIMM 4800', 'MEM-D5-64R', 'memory', 'Micron', '5 012345 550016', 'DIMM|64G', 48, 'DDR5 4800 registered ECC, 64GB, dual rank.', ['capacitygb' => '64', 'serialrecorded' => '1']],
            'ddr4' => ['DDR4 32GB RDIMM 3200', 'MEM-D4-32R', 'memory', 'Micron', '5 012345 550023', 'DIMM|32G', 36, 'DDR4 3200 registered ECC, 32GB, dual rank.', ['capacitygb' => '32', 'serialrecorded' => '1']],
            'nvme' => ['NVMe 3.84TB U.2', 'STO-N38-U2', 'storage', 'Samsung', '5 012345 660015', 'NVMe|U.2', 14, 'PM9A3 3.84TB U.2 NVMe.', ['capacitygb' => '3840', 'interface' => 'NVMe', 'endurance' => '1', 'serialrecorded' => '1', 'mpn' => 'MZQL23T8HCLS00A07']],
            'ssd' => ['SATA SSD 960GB 2.5in', 'STO-S96-25', 'storage', 'Samsung', '5 012345 660022', 'SSD|SATA', 50, 'PM893 960GB SATA SSD, 2.5in, 7mm.', ['capacitygb' => '960', 'interface' => 'SATA', 'mpn' => 'MZ7L3960HCJR']],
            'hdd' => ['SAS HDD 12TB 3.5in', 'STO-H12-35', 'storage', 'Seagate', '5 012345 660039', 'HDD|SAS', 10, 'Exos 12TB SAS, 3.5in, 7200rpm.', ['capacitygb' => '12000', 'interface' => 'SAS', 'serialrecorded' => '1']],
            'psu16' => ['PSU 1600W Platinum', 'PWR-16-PL', 'power', 'Delta', '5 012345 770014', 'PSU|1600W', 10, '1600W 80 Plus Platinum hot-swap supply.', ['wattage' => '1600', 'efficiency' => 'Platinum']],
            'psu20' => ['PSU 2000W Titanium', 'PWR-20-TI', 'power', 'Delta', '5 012345 770021', 'PSU|2000W', 8, '2000W 80 Plus Titanium hot-swap supply.', ['wattage' => '2000', 'efficiency' => 'Titanium']],
            'fan' => ['Fan module 60mm, hot-swap', 'CLG-F60-HS', 'cooling', 'Delta', '5 012345 990011', 'FAN|60mm', 20, 'Hot-swap 60mm fan module for 1U and 2U servers.', []],
            'rail' => ['1U rail kit, square hole', 'MNT-R1U-SQ', 'mounting', 'Rittal', '5 012345 880013', 'RAIL|1U', 30, 'Toolless sliding rail kit for 1U servers.', []],
            'blank' => ['1U blanking panel, toolless', 'MNT-B1U-TL', 'mounting', 'Rittal', '5 012345 880037', 'BLANK|1U', 40, 'Toolless 1U blanking panel, black.', []],
            'cage' => ['M6 cage nut + bolt, 50pk', 'MNT-M6-50', 'mounting', 'Rittal', '5 012345 880020', 'CAGE|NUT', 10, 'M6 cage nuts with bolts and washers, pack of 50.', []],
        ];

        $fields = CustomField::pluck('id', 'name');
        $items = [];

        foreach ($rows as $key => [$name, $sku, $typeKey, $manufacturer, $barcode, $thumb, $lowAt, $description, $values]) {
            $items[$key] = Item::create([
                'name' => $name,
                'sku' => $sku,
                'item_type_id' => $types[$typeKey]->id,
                'manufacturer_id' => $maker($manufacturer)->id,
                'barcode' => $barcode,
                'thumb_label' => $thumb,
                'low_stock_at' => $lowAt,
                'tracking' => in_array($typeKey, ['memory', 'storage'], true) ? 'serial' : 'quantity',
                'description' => $description,
                'created_by' => $this->admin->id, 'created_by_name' => $this->admin->name,
                'created_at' => now()->subMonths(7),
            ]);

            foreach ($values as $fieldName => $value) {
                $items[$key]->fieldValues()->create(['custom_field_id' => $fields[$fieldName], 'value' => $value]);
            }
        }

        return $items;
    }

    private function stock(array $items, array $sites): array
    {
        $placements = [
            ['fan', 'northgate', 'C-03', 3], ['ssd', 'northgate', 'B-03-1', 144], ['ddr4', 'northgate', 'B-01-6', 49],
            ['blank', 'northgate', 'C-02-2', 176], ['hdd', 'northgate', 'B-03-3', 9],
            ['ddr5', 'northgate', 'B-01-7', 0], ['nvme', 'northgate', 'B-03-2', 28], ['psu16', 'northgate', 'C-01-4', 40],
            ['psu20', 'northgate', 'C-01-5', 0], ['rail', 'northgate', 'C-02-1', 11], ['cage', 'northgate', 'C-02-4', 6],
            ['ssd', 'southbank', 'E-03', 34], ['ddr5', 'southbank', 'E-02-1', 22], ['fan', 'southbank', 'E-03', 12],
            ['ssd', 'van', null, 14], ['blank', 'van', null, 30], ['fan', 'coldstore', 'K-01', 6],
        ];

        // Some parts also sit in a second place at the same site.
        $more = ['nvme@northgate' => ['B-01-7' => 4], 'ssd@northgate' => ['C-03' => 20]];

        $levels = [];

        foreach ($placements as [$itemKey, $siteKey, $code, $onHand]) {
            $item = $items[$itemKey];
            $key = "{$itemKey}@{$siteKey}";
            $places = [$code => $onHand, ...($more[$key] ?? [])];

            $level = StockLevel::create([
                'item_id' => $item->id,
                'site_id' => $sites[$siteKey]->id,
                'on_hand' => array_sum($places),
                'low_stock_at' => $siteKey === 'northgate' ? $item->low_stock_at : (int) ceil($item->low_stock_at / 2),
            ]);

            foreach ($places as $placeCode => $count) {
                $container = $placeCode ? ($this->containers[$placeCode] ?? null) : null;
                $shelf = $container?->shelf ?? ($placeCode ? $this->shelves[$placeCode] : null);
                $level->places()->create([
                    'shelf_id' => $shelf?->id,
                    'container_id' => $container?->id,
                    'on_hand' => $count,
                    'last_counted_at' => $shelf?->last_counted_at ?? now()->subDay()->setTime(17, 30),
                ]);
            }

            $main = $level->places()->orderByDesc('on_hand')->orderBy('id')->first();
            $level->update(['shelf_id' => $main->shelf_id, 'container_id' => $main->container_id, 'last_counted_at' => $level->places()->min('last_counted_at')]);
            $levels[$key] = $level;
        }

        return $levels;
    }

    /** Written oldest first from an opening count, so every in-stock-after value is true. */
    private function history(array $levels): void
    {
        $ago = fn (int $minutes) => now()->subMinutes($minutes);
        $day = fn (int $days, string $time) => now()->subDays($days)->setTimeFromTimeString($time);

        $planned = [
            ['ssd@northgate', 'out', 16, $ago(4), 'Rack build R14', 'Boot drives for the new storage nodes.'],
            ['blank@northgate', 'in', 60, $ago(18), 'Rittal delivery', 'Two boxes short, supplier told.'],
            ['hdd@northgate', 'out', 8, $ago(88), 'Archive shelf refresh', null],
            ['nvme@northgate', 'in', 24, $ago(103), 'Samsung delivery', '24 serials recorded'],
            ['psu16@northgate', 'out', 2, $ago(200), 'PSU swap, row F', null],
            ['psu16@northgate', 'reversal', 2, $ago(189), null, null],
            ['psu16@northgate', 'out', 4, $ago(152), 'PSU swap, row F', null],
            ['blank@northgate', 'in', 100, $ago(316), 'Rittal delivery', null],
            ['ssd@northgate', 'out', 4, $ago(330), 'Spare kit for Van 4', null],
            ['ddr5@northgate', 'out', 32, $day(1, '17:40'), 'Memory upgrade, row B', null],
            ['ssd@northgate', 'in', 80, $day(1, '16:11'), 'Samsung delivery', null],
            ['ssd@northgate', 'adjust', -2, $day(2, '11:02'), 'Stock check', 'Two damaged'],
            ['rail@northgate', 'out', 19, $day(2, '08:22'), 'Row F build-out', null],
        ];

        $jobs = ['Rack build R12', 'Row F build-out', 'Spine refresh', 'Customer cage 14', 'Break-fix', 'Row B uplift'];
        foreach (['fan' => 1, 'ssd' => 7, 'ddr4' => 3, 'blank' => 12, 'hdd' => 1, 'nvme' => 2, 'psu16' => 1, 'rail' => 9, 'cage' => 1] as $key => $each) {
            for ($drop = 0; $drop < 6; $drop++) {
                $planned[] = ["{$key}@northgate", 'out', $each, $day(4 + $drop * 4, sprintf('%02d:%02d', 9 + $drop, (13 * $drop) % 60)), $jobs[$drop], null];
            }
        }

        $byLevel = collect($planned)->groupBy(0);
        $signed = fn ($row) => $row[1] === 'out' ? -$row[2] : $row[2];

        foreach ($levels as $levelKey => $level) {
            $rows = $byLevel->get($levelKey, collect())->sortBy(fn ($row) => $row[3]->timestamp)->values();
            $running = $level->on_hand - $rows->sum($signed);

            $this->write($level, 'adjust', $running, now()->subDays(45)->setTime(8, 30), 'Opening quantity', null, $running);

            foreach ($rows as $row) {
                $running += $signed($row);

                if ($running < 0) {
                    throw new RuntimeException("Demo ledger for {$levelKey} goes negative.");
                }

                $this->write($level, $row[1], $signed($row), $row[3], $row[4], $row[5], $running);
            }
        }

        $psu = $levels['psu16@northgate'];
        $mistake = Movement::where('stock_level_id', $psu->id)->where('type', MovementType::Out)->where('quantity', -2)->first();
        Movement::where('stock_level_id', $psu->id)->where('type', MovementType::Reversal)
            ->update(['reverses_id' => $mistake->id, 'reference' => 'Undoes '.$mistake->number()]);
    }

    /** Cable and optic lists, parts and per-shelf counts, with a short history. */
    private function network(array $sites): void
    {
        foreach (NetworkList::cases() as $list) {
            foreach ($list->starter() as $name => $medium) {
                NetworkOption::create(['list' => $list, 'name' => $name, 'medium' => $medium]);
            }
        }

        $option = fn (NetworkList $list, string $name) => NetworkOption::where('list', $list)->where('name', $name)->value('id');
        $maker = fn (string $name) => Manufacturer::firstOrCreate(['name' => $name])->id;

        // kind, length, colour, connector, low stock at, counts by site and shelf
        $cables = [
            ['Cat6a', 0.5, 'Grey', 'RJ45', 50, ['northgate' => ['A-01' => 120, 'A-05' => 40]]],
            ['Cat6a', 1, 'Grey', 'RJ45', 200, ['northgate' => ['A-01' => 310, 'A-05' => 200], 'southbank' => ['D-01' => 120], 'van' => [null => 30]]],
            ['Cat6a', 2, 'Blue', 'RJ45', 40, ['northgate' => ['A-01' => 86]]],
            ['Cat6a', 3, 'Blue', 'RJ45', 30, ['northgate' => ['A-01' => 18, 'A-03' => 30]]],
            ['Cat6a', 5, 'Red', 'RJ45', 10, ['northgate' => ['A-03' => 12]]],
            ['Cat5e', 2, 'Grey', 'RJ45', 0, ['northgate' => ['A-05' => 64]]],
            ['MM fibre OM4', 1, null, 'LC-LC', 20, ['northgate' => ['A-02' => 44]]],
            ['MM fibre OM4', 3, null, 'LC-LC', 40, ['northgate' => ['A-02' => 68, 'A-03' => 20], 'southbank' => ['D-01' => 40]]],
            ['MM fibre OM4', 10, null, 'LC-LC', 10, ['northgate' => ['A-03' => 9]]],
            ['SM fibre OS2', 2, null, 'LC-LC', 20, ['northgate' => ['A-02' => 36], 'van' => [null => 10]]],
            ['SM fibre OS2', 10, null, 'LC-LC', 20, ['northgate' => ['A-02' => 22, 'A-03' => 14]]],
            ['SM fibre OS2', 5, null, 'LC-SC', 4, ['northgate' => ['A-03' => 0]]],
            ['DAC twinax', 0.5, null, 'SFP28 to SFP28', 10, ['northgate' => ['A-02' => 8]]],
            ['DAC twinax', 2, null, 'SFP28 to SFP28', 40, ['northgate' => ['A-02' => 176]]],
            ['DAC twinax', 3, null, 'QSFP28 to QSFP28', 20, ['northgate' => ['A-02' => 42]]],
        ];

        // form factor, speed, reach, vendor, low stock at, counts by site and shelf
        $optics = [
            ['SFP+', '10G', 'SR', 'Finisar', 50, ['northgate' => ['A-04' => 144], 'southbank' => ['D-01' => 34], 'van' => [null => 14]]],
            ['SFP+', '10G', 'LR', 'Finisar', 10, ['northgate' => ['A-04' => 26]]],
            ['SFP28', '25G', 'SR', 'Finisar', 36, ['northgate' => ['A-04' => 49]]],
            ['SFP28', '25G', 'LR', null, 8, ['northgate' => ['A-04' => 12, 'A-05' => 6]]],
            ['QSFP28', '100G', 'LR4', 'Cisco', 20, ['northgate' => ['A-04' => 3], 'southbank' => ['D-01' => 12], 'coldstore' => ['K-01' => 6]]],
            ['QSFP28', '100G', 'SR4', null, 10, ['northgate' => ['A-04' => 18]]],
            ['SFP', '1G', 'BASE-T', null, 10, ['northgate' => ['A-05' => 40]]],
            ['QSFP-DD', '400G', 'DR4', 'Cisco', 4, ['northgate' => ['A-04' => 0]]],
        ];

        $parts = [];

        foreach ($cables as [$kind, $length, $colour, $connector, $low, $counts]) {
            $parts[] = [NetworkPart::create([
                'category' => NetworkCategory::Cable, 'kind_id' => $option(NetworkList::CableKind, $kind), 'length_m' => $length,
                'colour_id' => $colour ? $option(NetworkList::Colour, $colour) : null, 'connector_id' => $option(NetworkList::Connector, $connector),
                'low_stock_at' => $low, 'created_by' => $this->admin->id, 'created_by_name' => $this->admin->name,
            ]), $counts];
        }

        foreach ($optics as [$form, $speed, $reach, $vendor, $low, $counts]) {
            $parts[] = [NetworkPart::create([
                'category' => NetworkCategory::Optic, 'kind_id' => $option(NetworkList::FormFactor, $form),
                'speed_id' => $option(NetworkList::Speed, $speed), 'reach_id' => $option(NetworkList::Reach, $reach),
                'manufacturer_id' => $vendor ? $maker($vendor) : null, 'low_stock_at' => $low, 'created_by' => $this->admin->id, 'created_by_name' => $this->admin->name,
            ]), $counts];
        }

        // Recent changes by part label and shelf: signed change, minutes ago.
        $changes = [
            'Cat6a 1 m · Grey · RJ45@A-01' => [[-30, 120], [200, 316]],
            'MM fibre OM4 3 m · LC-LC@A-02' => [[-8, 88]],
            'DAC twinax 2 m · SFP28 to SFP28@A-02' => [[60, 18]],
        ];
        $codedFor = CustomField::where('name', 'codedfor')->first();

        foreach ($parts as [$part, $counts]) {
            $part->load('kind', 'colour', 'connector', 'speed', 'reach', 'manufacturer');

            foreach ($counts as $siteKey => $shelves) {
                foreach ($shelves as $code => $onHand) {
                    $shelf = $code === '' ? null : $this->shelves[$code];
                    $stock = NetworkStock::create([
                        'network_part_id' => $part->id, 'site_id' => $sites[$siteKey]->id, 'shelf_id' => $shelf?->id,
                        'on_hand' => $onHand, 'last_counted_at' => now()->subDays(3)->setTime(15, 0),
                    ]);

                    // Optics are recorded one by one, each with a serial and an In movement.
                    if ($part->category === NetworkCategory::Optic) {
                        $this->optics($part, $stock, $onHand, $codedFor);

                        continue;
                    }

                    $rows = collect($changes[$part->label().'@'.($shelf?->code ?? 'loose')] ?? [])->sortByDesc(1);
                    $running = $onHand - $rows->sum(0);
                    $this->networkMove($stock, MovementType::Adjust, $running, $running, now()->subDays(45)->setTime(9, 0));

                    foreach ($rows as [$change, $minutes]) {
                        $running += $change;
                        $this->networkMove($stock, MovementType::Adjust, $change, $running, now()->subMinutes($minutes));
                    }
                }
            }
        }
    }

    private function optics(NetworkPart $part, NetworkStock $stock, int $count, ?CustomField $codedFor): void
    {
        $prefix = ['Finisar' => 'FNS', 'Cisco' => 'FOC'][$part->manufacturer?->name] ?? 'GT';
        $arrived = now()->subDays(40 - $part->id)->setTime(10, 15);

        for ($n = 1; $n <= $count; $n++) {
            $unit = OpticUnit::create([
                'network_part_id' => $part->id, 'site_id' => $stock->site_id, 'shelf_id' => $stock->shelf_id,
                'serial' => sprintf('%s%02d%02d%04d', $prefix, $part->id, $stock->id, $n), 'created_by' => $this->admin->id, 'created_by_name' => $this->admin->name,
            ]);
            $unit->forceFill(['created_at' => $arrived, 'updated_at' => $arrived])->save();
            NetworkMovement::create([
                'network_part_id' => $part->id, 'network_stock_id' => $stock->id, 'optic_unit_id' => $unit->id, 'site_id' => $stock->site_id,
                'user_id' => $this->admin->id, 'user_name' => $this->admin->name, 'type' => MovementType::In, 'quantity' => 1, 'on_hand_after' => $n,
                'shelf_label' => $stock->shelfLabel(), 'serial' => $unit->serial, 'reference' => 'Opening stock', 'created_at' => $arrived,
            ]);

            if ($codedFor) {
                FieldEntry::create(['custom_field_id' => $codedFor->id, 'subject_type' => $unit->getMorphClass(), 'subject_id' => $unit->id, 'value' => $part->manufacturer?->name ?? 'Generic']);
            }
        }
    }

    private function networkMove(NetworkStock $stock, MovementType $type, int $quantity, int $after, Carbon $at): void
    {
        if ($quantity === 0) {
            return;
        }

        NetworkMovement::create([
            'network_part_id' => $stock->network_part_id, 'network_stock_id' => $stock->id, 'site_id' => $stock->site_id,
            'user_id' => $this->admin->id, 'user_name' => $this->admin->name, 'type' => $type, 'quantity' => $quantity, 'on_hand_after' => $after,
            'shelf_label' => $stock->shelfLabel(), 'created_at' => $at,
        ]);
    }

    private function write(StockLevel $level, string $type, int $quantity, Carbon $at, ?string $reference, ?string $note, int $after): void
    {
        $place = $level->places()->orderByDesc('on_hand')->orderBy('id')->first();

        Movement::create([
            'stock_place_id' => $place->id,
            'batch' => (string) Str::uuid(),
            'item_id' => $level->item_id,
            'site_id' => $level->site_id,
            'stock_level_id' => $level->id,
            'user_id' => $this->admin->id, 'user_name' => $this->admin->name,
            'type' => MovementType::from($type),
            'quantity' => $quantity,
            'on_hand_after' => $after,
            'from_label' => $quantity < 0 ? $place->code() : null,
            'to_label' => $quantity > 0 ? $place->code() : null,
            'reference' => $reference,
            'note' => $note,
            'created_at' => $at,
        ]);
    }
}
