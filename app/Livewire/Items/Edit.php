<?php

namespace App\Livewire\Items;

use App\Livewire\Concerns\KeepsDraft;
use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Livewire\Concerns\UsesWorkingSite;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemPhoto;
use App\Models\ItemType;
use App\Models\Manufacturer;
use App\Models\Room;
use App\Models\Shelf;
use App\Models\Site;
use App\Models\Tag;
use App\Services\StockLedger;
use App\Support\CustomFieldForm;
use App\Support\Features;
use App\Support\Place;
use App\Support\Settings;
use App\Support\Sku;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class Edit extends Component
{
    use KeepsDraft, ReportsFailures, Toasts, UsesWorkingSite, WithFileUploads;

    public ?Item $item = null;

    public array $form = [
        'name' => '', 'sku' => '', 'item_type_id' => '', 'manufacturer_id' => '', 'description' => '',
        'tracking' => 'quantity', 'barcode' => '', 'low_stock_at' => '',
        'site_id' => '', 'room_id' => '', 'shelf_id' => '', 'container_id' => '', 'opening' => '0',
        'tags' => [],
    ];

    /** Custom field values keyed by custom field id. */
    public array $fields = [];

    /** @var array<int, mixed> */
    public array $uploads = [];

    /** @var list<int> */
    public array $removedPhotos = [];

    public function mount(?Item $item = null): void
    {
        $this->item = $item?->exists ? $item->load('type.fieldList', 'fieldValues') : null;
        $site = $this->site;

        if ($this->item) {
            $level = $this->item->stockLevels()->where('site_id', $site->id)->with('shelf')->first();
            $this->form = array_merge($this->form, [
                'name' => $this->item->name,
                'sku' => $this->item->sku,
                'item_type_id' => (string) $this->item->item_type_id,
                'manufacturer_id' => (string) $this->item->manufacturer_id,
                'description' => (string) $this->item->description,
                'tracking' => $this->item->tracking,
                'barcode' => (string) $this->item->barcode,
                'low_stock_at' => (string) ($level->low_stock_at ?? $this->item->low_stock_at),
                'site_id' => (string) $site->id,
                'room_id' => (string) ($level?->shelf?->room_id ?? $level?->room_id ?? ''),
                'shelf_id' => (string) ($level?->shelf_id ?? ''),
                'container_id' => (string) ($level?->container_id ?? ''),
                'tags' => $this->item->tags()->pluck('tags.id')->map(fn ($id) => (string) $id)->all(),
            ]);
            $this->fields = CustomFieldForm::fromItem($this->item);

            return;
        }

        $this->form['site_id'] = (string) $site->id;
        $this->form['low_stock_at'] = (string) Settings::get('default_low_stock_at');
    }

    public function draftFields(): array
    {
        return ['form', 'fields'];
    }

    protected function draftName(): string
    {
        return 'item:'.($this->item?->id ?? 'new');
    }

    protected function draftRestored(): void
    {
        unset($this->type, $this->visibleFields, $this->rooms, $this->shelves, $this->containers, $this->selectedSite);
    }

    public function updatedForm($value, string $key): void
    {
        unset($this->type, $this->visibleFields);

        match ($key) {
            'site_id' => $this->form = array_merge($this->form, ['room_id' => '', 'shelf_id' => '', 'container_id' => '']),
            'room_id' => $this->form = array_merge($this->form, ['shelf_id' => '', 'container_id' => '']),
            'shelf_id' => $this->form['container_id'] = '',
            // A new type brings its own fields, starting at their defaults.
            'item_type_id' => $this->fields = CustomFieldForm::defaults($this->type),
            default => null,
        };
    }

    public function updatedFields(): void
    {
        unset($this->visibleFields);
    }

    public function dropUpload(int $index): void
    {
        unset($this->uploads[$index]);
        $this->uploads = array_values($this->uploads);
    }

    public function removePhoto(int $id): void
    {
        $this->removedPhotos[] = $id;
    }

    public function cancel()
    {
        $this->forgetDraft();

        return $this->redirect($this->item ? route('items.show', $this->item) : route('items.index'));
    }

    /** Deletes the item for good: only when no site holds any. */
    public function deleteItem()
    {
        $this->authorize('edit-items');
        abort_unless($this->item, 404);

        if (! $this->item->isOutEverywhere()) {
            $this->addError('delete', 'Some is still in stock. Check it all out before deleting the item.');

            return null;
        }

        $name = $this->item->name;
        $this->item->deleteForGood();
        $this->forgetDraft();
        $this->toast($name.' deleted.');

        return $this->redirect(route('items.index'));
    }

    #[Computed]
    public function type(): ?ItemType
    {
        return $this->form['item_type_id'] ? ItemType::with('fieldList')->find($this->form['item_type_id']) : null;
    }

    /** Fields shown right now, after each field's show-when condition. */
    #[Computed]
    public function visibleFields()
    {
        return CustomFieldForm::visible($this->type, $this->fields);
    }

    #[Computed]
    public function sites()
    {
        return auth()->user()->accessibleSites();
    }

    #[Computed]
    public function rooms()
    {
        return Room::where('site_id', $this->form['site_id'] ?: 0)->orderBy('name')->get();
    }

    #[Computed]
    public function shelves()
    {
        return Shelf::where('room_id', $this->form['room_id'] ?: 0)->orderBy('code')->get();
    }

    #[Computed]
    public function containers()
    {
        return Container::where('shelf_id', $this->form['shelf_id'] ?: 0)->orderBy('code')->get();
    }

    #[Computed]
    public function selectedSite(): ?Site
    {
        return $this->sites->firstWhere('id', (int) $this->form['site_id']);
    }

    public function save(StockLedger $ledger)
    {
        $this->form['sku'] = trim($this->form['sku']);

        $data = $this->validate([
            'form.name' => 'required|string|max:160',
            'form.sku' => ['nullable', 'string', 'max:60', Rule::unique('items', 'sku')->ignore($this->item?->id)],
            'form.item_type_id' => 'nullable|exists:item_types,id',
            'form.manufacturer_id' => 'nullable|exists:manufacturers,id',
            'form.description' => 'nullable|string|max:2000',
            'form.tracking' => 'required|in:quantity,serial',
            'form.barcode' => 'nullable|string|max:60',
            'form.low_stock_at' => 'nullable|integer|min:0',
            // Where stock sits is only asked for a new item; after that, check in and Move set it.
            'form.site_id' => $this->item ? 'nullable' : ['required', Rule::in($this->sites->pluck('id'))],
            // A new item goes in a room; the shelf and container are optional.
            'form.room_id' => $this->item || $this->selectedSite?->is_mobile ? 'nullable' : 'required|exists:rooms,id',
            'form.shelf_id' => 'nullable|exists:shelves,id',
            'form.container_id' => 'nullable|exists:containers,id',
            'form.opening' => 'nullable|integer|min:0',
            'form.tags' => 'array',
            'form.tags.*' => 'integer|exists:tags,id',
            'uploads.*' => 'image|max:8192',
            ...CustomFieldForm::rules($this->type, $this->fields, $this->item),
        ], [
            'form.sku.unique' => 'Another item already uses this SKU.',
            'form.room_id.required' => 'Choose the room this item lives in.',
            'form.site_id.in' => 'Choose a site you have access to.',
        ], CustomFieldForm::attributes($this->type))['form'];

        $item = DB::transaction(function () use ($data, $ledger) {
            // A blank SKU gets the next generated one, worked out inside the
            // transaction so two people saving at once do not pick the same.
            $data['sku'] = $data['sku'] ?: Sku::next();
            $item = $this->item ?? new Item(['created_by' => auth()->id(), 'created_by_name' => auth()->user()->name]);
            $item->fill([
                'name' => $data['name'],
                'sku' => $data['sku'],
                'item_type_id' => $data['item_type_id'] ?: null,
                'manufacturer_id' => $data['manufacturer_id'] ?: null,
                'description' => $data['description'] ?: null,
                'tracking' => $data['tracking'],
                'barcode' => $data['barcode'] ?: null,
                'low_stock_at' => (int) ($data['low_stock_at'] ?: 0),
            ]);
            if (! Sku::isGenerated($data['sku'])) {
                $item->thumb_label ??= Str::of($data['sku'])->before('-')->limit(6, '')->toString();
            }
            $item->save();

            if (Features::tags()) {
                $item->setTags(array_map('intval', $data['tags'] ?? []));
            }

            CustomFieldForm::save($item->load('type.fieldList'), $this->fields);
            // Field values are part of what search finds, and they save after the item.
            $item->unsetRelation('fieldValues')->searchable();

            if ($this->item) {
                $ledger->levelFor($item, $this->site)->update(['low_stock_at' => $item->low_stock_at]);
            } else {
                $site = Site::findOrFail($data['site_id']);
                $level = $ledger->levelFor($item, $site);
                $level->update(['low_stock_at' => $item->low_stock_at]);
                $where = Place::fromToken(match (true) {
                    (bool) $data['container_id'] => 'container-'.$data['container_id'],
                    (bool) $data['shelf_id'] => 'shelf-'.$data['shelf_id'],
                    (bool) $data['room_id'] && ! $site->is_mobile => 'room-'.$data['room_id'],
                    default => 'loose',
                }, $site);
                $ledger->placeFor($level, $where);
                $ledger->open($level, auth()->user(), (int) ($data['opening'] ?: 0), $where);
            }

            foreach (ItemPhoto::where('item_id', $item->id)->whereIn('id', $this->removedPhotos)->get() as $photo) {
                Storage::disk('public')->delete($photo->path);
                $photo->delete();
            }

            $position = (int) $item->photos()->max('position');
            foreach ($this->uploads as $upload) {
                $item->photos()->create(['path' => $upload->store('items/'.$item->id, 'public'), 'position' => ++$position]);
            }

            return $item;
        });

        $this->forgetDraft();
        $this->toast($this->item ? 'Saved.' : 'Item created.');

        return $this->redirect(route('items.show', $item));
    }

    protected function validationAttributes(): array
    {
        return [
            'form.name' => 'item name', 'form.sku' => 'SKU', 'form.item_type_id' => 'type', 'form.manufacturer_id' => 'manufacturer',
            'form.description' => 'description', 'form.barcode' => 'barcode', 'form.low_stock_at' => 'low stock level',
            'form.site_id' => 'site', 'form.room_id' => 'room', 'form.shelf_id' => 'shelf', 'form.container_id' => 'container', 'form.opening' => 'opening quantity',
            'form.tags.*' => 'tag',
            'uploads.*' => 'photo',
        ];
    }

    public function render()
    {
        return view('livewire.items.edit', [
            'types' => ItemType::orderBy('name')->get(),
            'manufacturers' => Manufacturer::orderBy('name')->get(),
            'tags' => Features::tags() ? Tag::orderBy('name')->get() : collect(),
            'photos' => $this->item?->photos()->whereNotIn('id', $this->removedPhotos)->get() ?? collect(),
            'nextSku' => Sku::next(),
        ])->title($this->item ? 'Edit '.$this->item->name : 'New item');
    }
}
