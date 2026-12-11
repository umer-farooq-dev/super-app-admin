<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Entities\TripCancelReason;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Trip cancellation messages on Business Settings → Rental Booking Setup (Figma 28792:8499):
 * the admin add / edit / status / delete, and the active list the customer app reads.
 */
class RentalTripCancelReasonTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->admin = Admin::forceCreate([
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'trip-reason-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $this->admin->login_remember_token,
        ]);
    }

    public function test_admin_adds_edits_switches_off_and_deletes_a_reason(): void
    {
        $this->asAdmin()->post(route('admin.business-settings.rental.trip-cancel-reasons.store'), [
            'reason' => ['Change of plans', 'Planänderung'], 'lang' => ['default', 'de'], 'user_type' => 'customer',
        ])->assertSessionHasNoErrors();

        $reason = TripCancelReason::withoutTranslation()->where('reason', 'Change of plans')->firstOrFail();
        $this->assertSame('customer', $reason->user_type);
        $this->assertSame('Planänderung', DB::table('translations')->where([
            'translationable_type' => TripCancelReason::class, 'translationable_id' => $reason->id, 'locale' => 'de', 'key' => 'reason',
        ])->value('value'));

        $this->asAdmin()->get(route('admin.business-settings.business-setup', ['tab' => 'rental-booking']))
            ->assertOk()->assertSee('Change of plans');
        $this->asAdmin()->get(route('admin.business-settings.rental.trip-cancel-reasons.edit', [$reason->id]))
            ->assertOk()->assertJsonStructure(['view']);

        $this->asAdmin()->put(route('admin.business-settings.rental.trip-cancel-reasons.update', [$reason->id]), [
            'reason' => ['Vehicle is unavailable'], 'lang' => ['default'], 'user_type' => 'provider',
        ])->assertSessionHasNoErrors();
        $this->assertSame('provider', $reason->fresh()->user_type);

        $this->asAdmin()->get(route('admin.business-settings.rental.trip-cancel-reasons.status', [$reason->id, 0]));
        $this->assertSame(0, $reason->fresh()->status);

        $this->asAdmin()->delete(route('admin.business-settings.rental.trip-cancel-reasons.destroy', [$reason->id]));
        $this->assertNull(TripCancelReason::find($reason->id));
        $this->assertSame(0, DB::table('translations')->where(['translationable_type' => TripCancelReason::class, 'translationable_id' => $reason->id])->count());
    }

    public function test_a_reason_needs_a_default_text_and_a_rental_user_type(): void
    {
        $this->asAdmin()->post(route('admin.business-settings.rental.trip-cancel-reasons.store'), [
            'reason' => [''], 'lang' => ['default'], 'user_type' => 'deliveryman',
        ])->assertSessionHasErrors(['reason.0', 'user_type']);
    }

    public function test_the_customer_app_gets_only_active_customer_reasons(): void
    {
        TripCancelReason::insert([
            ['reason' => 'Customer active', 'user_type' => 'customer', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['reason' => 'Customer off', 'user_type' => 'customer', 'status' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['reason' => 'Provider active', 'user_type' => 'provider', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $response = $this->withHeaders(['zoneId' => json_encode([$this->zoneId]), 'moduleId' => $this->moduleId])
            ->getJson('/api/v1/rental/customer/trip/cancellation-reasons');

        $response->assertOk();
        $response->assertSee('Customer active');
        $response->assertDontSee('Customer off');
        $response->assertDontSee('Provider active');
    }
}
