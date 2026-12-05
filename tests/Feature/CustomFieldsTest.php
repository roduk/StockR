<?php

namespace Tests\Feature;

use App\Livewire\Items\Edit;
use App\Livewire\Items\Index;
use App\Livewire\Setup\FieldEditor;
use App\Livewire\Setup\ItemTypes;
use App\Livewire\Setup\Manufacturers;
use App\Models\CustomField;
use App\Models\Item;
use App\Models\ItemType;
use App\Models\Manufacturer;
use App\Models\Shelf;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

class CustomFieldsTest extends StockTestCase
{
    public function test_manager_creates_a_field_straight_onto_a_type(): void
    {
        $this->actingAs($this->manager());
        $type = ItemType::where('name', 'Mounting')->first();

        Livewire::test(FieldEditor::class)
            ->call('open', null, $type->id)
            ->set('form.label', 'Rack units')
            ->assertSet('form.name', 'rackunits')
            ->set('form.type', 'single')
            ->set('form.options', "1U\n2U\n4U")
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('field-saved');

        $field = CustomField::where('name', 'rackunits')->firstOrFail();
        $this->assertSame(['1U', '2U', '4U'], $field->options);
        $this->assertTrue($type->fieldList()->where('custom_field_id', $field->id)->exists());
    }

    public function test_field_name_and_type_are_fixed_after_creation(): void
    {
        $this->actingAs($this->manager());
        $field = CustomField::where('name', 'wattage')->first();

        Livewire::test(FieldEditor::class)
            ->call('open', $field->id)
            ->set('form.name', 'changed')
            ->set('form.type', 'checkbox')
            ->set('form.label', 'Rated wattage')
            ->call('save')
            ->assertHasNoErrors();

        $field->refresh();
        $this->assertSame('wattage', $field->name);
        $this->assertSame('text', $field->type->value);
        $this->assertSame('Rated wattage', $field->label);
    }

    public function test_selection_fields_need_options(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(FieldEditor::class)
            ->call('open')
            ->set('form.label', 'Colour')
            ->set('form.type', 'single')
            ->set('form.options', 'Grey')
            ->call('save')
            ->assertHasErrors('form.options');
    }

    public function test_type_field_list_reorders_and_sets_rules(): void
    {
        $this->actingAs($this->manager());
        $type = ItemType::where('name', 'Power supply')->first();
        $mpn = $type->fieldList()->whereHas('field', fn ($field) => $field->where('name', 'mpn'))->first();

        Livewire::test(ItemTypes::class, ['selected' => $type->id])
            ->call('reorder', $mpn->id, 0)
            ->call('editEntry', $mpn->id)
            ->set('entryForm.mandatory', true)
            ->set('entryForm.label_override', 'Delta part no.')
            ->call('saveEntry')
            ->assertHasNoErrors();

        $first = $type->fresh()->fieldList->first();
        $this->assertSame($mpn->id, $first->id);
        $this->assertTrue($first->mandatory);
        $this->assertSame('Delta part no.', $first->label());
    }

    public function test_item_form_enforces_type_rules_and_saves_values(): void
    {
        $this->actingAs($this->staff());
        $type = ItemType::where('name', 'Power supply')->first();
        $fields = CustomField::pluck('id', 'name');
        $shelf = Shelf::where('code', 'C-01')->first();

        $form = Livewire::test(Edit::class)
            ->set('form.name', 'PSU 2400W Titanium')
            ->set('form.sku', 'pwr-24-ti')
            ->set('form.item_type_id', (string) $type->id)
            ->set('form.manufacturer_id', (string) Manufacturer::where('name', 'Delta')->value('id'))
            ->set('form.room_id', (string) $shelf->room_id)
            ->set('form.shelf_id', (string) $shelf->id)
            ->set('form.opening', '4')
            ->call('save')
            ->assertHasErrors(["fields.{$fields['wattage']}", "fields.{$fields['efficiency']}"]);

        $form->set("fields.{$fields['wattage']}", '2400')
            ->set("fields.{$fields['efficiency']}", 'Titanium')
            ->set("fields.{$fields['mpn']}", 'has spaces')
            ->call('save')
            ->assertHasErrors("fields.{$fields['mpn']}")
            ->set("fields.{$fields['mpn']}", 'DPS2400AB')
            ->call('save')
            ->assertHasNoErrors();

        $item = Item::where('sku', 'pwr-24-ti')->firstOrFail();
        $this->assertSame(4, $this->level('pwr-24-ti')->on_hand);
        $this->assertSame('Titanium', $item->fieldValueMap()[$fields['efficiency']]);
        $this->assertSame('Delta', $item->manufacturer->name);
    }

    public function test_conditional_field_only_applies_when_its_condition_holds(): void
    {
        $this->actingAs($this->staff());
        $storage = ItemType::where('name', 'Storage')->first();
        $fields = CustomField::pluck('id', 'name');
        $shelf = Shelf::where('code', 'B-03')->first();

        $form = Livewire::test(Edit::class)
            ->set('form.name', 'SATA SSD 1.92TB 2.5in')
            ->set('form.sku', 'STO-S19-25')
            ->set('form.item_type_id', (string) $storage->id)
            ->set('form.room_id', (string) $shelf->room_id)
            ->set('form.shelf_id', (string) $shelf->id)
            ->set("fields.{$fields['capacitygb']}", '1920')
            ->set("fields.{$fields['interface']}", 'SATA');

        $this->assertNotContains($fields['endurance'], $form->instance()->visibleFields->pluck('custom_field_id')->all());

        $form->set("fields.{$fields['interface']}", 'NVMe');
        $this->assertContains($fields['endurance'], $form->instance()->visibleFields->pluck('custom_field_id')->all());

        $form->set("fields.{$fields['interface']}", 'SATA')->set("fields.{$fields['endurance']}", '3')->call('save')->assertHasNoErrors();
        $this->assertArrayNotHasKey($fields['endurance'], Item::where('sku', 'STO-S19-25')->first()->fieldValueMap());
    }

    public function test_unique_per_type_rejects_a_repeat(): void
    {
        $this->actingAs($this->staff());
        $storage = ItemType::where('name', 'Storage')->first();
        $fields = CustomField::pluck('id', 'name');
        $shelf = Shelf::where('code', 'B-03')->first();

        Livewire::test(Edit::class)
            ->set('form.name', 'NVMe 3.84TB spare')
            ->set('form.sku', 'STO-N38-SP')
            ->set('form.item_type_id', (string) $storage->id)
            ->set('form.room_id', (string) $shelf->room_id)
            ->set('form.shelf_id', (string) $shelf->id)
            ->set("fields.{$fields['capacitygb']}", '3840')
            ->set("fields.{$fields['interface']}", 'NVMe')
            ->set("fields.{$fields['mpn']}", 'MZQL23T8HCLS00A07')
            ->call('save')
            ->assertHasErrors("fields.{$fields['mpn']}");
    }

    public function test_manufacturers_are_managed_from_their_own_list(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(Manufacturers::class)
            ->set('name', 'Arista')->call('add')->assertHasNoErrors()
            ->set('name', ' Arista ')->call('add')->assertHasErrors('name');

        $this->actingAs($this->staff());
        Livewire::test(Manufacturers::class)->set('name', 'Juniper')->call('add')->assertForbidden();
    }

    public function test_import_fills_custom_fields_by_name(): void
    {
        $this->actingAs($this->staff());
        $csv = UploadedFile::fake()->createWithContent('items.csv', "name,sku,type,manufacturer,wattage,efficiency\nPSU 2400W Titanium,PWR-24-TI,Power supply,Delta,2400,Titanium\n");

        Livewire::test(Index::class)->set('csv', $csv)->call('import');

        $item = Item::where('sku', 'PWR-24-TI')->firstOrFail();
        $this->assertSame('Power supply', $item->type->name);
        $this->assertSame('2400', $item->fieldValueMap()[CustomField::where('name', 'wattage')->value('id')]);
    }
}
