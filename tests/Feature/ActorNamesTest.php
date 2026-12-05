<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Livewire\Movements;
use App\Livewire\Users;
use App\Models\Invitation;
use App\Models\Item;
use App\Models\Movement;
use App\Models\NetworkMovement;
use App\Models\NetworkPart;
use App\Models\OpticUnit;
use App\Models\Shelf;
use App\Services\NetworkLedger;
use App\Services\StockLedger;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

class ActorNamesTest extends StockTestCase
{
    public function test_stock_history_still_names_someone_after_their_user_is_deleted(): void
    {
        $rita = $this->staff();
        $rita->update(['name' => 'Rita Okafor']);
        $ssd = $this->item('STO-S96-25');
        app(StockLedger::class)->checkOut($this->northgate(), $rita, [$ssd->id => 2], 'INC-1', null);

        $rita->delete();

        $movement = Movement::latest('id')->first();
        $this->assertNull($movement->user_id);
        $this->assertSame('Rita Okafor', $movement->actorName());
        $this->assertSame('R. Okafor', $movement->actorShortName());

        $this->actingAs($this->admin());
        $this->get('/items/'.$ssd->id)->assertOk()->assertSee('R. Okafor');
        $this->get('/movements')->assertOk()->assertSee('R. Okafor');

        Livewire::test(Movements::class)
            ->assertSee('Rita Okafor')
            ->set('by', 'Rita Okafor')
            ->assertSee($movement->number())
            ->call('open', $movement->id)
            ->assertSee('Rita Okafor');

        $csv = $this->get(route('exports.movements', ['by' => 'Rita Okafor']))->streamedContent();
        $this->assertStringContainsString('Rita Okafor', $csv);
        $this->assertSame(2, substr_count(trim($csv), "\n") + 1, 'Header plus the one movement by Rita.');
    }

    public function test_network_history_and_optics_keep_who_added_them(): void
    {
        $sam = $this->staff();
        $sam->update(['name' => 'Sam Lee']);
        $ledger = app(NetworkLedger::class);
        $optic = NetworkPart::where('category', 'optic')->firstOrFail();
        $cable = NetworkPart::where('category', 'cable')->firstOrFail();
        $shelf = Shelf::with('room')->where('code', 'A-04')->firstOrFail();

        $ledger->addOptics($optic, $this->northgate(), $shelf, ['SAM0001'], $sam);
        $ledger->moveCables($cable, $this->northgate(), $shelf, MovementType::In, 3, $sam);

        $sam->delete();

        $unit = OpticUnit::where('serial', 'SAM0001')->firstOrFail();
        $this->assertNull($unit->created_by);
        $this->assertSame('S. Lee', $unit->actorShortName());
        $this->assertSame(['Sam Lee'], NetworkMovement::whereNull('user_id')->distinct()->pluck('user_name')->all());

        $this->actingAs($this->admin());
        $this->get(route('network.optics.type', ['part' => $optic->slug()]))->assertOk()->assertSee('S. Lee');
    }

    public function test_items_and_invitations_keep_who_made_them(): void
    {
        Mail::fake();
        $manager = $this->manager();
        $manager->update(['name' => 'Ada Byron']);
        $this->actingAs($manager);

        $item = Item::create(['name' => 'Rail kit', 'sku' => 'RAIL-01', 'created_by' => $manager->id]);
        $this->assertSame('Ada Byron', $item->created_by_name, 'Filled in from the user when not given.');

        $this->actingAs($this->admin());
        Livewire::test(Users::class)
            ->call('openInvite')
            ->set('invite.email', 'new@stockr.test')
            ->set('invite.role', 'staff')
            ->set('invite.all_sites', true)
            ->call('sendInvite')
            ->assertHasNoErrors();
        $this->assertSame($this->admin()->name, Invitation::where('email', 'new@stockr.test')->value('invited_by_name'));

        $manager->delete();
        $this->assertSame('Ada Byron', $item->fresh()->created_by_name);
        $this->assertNull($item->fresh()->created_by);
    }
}
