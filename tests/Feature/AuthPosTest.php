<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Services\AccountService;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Campaigns\Models\Entitlement;
use App\Modules\Campaigns\Models\EntitlementDelivery;
use App\Modules\Campaigns\Services\CampaignService;
use App\Modules\Campaigns\Services\EntitlementService;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use App\Modules\Distribution\Models\DistributionReceipt;
use App\Modules\Distribution\Services\AssignmentService;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Geo\Services\AreaService;
use App\Modules\Inventory\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuthPosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function user(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['password' => 'secret-pass-1']);
    }

    public function test_login_success_and_failure_are_recorded(): void
    {
        $u = $this->user();
        $this->post('/login', ['login' => 'wrong@example.com', 'password' => 'x'])->assertSessionHasErrors('login');
        $this->post('/login', ['login' => $u->email, 'password' => 'nope'])->assertSessionHasErrors('login');
        $this->post('/login', ['login' => $u->email, 'password' => 'secret-pass-1'])->assertRedirect(route('pos.select'));

        $this->assertSame(2, DB::table('login_attempts')->where('successful', false)->count());
        $this->assertSame(1, DB::table('login_attempts')->where('successful', true)->count());
        $this->assertNotNull($u->fresh()->last_login_at);
    }

    public function test_login_with_username_or_email(): void
    {
        $u = $this->user(['username' => 'hamza.w']);
        $this->post('/login', ['login' => '  Hamza.W ', 'password' => 'secret-pass-1'])->assertRedirect(route('pos.select'));
        $this->post('/logout');
        $this->post('/login', ['login' => strtoupper($u->email), 'password' => 'secret-pass-1'])->assertRedirect(route('pos.select'));
        $this->post('/logout');
        $this->post('/login', ['login' => 'hamza.w', 'password' => 'bad'])->assertSessionHasErrors('login');
        $this->post('/login', ['login' => 'nobody', 'password' => 'secret-pass-1'])->assertSessionHasErrors('login');
    }

    public function test_username_is_unique(): void
    {
        $this->user(['username' => 'same']);
        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->user(['username' => 'same']);
    }

    public function test_inactive_user_cannot_log_in_and_is_kicked_out(): void
    {
        $u = $this->user(['is_active' => false]);
        $this->post('/login', ['login' => $u->email, 'password' => 'secret-pass-1'])->assertSessionHasErrors('login');
        $this->assertGuest();

        $this->actingAs($u)->get('/pos')->assertRedirect(route('login'));
    }

    public function test_temporary_password_must_be_changed_first(): void
    {
        Organization::create(['name' => 'Configured', 'slug' => 'configured']);
        $u = $this->user(['must_change_password' => true]);
        $this->actingAs($u)->get('/pos')->assertRedirect(route('password.change'));
        $this->actingAs($u)->get('/password/change')->assertOk();

        $this->actingAs($u)->put('/password/change', [
            'current_password' => 'secret-pass-1', 'password' => 'brand-new-pass-2', 'password_confirmation' => 'brand-new-pass-2',
        ])->assertRedirect(route('pos.select'));
        $this->assertFalse($u->fresh()->must_change_password);
        $this->actingAs($u->fresh())->get('/pos')->assertOk();
    }

    public function test_deactivation_ends_all_sessions_and_keeps_the_user(): void
    {
        $u = $this->user();
        foreach (['s1', 's2'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $u->id, 'payload' => 'x', 'last_activity' => time()]);
        }
        $svc = new AccountService();
        $svc->deactivate($u);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $u->id)->count());
        $this->assertFalse($u->fresh()->is_active);
        $svc->reactivate($u);
        $this->assertTrue($u->fresh()->is_active);
    }

    public function test_terminate_other_sessions_keeps_current(): void
    {
        $u = $this->user();
        foreach (['s1', 's2', 's3'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $u->id, 'payload' => 'x', 'last_activity' => time()]);
        }
        $this->assertSame(2, (new AccountService())->terminateSessions($u, 's1'));
        $this->assertSame(['s1'], DB::table('sessions')->where('user_id', $u->id)->pluck('id')->all());
    }

    /** Active campaign, one household (head 100, wife 200) of 2 assigned to center c1; user with deliver permission at c1. */
    private function pos(): array
    {
        $o = Organization::create(['name' => 'a', 'slug' => 'a']);
        $areas = new AreaService();
        $city = $areas->create($o->id, 'city', 'City', 'C');
        $c1 = Center::create(['organization_id' => $o->id, 'name' => 'Alpha Center', 'code' => 'C1']);
        $c2 = Center::create(['organization_id' => $o->id, 'name' => 'Beta Center', 'code' => 'C2']);
        $areas->mapCenter($city, $c1, true);

        $bs = new BeneficiaryService();
        $head = $bs->create($o->id, ['full_name' => 'Head', 'national_id' => '100']);
        $wife = $bs->create($o->id, ['full_name' => 'Wife', 'national_id' => '200']);
        $hs = new HouseholdService();
        $h = $hs->create($o->id, 'H1');
        $hs->addMember($h, $head, true);
        $hs->addMember($h, $wife);
        $hs->changeAddress($h, $city, 'street');

        $cs = new CampaignService();
        $type = $cs->createAidType($o->id, 'Food', 'FOOD', 'parcel');
        $camp = $cs->create($o->id, 'W', 'W');
        $cs->setAidItem($camp, $type, 'household', 10, 5);
        $cs->transition($camp, 'preparing');
        (new EntitlementService())->generate($camp->fresh());
        (new AssignmentService())->generate($camp->fresh());

        $admin = $this->member($o, null, ['campaigns.approve']);
        $cs->transition($camp->fresh(), 'approved', $admin);
        $cs->transition($camp->fresh(), 'active');

        $clerk = $this->member($o, $c1, ['distribution.deliver']);

        return [$o, $camp->fresh(), $type, $c1, $c2, $clerk];
    }

    private function member(Organization $o, ?Center $center, array $perms): User
    {
        $u = $this->user();
        $role = Role::create(['organization_id' => $o->id, 'name' => 'r', 'slug' => 'r'.uniqid()]);
        foreach ($perms as $p) {
            $role->permissions()->attach(Permission::firstOrCreate(['slug' => $p])->id);
        }
        Membership::create(['user_id' => $u->id, 'organization_id' => $o->id, 'center_id' => $center?->id, 'role_id' => $role->id]);

        return $u;
    }

    public function test_pos_requires_permission_at_that_center(): void
    {
        [$o, $camp, , $c1, $c2, $clerk] = $this->pos();
        $this->actingAs($clerk)->get("/pos/{$camp->id}/{$c1->id}")->assertOk();
        $this->actingAs($clerk)->get("/pos/{$camp->id}/{$c2->id}")->assertForbidden(); // membership is limited to c1
        $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c2->id}/lookup", ['national_id' => '100'])->assertForbidden();

        $outsider = $this->user();
        $this->actingAs($outsider)->postJson("/pos/{$camp->id}/{$c1->id}/lookup", ['national_id' => '100'])->assertForbidden();
    }

    public function test_selector_lists_only_permitted_centers(): void
    {
        [$o, $camp, , $c1, $c2, $clerk] = $this->pos();
        $this->actingAs($clerk)->get('/pos')->assertOk()->assertSee('Alpha Center')->assertDontSee('Beta Center');
    }

    public function test_inactive_center_cannot_use_any_pos_endpoint(): void
    {
        [, $campaign, $type, $center, , $clerk] = $this->pos();
        $center->update(['is_active' => false]);
        $url = "/pos/{$campaign->id}/{$center->id}";

        $this->actingAs($clerk)->get('/pos')->assertOk()->assertDontSee($center->name);
        $this->get($url)->assertNotFound();
        $this->postJson("{$url}/lookup", ['national_id' => '100'])->assertNotFound();
        $this->postJson("{$url}/deliver", [
            'entitlement_id' => Entitlement::firstOrFail()->id, 'request_key' => 'inactive-center', 'quantities' => [$type->id => 1],
        ])->assertNotFound();
        $this->assertDatabaseCount('distribution_receipts', 0);
    }

    public function test_center_activity_includes_old_and_new_receipts_once_for_the_correct_center(): void
    {
        [$org, $campaign, $type, $center, $otherCenter, $clerk] = $this->pos();
        $entitlement = Entitlement::firstOrFail();
        $url = "/pos/{$campaign->id}/{$center->id}/deliver";
        $receiptId = $this->actingAs($clerk)->postJson($url, [
            'entitlement_id' => $entitlement->id, 'request_key' => 'current-delivery', 'quantities' => [$type->id => 1],
        ])->assertOk()->json('receipt_id');

        $audit = AuditLog::where('action', 'entitlement.delivery_recorded')->sole();
        $this->assertSame($center->id, $audit->new_values['center_id']);
        $this->assertSame($receiptId, $audit->new_values['receipt_id']);
        $legacyActor = $this->user(['name' => 'Historical delivery clerk']);
        DistributionReceipt::findOrFail($receiptId)->replicate(['public_reference'])->fill([
            'recorded_by' => $legacyActor->id, 'request_key' => 'historical-delivery',
        ])->save();

        $role = RoleTemplates::ensure($org->id, 'center_manager');
        foreach ([$center, $otherCenter] as $managed) {
            $manager = $this->user();
            Membership::create(['user_id' => $manager->id, 'organization_id' => $org->id, 'center_id' => $managed->id, 'role_id' => $role->id]);
            $response = $this->actingAs($manager)->get('/center/activity')->assertOk();
            if ($managed->is($center)) {
                $response->assertSee($clerk->name)->assertSee($legacyActor->name);
                $this->assertSame(2, substr_count($response->getContent(), 'تسجيل عملية تسليم'));
            } else {
                $response->assertDontSee('تسجيل عملية تسليم')->assertDontSee($legacyActor->name);
            }
        }
    }

    public function test_lookup_returns_identity_and_remaining(): void
    {
        [$o, $camp, $type, $c1, , $clerk] = $this->pos();
        $r = $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c1->id}/lookup", ['national_id' => '200']);
        $r->assertOk()->assertJsonPath('beneficiary.name', 'Wife')->assertJsonPath('entitlements.0.items.0.remaining', '20.00')
            ->assertJsonPath('entitlements.0.at_this_center', true);

        $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c1->id}/lookup", ['national_id' => '999'])->assertNotFound();
    }

    public function test_deliver_partial_and_duplicate_press_is_idempotent(): void
    {
        [$o, $camp, $type, $c1, , $clerk] = $this->pos();
        $e = Entitlement::first();
        $body = ['entitlement_id' => $e->id, 'request_key' => 'press-1', 'quantities' => [$type->id => 8]];

        $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c1->id}/deliver", $body)
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('recipient', 'Head');
        $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c1->id}/deliver", $body)->assertOk();

        $this->assertSame(1, DistributionReceipt::count());
        $this->assertSame('12.00', (new EntitlementService())->remaining($e)[$type->id]);
    }

    public function test_deliver_errors_are_422_and_leave_nothing(): void
    {
        [$o, $camp, $type, $c1, , $clerk] = $this->pos();
        $e = Entitlement::first();

        $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c1->id}/deliver", ['entitlement_id' => $e->id, 'request_key' => 'k', 'quantities' => [$type->id => 999]])
            ->assertStatus(422);
        $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c1->id}/deliver", ['entitlement_id' => $e->id, 'request_key' => 'k2', 'quantities' => [$type->id => 1], 'recipient' => ['name' => 'Neighbor', 'national_id' => '']])
            ->assertStatus(422);
        $this->assertSame(0, DistributionReceipt::count());

        $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c1->id}/deliver", ['entitlement_id' => $e->id, 'request_key' => 'k3', 'quantities' => [$type->id => 1], 'recipient' => ['name' => 'Neighbor', 'national_id' => '777']])
            ->assertOk()->assertJsonPath('recipient', 'Neighbor');
        $this->assertTrue(DistributionReceipt::first()->is_proxy);
    }

    public function test_previous_aid_across_campaigns_requires_a_reason_from_the_organization_admin(): void
    {
        [$org, $previous, $type, $center, , $clerk] = $this->pos();
        $first = Entitlement::where('campaign_id', $previous->id)->sole();
        $this->actingAs($clerk)->postJson("/pos/{$previous->id}/{$center->id}/deliver", [
            'entitlement_id' => $first->id, 'request_key' => 'first-assistance', 'quantities' => [$type->id => 2],
            'recipient' => ['name' => 'Pickup only', 'national_id' => '987'],
        ])->assertOk();

        $admin = $this->organizationAdmin($org);
        $svc = app(CampaignService::class);
        $new = $svc->create($org->id, 'Next campaign', 'NEXT');
        $unrelatedType = $svc->createAidType($org->id, 'Blankets', 'BLANKETS', 'unit');
        $svc->setAidItem($new, $type, 'household', 10, 0);
        $svc->setAidItem($new, $unrelatedType, 'household', 10, 0);
        $svc->transition($new, 'preparing');
        app(EntitlementService::class)->generate($new);
        app(AssignmentService::class)->generate($new);
        $svc->transition($new, 'approved', $admin);
        $svc->transition($new, 'active');

        $url = "/pos/{$new->id}/{$center->id}";
        $lookup = $this->actingAs($clerk)->postJson("$url/lookup", ['national_id' => '200'])->assertOk()
            ->assertJsonPath('entitlements.0.previous_assistance.0.campaign', $previous->name)
            ->assertJsonPath('entitlements.0.previous_assistance.0.aid_type_id', $type->id)
            ->assertJsonCount(1, 'entitlements.0.previous_assistance');
        $body = [
            'entitlement_id' => $lookup->json('entitlements.0.entitlement_id'), 'request_key' => 'repeat-assistance',
            'quantities' => [$type->id => 1],
            'reviewed_history' => [$type->id => $lookup->json('entitlements.0.previous_assistance.0.version')],
        ];
        $this->postJson("$url/deliver", $body + ['exception_reason' => 'A clerk cannot authorize this'])->assertConflict();
        $centerAdmin = $this->user();
        Membership::create(['user_id' => $centerAdmin->id, 'organization_id' => $org->id, 'center_id' => $center->id, 'role_id' => RoleTemplates::ensure($org->id, 'admin')->id]);
        $this->actingAs($centerAdmin)->postJson("$url/deliver", $body + ['exception_reason' => 'A center role cannot authorize this'])->assertConflict();

        $this->actingAs($admin)->postJson("$url/deliver", $body)->assertConflict();
        $this->postJson("$url/deliver", $body + ['exception_reason' => '   '])->assertConflict();
        $this->assertDatabaseCount('distribution_receipts', 1);
        $approved = $body + ['exception_reason' => 'Authorized follow-up visit'];
        $stale = $approved;
        $stale['reviewed_history'][$type->id] = str_repeat('0', 64);
        $this->postJson("$url/deliver", $stale)->assertConflict();
        $receipt = $this->postJson("$url/deliver", $approved)->assertOk()->json('receipt_id');
        $this->postJson("$url/deliver", $approved)->assertOk()->assertJsonPath('receipt_id', $receipt);
        $evidence = AuditLog::where('action','distribution.eligibility_checked')->where('subject_id',$receipt)->sole();
        $this->assertSame($type->id,$evidence->new_values['items'][0]['aid_type_id']);
        $this->assertTrue($evidence->new_values['items'][0]['matches']);
        $audit = AuditLog::where('action', 'distribution.exception_approved')->sole();
        $this->assertEquals($admin->id, $audit->user_id);
        $this->assertSame($receipt, $audit->subject_id);
        $this->assertSame('Authorized follow-up visit', $audit->new_values['reason']);
        $this->assertSame([$type->id], $audit->new_values['aid_type_ids']);

        $body['quantities'] = [$unrelatedType->id => 1, $type->id => 0];
        $body['request_key'] = 'different-aid';
        $this->actingAs($clerk)->postJson("$url/deliver", $body)->assertOk();
    }

    public function test_cancellation_preserves_receipt_and_document_and_returns_confirmed_stock_once(): void
    {
        Storage::fake('local');
        [$org, $campaign, $type, $center, , $clerk] = $this->pos();
        $admin = $this->organizationAdmin($org);
        $inventory = app(InventoryService::class);
        $warehouse = $inventory->createWarehouse($org->id, 'Test warehouse', 'TW', $center->id);
        $stock = $inventory->createItem($org->id, 'Test item', 'TI', 'unit', 0, $type->id);
        $batch = $inventory->receive($org->id, $warehouse, $stock, 30, 'DEMO-BATCH', null, $admin);
        $entitlement = Entitlement::where('campaign_id', $campaign->id)->sole();
        $url = "/pos/{$campaign->id}/{$center->id}";
        $body = ['entitlement_id' => $entitlement->id, 'request_key' => 'cancel-me', 'quantities' => [$type->id => 20]];
        $receiptId = $this->actingAs($clerk)->postJson("$url/deliver", $body)->assertOk()->json('receipt_id');
        $this->assertSame('complete', $entitlement->fresh()->status);
        $originalReceipt = DistributionReceipt::findOrFail($receiptId);
        $doc = app(DocumentService::class);
        $issued = $doc->issue($org->id, 'DLV', $doc->buildDelivery($org->id, $receiptId), ['source' => 'delivery', 'receipt_id' => $receiptId], $admin);
        $cancel = route('admin.campaigns.receipts.cancel', [$campaign, $receiptId]);
        $this->post($cancel, ['reason' => 'Not permitted'])->assertForbidden();
        $other = Organization::create(['name' => 'Other org', 'slug' => 'other-cancellation-tenant']);
        $otherAdmin = $this->organizationAdmin($other);
        $this->actingAs($otherAdmin)->post($cancel, ['reason' => 'Wrong scope'])->assertForbidden();
        $this->actingAs($admin)->get(route('admin.campaigns.receipts', $campaign))->assertOk()->assertSee($receiptId);
        $this->post($cancel, ['reason' => '   '])->assertSessionHasErrors('reason');
        $this->post($cancel, ['reason' => 'Returned in full', 'return_to_stock' => 1])->assertSessionHasNoErrors();
        $this->post($cancel, ['reason' => 'Second submission', 'return_to_stock' => 1])->assertSessionHasNoErrors();
        $this->assertSame('open', $entitlement->fresh()->status);
        $this->assertSame('20.00', app(EntitlementService::class)->remaining($entitlement)[$type->id]);
        $this->assertEquals(30, DB::table('stock_batches')->where('id', $batch)->value('quantity'));
        $this->assertSame(1, DB::table('stock_movements')->where('reference_type', 'delivery_cancellation')->where('reference_id', $receiptId)->count());
        $this->assertSame(1, EntitlementDelivery::where('receipt_id', $receiptId)->count());
        $this->assertSame($originalReceipt->recipient_national_id, $originalReceipt->fresh()->recipient_national_id);
        $this->assertSame('Returned in full', $originalReceipt->fresh()->cancel_reason);
        $event = AuditLog::where('action', 'distribution.delivery_cancelled')->sole();
        $this->assertEquals($admin->id, $event->user_id);
        $this->assertSame($receiptId, $event->subject_id);
        $this->assertSame('cancelled', $doc->verify($issued->number)['status']);
        $this->assertTrue($doc->verify($issued->number)['signature_ok']);
        $this->post(route('admin.documents.delivery', $receiptId))->assertSessionHasErrors('receipt');
        $this->actingAs($clerk)->postJson("$url/deliver", $body)->assertUnprocessable();
        $this->postJson("$url/lookup", ['national_id' => '100'])->assertOk()->assertJsonCount(0, 'entitlements.0.previous_assistance');
        $body['request_key'] = 'new-delivery';
        $body['quantities'] = [$type->id => 6];
        $newReceipt = $this->postJson("$url/deliver", $body)->assertOk()->json('receipt_id');
        $this->assertSame('partial', $entitlement->fresh()->status);
        app(EntitlementService::class)->close($entitlement, 'No more distribution', $admin);
        $this->actingAs($admin)->post(route('admin.campaigns.receipts.cancel', [$campaign, $newReceipt]), [
            'reason' => 'Registry correction without physical return',
        ])->assertSessionHasNoErrors();
        $this->assertSame('closed', $entitlement->fresh()->status);
        $this->assertSame('20.00', app(EntitlementService::class)->remaining($entitlement)[$type->id]);
        $this->assertEquals(24, DB::table('stock_batches')->where('id', $batch)->value('quantity'));
        $this->assertDatabaseMissing('stock_movements', ['reference_type' => 'delivery_cancellation', 'reference_id' => $newReceipt]);
    }

    private function organizationAdmin(Organization $org): User
    {
        $user = $this->user();
        Membership::create(['user_id' => $user->id, 'organization_id' => $org->id, 'role_id' => RoleTemplates::ensure($org->id, 'admin')->id]);

        return $user;
    }
}
