<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Enums\NetworkList;
use App\Livewire\Network\CableCheck;
use App\Livewire\Network\CableKind;
use App\Livewire\Network\Cables;
use App\Livewire\Network\OpticCheck;
use App\Livewire\Network\Optics;
use App\Livewire\Network\OpticType;
use App\Livewire\Setup\NetworkLists;
use App\Models\CustomField;
use App\Models\FieldEntry;
use App\Models\NetworkMovement;
use App\Models\NetworkOption;
use App\Models\NetworkPart;
use App\Models\NetworkStock;
use App\Models\OpticUnit;
use App\Models\Shelf;
use App\Models\Site;
use App\Services\NetworkLedger;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class NetworkTest extends StockTestCase
{
    private function cable(string $label): NetworkPart
    {
        return NetworkPart::with('kind', 'colour', 'connector')->where('category', 'cable')->get()->first(fn ($part) => $part->label() === $label)
            ?? $this->fail("No cable {$label}");
    }

    private function optic(string $label): NetworkPart
    {
        return NetworkPart::with('kind', 'speed', 'reach', 'manufacturer')->where('category', 'optic')->get()->first(fn ($part) => $part->label() === $label)
            ?? $this->fail("No optic {$label}");
    }

    private function shelf(string $code): Shelf
    {
        return Shelf::where('code', $code)->firstOrFail();
    }

    private function onShelf(NetworkPart $part, ?Shelf $shelf, ?Site $site = null): int
    {
        return (int) NetworkStock::where('network_part_id', $part->id)->where('site_id', ($site ?? $this->northgate())->id)
            ->where('shelf_id', $shelf?->id)->value('on_hand');
    }

    private function field(string $name): int
    {
        return CustomField::where('name', $name)->value('id');
    }

    public function test_demo_network_ledger_ends_on_every_count(): void
    {
        foreach (NetworkStock::where('on_hand', '>', 0)->get() as $stock) {
            $last = NetworkMovement::where('network_stock_id', $stock->id)->orderByDesc('created_at')->orderByDesc('id')->first();
            $this->assertSame($stock->on_hand, $last->on_hand_after, "Ledger for network stock {$stock->id} does not end on its count.");
        }
    }

    public function test_demo_optics_each_have_a_serial(): void
    {
        foreach (NetworkStock::whereHas('part', fn ($part) => $part->where('category', 'optic'))->get() as $stock) {
            $units = OpticUnit::inStock()->where('network_part_id', $stock->network_part_id)->where('site_id', $stock->site_id)->where('shelf_id', $stock->shelf_id)->count();
            $this->assertSame($stock->on_hand, $units);
        }
    }

    public function test_cables_overview_lists_kinds_with_named_totals(): void
    {
        $this->actingAs($this->staff())
            ->get('/cables')
            ->assertOk()
            ->assertSee('At Northgate DC')
            ->assertSee(route('network.cables.kind', 'cat6a'))
            ->assertSeeInOrder(['Cat5e', 'Cat6a', 'DAC twinax', 'MM fibre OM4', 'SM fibre OS2'])
            ->assertSee('1 line out')
            ->assertDontSee('LR4');
    }

    public function test_a_kind_page_shows_each_line_by_shelf_with_site_and_room_totals(): void
    {
        $this->actingAs($this->staff())
            ->get('/cables/cat6a')
            ->assertOk()
            ->assertSee('Room: Hall A')
            ->assertSeeInOrder(['Northgate DC', 'whole site', 'Hall A', 'this room', 'A-01', 'A-02', 'A-03'])
            ->assertSeeInOrder(['Length', 'Colour', 'Connector', '0.5m', 'Grey', 'RJ45', '1m', 'Grey', 'RJ45', '2m', 'Blue', 'RJ45']);

        $this->actingAs($this->staff())->get('/cables/no-such-kind')->assertNotFound();
    }

    public function test_removing_cables_asks_the_cable_fields_and_logs_who_did_it(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff);
        $part = $this->cable('Cat6a · 2m · Blue · RJ45');
        $ticket = $this->field('ticket');

        Livewire::test(CableKind::class, ['kind' => 'cat6a'])
            ->call('openMove', $part->id, 'out')
            ->assertSet('moveForm.shelf', (string) $this->shelf('A-01')->id)
            ->set('moveForm.quantity', '6')
            ->set("asked.{$ticket}", 'CHG-1093')
            ->call('saveMove')
            ->assertHasNoErrors()
            ->assertToast('Removed 6 × Cat6a · 2m · Blue · RJ45 from A-01. Now 80 there.');

        $this->assertSame(80, $this->onShelf($part, $this->shelf('A-01')));
        $movement = NetworkMovement::where('network_part_id', $part->id)->latest('id')->first();
        $this->assertSame(MovementType::Out, $movement->type);
        $this->assertSame(-6, $movement->quantity);
        $this->assertSame($staff->id, $movement->user_id);
        $this->assertSame('CHG-1093', $movement->fieldEntries()->where('custom_field_id', $ticket)->value('value'));
    }

    public function test_the_dialog_narrows_a_cable_by_length_colour_and_connector(): void
    {
        $this->actingAs($this->staff());
        $blue = $this->cable('Cat6a · 3m · Blue · RJ45');

        Livewire::test(CableKind::class, ['kind' => 'cat6a'])
            ->call('openMove', null, 'in')
            ->assertSet('moveForm.kind', (string) $blue->kind_id)
            ->assertSet('moveForm.part', '')
            ->set('moveForm.length', '3')
            ->assertSet('moveForm.colour', (string) $blue->colour_id)
            ->assertSet('moveForm.connector', (string) $blue->connector_id)
            ->assertSet('moveForm.part', (string) $blue->id)
            ->set('moveForm.length', '0.5')
            ->assertSet('moveForm.part', (string) $this->cable('Cat6a · 0.5m · Grey · RJ45')->id);
    }

    public function test_cables_cannot_go_below_zero_or_onto_another_sites_shelf(): void
    {
        $this->actingAs($this->staff());
        $part = $this->cable('Cat6a · 2m · Blue · RJ45');

        Livewire::test(CableKind::class, ['kind' => 'cat6a'])
            ->call('openMove', $part->id, 'out')
            ->set('moveForm.quantity', '500')
            ->call('saveMove')
            ->assertHasErrors('moveForm.quantity');
        $this->assertSame(86, $this->onShelf($part, $this->shelf('A-01')));

        $this->expectException(ValidationException::class);
        app(NetworkLedger::class)->moveCables($part, $this->northgate(), $this->shelf('D-01')->load('room'), MovementType::In, 5, $this->staff());
    }

    public function test_undo_puts_cables_back_and_is_for_admins(): void
    {
        $this->actingAs($this->staff());
        $part = $this->cable('Cat6a · 2m · Blue · RJ45');
        $movement = app(NetworkLedger::class)->moveCables($part, $this->northgate(), $this->shelf('A-01'), MovementType::Out, 16, $this->staff());

        Livewire::test(CableKind::class, ['kind' => 'cat6a'])->call('undo', $movement->id)->assertForbidden();

        $this->actingAs($this->manager());
        Livewire::test(CableKind::class, ['kind' => 'cat6a'])->call('undo', $movement->id)->assertForbidden();

        $this->actingAs($this->admin());
        Livewire::test(CableKind::class, ['kind' => 'cat6a'])->call('undo', $movement->id)->assertToast('Undone');
        $this->assertSame(86, $this->onShelf($part, $this->shelf('A-01')));

        Livewire::test(CableKind::class, ['kind' => 'cat6a'])->call('undo', $movement->id)->assertHasErrors('movement');
    }

    public function test_mobile_sites_hold_cables_loose(): void
    {
        $staff = $this->staff();
        $van = Site::where('name', 'Van 4 (field)')->first();
        $staff->sites()->attach($van->id);
        $staff->forceFill(['current_site_id' => $van->id])->save();
        $this->actingAs($staff);
        $part = $this->cable('Cat6a · 1m · Grey · RJ45');

        Livewire::test(CableKind::class, ['kind' => 'cat6a'])
            ->assertSee('Loose')
            ->call('openMove', $part->id, 'in')
            ->assertSet('moveForm.shelf', 'loose')
            ->set('moveForm.quantity', '6')
            ->call('saveMove')
            ->assertHasNoErrors();
        $this->assertSame(36, $this->onShelf($part, null, $van));
    }

    public function test_cable_stock_check_counts_a_shelf_and_adds_lines_found_there(): void
    {
        $this->actingAs($this->staff());
        $part = $this->cable('Cat6a · 2m · Blue · RJ45');
        $found = $this->cable('Cat5e · 2m · Grey · RJ45');

        Livewire::test(CableCheck::class)
            ->set('code', 'a-01')
            ->call('open')
            ->assertSet("counts.{$part->id}", '86')
            ->set("counts.{$part->id}", '80')
            ->assertSee('−6')
            ->set('addLine', (string) $found->id)
            ->set("found.{$found->id}", '4')
            ->call('save')
            ->assertHasNoErrors()
            ->assertToast('Shelf A-01 checked: 5 lines, 2 counts corrected.');

        $this->assertSame(80, $this->onShelf($part, $this->shelf('A-01')));
        $this->assertSame(4, $this->onShelf($found, $this->shelf('A-01')));
        $this->assertSame(MovementType::Adjust, NetworkMovement::where('network_part_id', $part->id)->latest('id')->value('type'));
        $this->assertTrue(NetworkStock::where('network_part_id', $part->id)->where('shelf_id', $this->shelf('A-01')->id)->first()->last_counted_at->isToday());
    }

    public function test_adding_a_cable_line_refuses_duplicates_and_drops_colour_on_fibre(): void
    {
        $this->actingAs($this->staff());
        $option = fn (NetworkList $list, string $name) => (string) NetworkOption::where('list', $list)->where('name', $name)->value('id');

        Livewire::test(Cables::class)
            ->call('openPart')
            ->set('partForm.kind_id', $option(NetworkList::CableKind, 'Cat6a'))
            ->set('partForm.length_m', '2')
            ->set('partForm.colour_id', $option(NetworkList::Colour, 'Blue'))
            ->set('partForm.connector_id', $option(NetworkList::Connector, 'RJ45'))
            ->call('savePart')
            ->assertHasErrors('partForm.kind_id')
            ->set('partForm.length_m', '7.5')
            ->call('savePart')
            ->assertHasNoErrors()
            ->assertRedirect(route('network.cables.kind', 'cat6a'));
        $this->cable('Cat6a · 7.5m · Blue · RJ45');

        $form = Livewire::test(Cables::class)
            ->call('openPart')
            ->set('partForm.kind_id', $option(NetworkList::CableKind, 'Cat6a'))
            ->set('partForm.colour_id', $option(NetworkList::Colour, 'Red'))
            ->set('partForm.connector_id', $option(NetworkList::Connector, 'RJ45'))
            ->set('partForm.kind_id', $option(NetworkList::CableKind, 'SM fibre OS2'))
            ->assertSet('partForm.colour_id', '')
            ->assertSet('partForm.connector_id', '');

        $this->assertNotContains('RJ45', $form->instance()->connectors->pluck('name')->all());
        $this->assertContains('LC-LC', $form->instance()->connectors->pluck('name')->all());
    }

    public function test_a_line_with_stock_cannot_be_deleted(): void
    {
        $this->actingAs($this->staff());
        $part = $this->cable('Cat6a · 5m · Red · RJ45');

        Livewire::test(CableKind::class, ['kind' => 'cat6a'])->call('openPart', $part->id)->assertSee('count them down to 0')->call('deletePart')->assertHasErrors('partForm.delete');

        app(NetworkLedger::class)->countCables($part, $this->northgate(), $this->shelf('A-03'), 0, $this->staff());
        Livewire::test(CableKind::class, ['kind' => 'cat6a'])->call('openPart', $part->id)->call('deletePart')->assertHasNoErrors();
        $this->assertNull(NetworkPart::find($part->id));
    }

    public function test_optics_overview_lists_types_by_form_factor(): void
    {
        $part = $this->optic('QSFP28 100G-LR4 Cisco');

        $this->actingAs($this->staff())
            ->get('/optics')
            ->assertOk()
            ->assertSee('QSFP28')
            ->assertSee('100G-LR4')
            ->assertSee(route('network.optics.type', $part->slug()))
            ->assertDontSee('Cat6a');

        $this->actingAs($this->staff())->get('/items')->assertDontSee('Cat6a')->assertDontSee('QSFP28');
    }

    public function test_an_optic_type_is_form_factor_speed_reach_and_vendor(): void
    {
        $this->actingAs($this->staff());
        $option = fn (NetworkList $list, string $name) => (string) NetworkOption::where('list', $list)->where('name', $name)->value('id');

        Livewire::test(Optics::class)
            ->call('openPart')
            ->set('partForm.kind_id', $option(NetworkList::FormFactor, 'SFP+'))
            ->set('partForm.speed_id', $option(NetworkList::Speed, '10G'))
            ->set('partForm.reach_id', $option(NetworkList::Reach, 'SR'))
            ->call('savePart')
            ->assertHasNoErrors()
            ->assertRedirect(route('network.optics.type', 'sfp-10g-sr-generic'));
    }

    public function test_the_type_page_lists_each_optic_by_serial(): void
    {
        $part = $this->optic('QSFP28 100G-LR4 Cisco');
        $serials = OpticUnit::inStock()->where('network_part_id', $part->id)->where('site_id', $this->northgate()->id)->pluck('serial');

        $response = $this->actingAs($this->staff())->get('/optics/'.$part->slug())->assertOk()->assertSee('Coded for');
        $serials->each(fn ($serial) => $response->assertSee($serial));
        $this->assertCount(3, $serials);
        $this->actingAs($this->staff())->get('/optics/no-such-optic')->assertNotFound();
    }

    public function test_adding_optics_records_each_serial_with_its_fields(): void
    {
        $this->actingAs($this->staff());
        $part = $this->optic('SFP+ 10G-SR Finisar');
        $firmware = $this->field('firmware');

        Livewire::test(OpticType::class, ['part' => $part->slug()])
            ->call('openAdd')
            ->assertSet('addForm.shelf', (string) $this->shelf('A-04')->id)
            ->set('addForm.serial', "fns-new-1\nstray")
            ->call('addSerial')
            ->assertSet('serials', ['FNS-NEW-1', 'STRAY'])
            ->call('dropSerial', 'STRAY')
            ->set('addForm.serial', 'fns-new-2')
            ->set("unitFields.{$firmware}", '1.04')
            ->call('saveAdd')
            ->assertHasNoErrors()
            ->assertToast('Added 2 optics to A-04.');

        $this->assertSame(146, $this->onShelf($part, $this->shelf('A-04')));
        $unit = OpticUnit::where('serial', 'FNS-NEW-2')->firstOrFail();
        $this->assertSame('1.04', FieldEntry::where('subject_type', $unit->getMorphClass())->where('subject_id', $unit->id)->where('custom_field_id', $firmware)->value('value'));
        $this->assertSame('FNS-NEW-2', NetworkMovement::latest('id')->value('serial'));
    }

    public function test_a_serial_already_in_stock_is_refused(): void
    {
        $this->actingAs($this->staff());
        $part = $this->optic('SFP+ 10G-SR Finisar');
        $taken = OpticUnit::inStock()->where('network_part_id', $part->id)->value('serial');

        Livewire::test(OpticType::class, ['part' => $part->slug()])
            ->call('openAdd')
            ->set('addForm.serial', $taken)
            ->call('addSerial')
            ->assertSee('Already in stock at Northgate DC on A-04')
            ->call('saveAdd')
            ->assertHasErrors('serials');

        $this->assertSame(144, $this->onShelf($part, $this->shelf('A-04')));
    }

    public function test_removing_optics_by_serial_asks_the_optic_fields_and_can_be_undone(): void
    {
        $this->actingAs($this->staff());
        $part = $this->optic('SFP+ 10G-SR Finisar');
        $units = OpticUnit::inStock()->where('network_part_id', $part->id)->where('shelf_id', $this->shelf('A-04')->id)->orderBy('serial')->take(2)->get();
        $ticket = $this->field('ticket');

        Livewire::test(OpticType::class, ['part' => $part->slug()])
            ->set('ticked', [$units[0]->id])
            ->call('openRemove')
            ->assertSet('removeSerials', [$units[0]->serial])
            ->set('removeForm.serial', strtolower($units[1]->serial))
            ->call('addRemoveSerial')
            ->set('removeForm.serial', 'NOPE-123')
            ->call('addRemoveSerial')
            ->assertHasErrors('removeSerials')
            ->set("removeAsked.{$ticket}", 'INC-48211')
            ->call('saveRemove')
            ->assertToast('Removed 2 optics');

        $this->assertSame(142, $this->onShelf($part, $this->shelf('A-04')));
        $this->assertNotNull($units[0]->fresh()->removed_at);
        $out = NetworkMovement::where('optic_unit_id', $units[1]->id)->latest('id')->first();
        $this->assertSame(MovementType::Out, $out->type);
        $this->assertSame('INC-48211', $out->fieldEntries()->value('value'));

        $this->actingAs($this->admin());
        Livewire::test(OpticType::class, ['part' => $part->slug()])->call('undo', $out->id)->assertHasNoErrors();
        $this->assertNull($units[1]->fresh()->removed_at);
        $this->assertSame(143, $this->onShelf($part, $this->shelf('A-04')));
    }

    public function test_ticked_optics_move_to_another_shelf(): void
    {
        $this->actingAs($this->staff());
        $part = $this->optic('SFP+ 10G-SR Finisar');
        $unit = OpticUnit::inStock()->where('network_part_id', $part->id)->where('shelf_id', $this->shelf('A-04')->id)->first();

        Livewire::test(OpticType::class, ['part' => $part->slug()])
            ->set('ticked', [$unit->id])
            ->call('openRelocate')
            ->set('relocateTo', (string) $this->shelf('A-05')->id)
            ->call('saveRelocate')
            ->assertToast('Moved 1 optic to A-05.');

        $this->assertSame($this->shelf('A-05')->id, $unit->fresh()->shelf_id);
        $this->assertSame(143, $this->onShelf($part, $this->shelf('A-04')));
        $this->assertSame(1, $this->onShelf($part, $this->shelf('A-05')));
    }

    public function test_optics_stock_check_marks_missing_and_moves_strays(): void
    {
        $this->actingAs($this->staff());
        $shelf = $this->shelf('A-05');
        $expected = OpticUnit::inStock()->where('shelf_id', $shelf->id)->orderBy('serial')->pluck('serial');
        $stray = OpticUnit::inStock()->where('shelf_id', $this->shelf('A-04')->id)->first();
        $missing = $expected->first();

        $check = Livewire::test(OpticCheck::class)->set('code', 'a-05')->call('open')->assertSet('shelf', (string) $shelf->id);
        $check->set('serial', $expected->skip(1)->push($stray->serial)->push('UNKNOWN-1')->join("\n"))
            ->call('scan')
            ->assertSee('Saving moves it here.')
            ->assertSee('Not in StockR.')
            ->call('save')
            ->assertToast('Shelf A-05 checked: '.($expected->count() - 1).' found where expected, 1 marked missing, 1 moved here, 1 unknown serial not added.');

        $this->assertNotNull(OpticUnit::where('serial', $missing)->first()->removed_at);
        $this->assertSame($shelf->id, $stray->fresh()->shelf_id);
        $this->assertNull(OpticUnit::where('serial', 'UNKNOWN-1')->first());
    }

    public function test_stock_managers_keep_the_lists(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(NetworkLists::class)
            ->set('names.speed', '800G')->call('add', 'speed')->assertHasNoErrors()
            ->set('names.speed', '800G')->call('add', 'speed')->assertHasErrors('names.speed');

        $cat6a = NetworkOption::where('list', NetworkList::CableKind)->where('name', 'Cat6a')->first();
        Livewire::test(NetworkLists::class)->call('remove', $cat6a->id)->assertHasErrors("remove.{$cat6a->id}");
        $this->assertNotNull($cat6a->fresh());

        NetworkPart::query()->delete();
        NetworkOption::where('list', NetworkList::Colour)->delete();
        Livewire::test(NetworkLists::class)->call('addStarter', 'colour')->assertToast('9 colours added');
        $this->assertSame(9, NetworkOption::where('list', NetworkList::Colour)->count());

        $this->actingAs($this->staff());
        $this->get('/setup/network')->assertForbidden();
        Livewire::test(NetworkLists::class)->set('names.speed', '1.6T')->call('add', 'speed')->assertForbidden();
    }

    public function test_empty_lists_point_to_setup(): void
    {
        NetworkPart::query()->delete();
        NetworkOption::query()->delete();

        $this->actingAs($this->manager())->get('/cables')->assertSee('Set up cable kinds first')->assertSee('Set up cable lists');
        $this->actingAs($this->staff())->get('/optics')->assertSee('A stock manager needs to add the form factors');
    }
}
