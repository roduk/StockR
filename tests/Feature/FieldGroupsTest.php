<?php

namespace Tests\Feature;

use App\Livewire\Items\Edit;
use App\Livewire\Setup\FieldEditor;
use App\Livewire\Setup\FieldGroups;
use App\Livewire\Setup\ItemTypes;
use App\Models\CustomField;
use App\Models\FieldGroup;
use App\Models\Item;
use App\Models\ItemType;
use App\Models\Shelf;
use Livewire\Livewire;

class FieldGroupsTest extends StockTestCase
{
    private function group(): FieldGroup
    {
        return FieldGroup::where('name', 'Serials and warranty')->firstOrFail();
    }

    private function fieldId(string $name): int
    {
        return CustomField::where('name', $name)->value('id');
    }

    public function test_a_type_expands_its_groups_in_order(): void
    {
        $memory = ItemType::where('name', 'Memory')->first();

        $this->assertSame(['capacitygb', 'mpn', 'serialrecorded', 'warrantyend'], $memory->placements()->map(fn ($entry) => $entry->field->name)->all());
        $this->assertSame('Serials and warranty', $memory->placements()->last()->section->name);
    }

    public function test_item_page_shows_the_group_as_its_own_section(): void
    {
        $this->actingAs($this->staff())
            ->get('/items/'.$this->item('STO-N38-U2')->id)
            ->assertSeeInOrder(['Capacity (GB)', 'Serials and warranty', 'Serial numbers recorded', 'Yes'])
            ->assertDontSee('Warranty ends');
    }

    public function test_item_form_saves_group_fields_and_applies_group_rules(): void
    {
        $this->actingAs($this->manager());
        $group = $this->group();
        $warranty = $group->fieldList->firstWhere('custom_field_id', $this->fieldId('warrantyend'));

        Livewire::test(FieldGroups::class, ['selected' => $group->id])
            ->call('editEntry', $warranty->id)
            ->set('entryForm.mandatory', true)
            ->call('saveEntry')
            ->assertHasNoErrors();

        $shelf = Shelf::where('code', 'B-01')->first();
        $form = Livewire::test(Edit::class)
            ->set('form.name', 'DDR5 32GB RDIMM')
            ->set('form.sku', 'MEM-D5-32R')
            ->set('form.item_type_id', (string) ItemType::where('name', 'Memory')->value('id'))
            ->set('form.room_id', (string) $shelf->room_id)
            ->set('form.shelf_id', (string) $shelf->id)
            ->set('fields.'.$this->fieldId('capacitygb'), '32')
            ->assertSee('Serials and warranty')
            ->call('save')
            ->assertHasErrors('fields.'.$this->fieldId('warrantyend'));

        $form->set('fields.'.$this->fieldId('warrantyend'), '2029-06-30')->call('save')->assertHasNoErrors();
        $this->assertSame('2029-06-30', Item::where('sku', 'MEM-D5-32R')->first()->fieldValueMap()[$this->fieldId('warrantyend')]);
    }

    public function test_adding_a_group_that_clashes_is_refused(): void
    {
        $this->actingAs($this->manager());
        $power = ItemType::where('name', 'Power supply')->first();
        $clashing = FieldGroup::create(['name' => 'Power extras']);
        $clashing->fieldList()->create(['custom_field_id' => $this->fieldId('wattage'), 'position' => 0]);

        Livewire::test(ItemTypes::class, ['selected' => $power->id])
            ->call('addGroup', $clashing->id)
            ->assertToast('already has Wattage');

        $this->assertFalse($power->fieldList()->where('field_group_id', $clashing->id)->exists());

        Livewire::test(ItemTypes::class, ['selected' => $power->id])->call('addGroup', $this->group()->id)->assertToast('was added');
        $this->assertContains($this->fieldId('warrantyend'), $power->fresh()->fieldIds()->all());
    }

    public function test_a_field_cannot_join_a_group_when_a_type_using_it_already_has_it(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(FieldGroups::class, ['selected' => $this->group()->id])
            ->call('addField', $this->fieldId('mpn'))
            ->assertToast('already on Memory');

        $this->assertFalse($this->group()->fieldList()->where('custom_field_id', $this->fieldId('mpn'))->exists());
    }

    public function test_new_field_created_in_a_group_reaches_every_type_using_it(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(FieldEditor::class)
            ->call('open', null, null, $this->group()->id)
            ->set('form.label', 'Asset tag')
            ->call('save')
            ->assertHasNoErrors();

        foreach (['Memory', 'Storage'] as $typeName) {
            $this->assertContains($this->fieldId('assettag'), ItemType::where('name', $typeName)->first()->fieldIds()->all());
        }
    }

    public function test_group_conditions_only_refer_to_the_same_group(): void
    {
        $this->actingAs($this->manager());
        $warranty = $this->group()->fieldList->firstWhere('custom_field_id', $this->fieldId('warrantyend'));

        Livewire::test(FieldGroups::class, ['selected' => $this->group()->id])
            ->call('editEntry', $warranty->id)
            ->set('entryForm.visible_when_field_id', (string) $this->fieldId('capacitygb'))
            ->call('saveEntry')
            ->assertHasErrors('entryForm.visible_when_field_id')
            ->set('entryForm.visible_when_field_id', (string) $this->fieldId('serialrecorded'))
            ->set('entryForm.visible_when_operator', 'equals')
            ->set('entryForm.visible_when_value', '1')
            ->call('saveEntry')
            ->assertHasNoErrors();
    }

    public function test_deleting_a_group_removes_it_from_types_but_keeps_the_fields(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(FieldGroups::class, ['selected' => $this->group()->id])->call('deleteGroup');

        $this->assertNotContains($this->fieldId('warrantyend'), ItemType::where('name', 'Storage')->first()->fieldIds()->all());
        $this->assertNotNull(CustomField::where('name', 'warrantyend')->first());
    }

    public function test_groups_screen_is_for_stock_managers(): void
    {
        $this->actingAs($this->manager())->get('/setup/groups')->assertOk()->assertSee('Serials and warranty');
        $this->actingAs($this->staff())->get('/setup/groups')->assertForbidden();
    }
}
