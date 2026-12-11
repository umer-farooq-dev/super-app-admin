<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Services\Trip\TripDepositService;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * The self-driven security deposit — per vehicle × quantity, paid before the trip can be confirmed,
 * held until the customer claims it (trip completed with the fare paid, or cancelled) to the wallet
 * or offline; the admin approves, optionally deducting an amount that goes to the provider.
 */
class RentalTripDepositTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private string $token;

    private int $userId;

    private int $vendorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->vendorId = (int) DB::table('stores')->where('id', $this->storeId)->value('vendor_id');
        $this->token = Str::random(40);
        DB::table('vendors')->where('id', $this->vendorId)->update(['auth_token' => $this->token, 'status' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'wallet_status'], ['value' => 1]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();

        $this->userId = DB::table('users')->insertGetId([
            'f_name' => 'Dep', 'l_name' => 'Osit', 'phone' => '+88017'.random_int(10000000, 99999999),
            'email' => 'deposit-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'wallet_balance' => 500, 'created_at' => now(), 'updated_at' => now(),
        ]);

        if (! DB::table('admins')->where('role_id', 1)->exists()) {
            \App\Models\Admin::forceCreate(['f_name' => 'Super', 'l_name' => 'Admin', 'email' => 'deposit-'.Str::random(6).'@example.com',
                'password' => bcrypt('secret'), 'role_id' => 1]);
        }
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer '.$this->token, 'vendorType' => 'owner', 'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json'];
    }

    /** A self-driven trip with a $100 deposit, as booking leaves it. */
    private function trip(string $status = 'pending', string $depositStatus = 'unpaid'): Trips
    {
        $id = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $this->userId, 'is_guest' => 0,
            'trip_amount' => 100, 'tax_amount' => 0, 'trip_status' => $status, 'payment_status' => 'unpaid',
            'payment_method' => 'cash_payment', 'trip_type' => 'day_wise', 'driven_by' => 'self', 'quantity' => 1,
            'schedule_at' => '2026-10-13 08:00:00', 'estimated_trip_end_time' => '2026-10-14 08:00:00',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_deposits')->insert(['trip_id' => $id, 'user_id' => $this->userId, 'provider_id' => $this->storeId,
            'amount' => 100, 'status' => $depositStatus, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('trip_details')->insert(['trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 100,
            'tax_status' => 'excluded', 'tax_percentage' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return Trips::findOrFail($id);
    }

    /** An active provider cancellation reason: cancelling through the API needs one. */
    private function providerReason(string $text): void
    {
        DB::table('trip_cancel_reasons')->insert(['reason' => $text, 'user_type' => 'provider', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function depositStatus(Trips $trip): ?string
    {
        return DB::table('trip_deposits')->where('trip_id', $trip->id)->value('status');
    }

    private function deposit(Trips $trip): object
    {
        return DB::table('trip_deposits')->where('trip_id', $trip->id)->first();
    }

    private function wallet(): float
    {
        return (float) DB::table('users')->where('id', $this->userId)->value('wallet_balance');
    }

    private function providerEarning(): float
    {
        return (float) DB::table('store_wallets')->where('vendor_id', $this->vendorId)->value('total_earning');
    }

    public function test_the_deposit_is_per_vehicle_times_quantity(): void
    {
        $amount = app(TripDepositService::class)->amountFor(['lines' => [
            ['security_deposit' => 100, 'quantity' => 2],
            ['security_deposit' => 50, 'quantity' => 1],
        ]]);

        $this->assertEqualsWithDelta(250.0, $amount, 0.001);
    }

    public function test_the_provider_cannot_confirm_until_the_deposit_is_paid(): void
    {
        $trip = $this->trip();

        $this->getJson('/api/v1/rental/vendor/trip/status?trip_id='.$trip->id.'&trip_status=confirmed', $this->headers())
            ->assertStatus(403)->assertJsonFragment(['code' => 'deposit_unpaid']);
        $this->assertSame('pending', $trip->fresh()->trip_status);

        $this->assertTrue(app(TripDepositService::class)->payWithWallet($trip));
        $this->assertSame('paid', $this->depositStatus($trip));
        $this->assertEqualsWithDelta(400.0, $this->wallet(), 0.001, 'deposit taken from the wallet');
        $this->assertSame(1, DB::table('wallet_transactions')->where(['user_id' => $this->userId, 'transaction_type' => 'rental_deposit_payment'])->count());
        $this->assertSame('100.00000000', (string) DB::table('trip_deposit_ledger')->where(['trip_id' => $trip->id, 'type' => 'paid'])->value('amount'));

        // The deposit no longer blocks (documents are step 4's own check).
        $this->assertNotSame('deposit_unpaid', app(TripService::class)->statusChangeBlocked($trip->fresh(), 'confirmed')['code'] ?? null);
        $this->assertFalse(app(TripDepositService::class)->payWithWallet($trip->fresh()), 'paid once');
    }

    private function customer(): \App\Models\User
    {
        return \App\Models\User::findOrFail($this->userId);
    }

    private function claim(Trips $trip, array $input)
    {
        return $this->actingAs($this->customer(), 'api')->postJson('/api/v1/rental/user/trip/deposit-claim', ['trip_id' => $trip->id] + $input,
            ['Authorization' => 'Bearer test', 'moduleId' => (string) $this->moduleId, 'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json']);
    }

    private function asAdmin()
    {
        return $this->actingAsRentalAdmin();
    }

    private function approve(Trips $trip, array $input = [])
    {
        return $this->asAdmin()->post(route('admin.rental.trip.deposit-approve', $trip->id), $input);
    }

    private function offlineMethod(): int
    {
        DB::table('zones')->where('id', $this->zoneId)->update(['offline_payment' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'offline_payment_status'], ['value' => 1]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();

        return DB::table('offline_payment_methods')->insertGetId([
            'method_name' => 'Bkash', 'status' => 1,
            'method_fields' => json_encode([['input_name' => 'number', 'input_data' => '017']]),
            'method_informations' => json_encode([
                ['customer_input' => 'account_holder_name', 'customer_placeholder' => 'Name', 'is_required' => 1],
                ['customer_input' => 'phone_number', 'customer_placeholder' => 'Phone', 'is_required' => 1],
            ]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_completion_holds_the_deposit_until_the_fare_is_paid_and_it_is_claimed(): void
    {
        $trip = $this->trip('ongoing', 'paid');
        DB::table('trip_vehicle_details')->insert(['trip_id' => $trip->id, 'trip_details_id' => DB::table('trip_details')->where('trip_id', $trip->id)->value('id'),
            'vehicle_id' => $this->vehicleId, 'vehicle_identity_id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->getJson('/api/v1/rental/vendor/trip/status?trip_id='.$trip->id.'&trip_status=completed&returned_at='.urlencode('2026-10-14 07:00:00'), $this->headers())
            ->assertOk();

        $trip->refresh();
        $this->assertSame('completed', $trip->trip_status);
        $this->assertSame('paid', $this->depositStatus($trip), 'nothing is refunded automatically');
        $this->assertEqualsWithDelta(500.0, $this->wallet(), 0.001);

        // Not claimable before the fare is paid.
        $this->claim($trip, ['method' => 'wallet'])->assertStatus(403)->assertJsonPath('errors.0.code', 'deposit');

        DB::table('trips')->where('id', $trip->id)->update(['payment_status' => 'paid']);
        $this->assertTrue(app(TripDepositService::class)->isClaimable($trip->fresh()));
    }

    public function test_a_wallet_claim_is_credited_when_the_admin_approves(): void
    {
        $trip = $this->trip('completed', 'paid');
        DB::table('trips')->where('id', $trip->id)->update(['payment_status' => 'paid']);
        DB::table('business_settings')->updateOrInsert(['key' => TripDepositService::PROCESSING_DAYS_KEY], ['value' => 2]);
        DB::table('business_settings')->updateOrInsert(['key' => TripDepositService::PROCESSING_UNIT_KEY], ['value' => json_encode('day')]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();

        $this->claim($trip, ['method' => 'wallet'])->assertOk()
            ->assertJsonPath('content.processing_days', 2)->assertJsonPath('content.amount', 100.0);
        $this->assertSame('claimed', $this->depositStatus($trip));
        $this->claim($trip, ['method' => 'wallet'])->assertStatus(403, 'claimed once');
        $this->assertEqualsWithDelta(500.0, $this->wallet(), 0.001, 'waits for the admin');

        $this->approve($trip)->assertRedirect();

        $trip->refresh();
        $this->assertSame('settled', $this->depositStatus($trip));
        $this->assertEqualsWithDelta(100.0, (float) $this->deposit($trip)->refunded_amount, 0.001);
        $this->assertEqualsWithDelta(600.0, $this->wallet(), 0.001);
        $this->assertSame(['claimed', 'refunded'], DB::table('trip_deposit_ledger')->where('trip_id', $trip->id)->orderBy('id')->pluck('type')->all());
    }

    public function test_an_offline_claim_with_a_deduction_pays_the_provider(): void
    {
        $trip = $this->trip('canceled', 'paid');
        $methodId = $this->offlineMethod();
        $before = $this->providerEarning();

        $this->claim($trip, ['method' => 'offline', 'offline_method_id' => $methodId, 'offline_info' => ['account_holder_name' => 'Jhon']])
            ->assertStatus(403)->assertSee('Fill in every required field');
        $this->claim($trip, ['method' => 'offline', 'offline_method_id' => $methodId,
            'offline_info' => ['account_holder_name' => 'Jhon Doe', 'phone_number' => '+8801700000000', 'extra' => 'dropped']])->assertOk();

        $trip->refresh();
        $this->assertSame('offline', $this->deposit($trip)->claim_method);
        $this->assertSame(['method_id' => $methodId, 'method_name' => 'Bkash', 'account_holder_name' => 'Jhon Doe', 'phone_number' => '+8801700000000'], json_decode($this->deposit($trip)->claim_info, true));

        // A deduction needs a reason and can't pass the deposit.
        $this->approve($trip, ['deduct' => 1, 'deduction_amount' => 20])->assertSessionHasErrors('deduction_reason');
        $this->approve($trip, ['deduct' => 1, 'deduction_amount' => 150, 'deduction_reason' => 'Mirror']);
        $this->assertSame('claimed', $this->depositStatus($trip));

        $this->approve($trip, ['deduct' => 1, 'deduction_amount' => 20, 'deduction_reason' => 'The side mirror was damaged'])->assertRedirect();

        $trip->refresh();
        $this->assertSame('settled', $this->depositStatus($trip));
        $this->assertEqualsWithDelta(80.0, (float) $this->deposit($trip)->refunded_amount, 0.001);
        $this->assertEqualsWithDelta(20.0, (float) $this->deposit($trip)->deduction_amount, 0.001);
        $this->assertEqualsWithDelta(500.0, $this->wallet(), 0.001, 'offline is paid by hand');
        $this->assertEqualsWithDelta($before + 20, $this->providerEarning(), 0.001, 'the deduction goes to the provider');
        $this->assertSame('offline', DB::table('trip_deposit_ledger')->where(['trip_id' => $trip->id, 'type' => 'refunded'])->value('method'));
    }

    public function test_cancelling_keeps_the_deposit_for_the_customer_to_claim(): void
    {
        $trip = $this->trip('confirmed', 'paid');
        $this->providerReason('x');

        $this->getJson('/api/v1/rental/vendor/trip/status?trip_id='.$trip->id.'&trip_status=canceled&cancellation_reason=x&cancellation_note='.urlencode('Car broke down'), $this->headers())->assertOk();

        $trip->refresh();
        $this->assertSame('canceled', $trip->trip_status);
        $this->assertSame(['x', 'Car broke down'], [$trip->cancellation_reason, $trip->cancellation_note], 'reason and note kept apart');
        $this->getJson('/api/v1/rental/vendor/trip/details?trip_id='.$trip->id, $this->headers())->assertOk()
            ->assertJsonPath('content.cancellation_note', 'Car broke down');
        $this->assertSame('paid', $this->depositStatus($trip));
        $this->assertTrue(app(TripDepositService::class)->isClaimable($trip));
        $this->assertEqualsWithDelta(500.0, $this->wallet(), 0.001);
    }

    public function test_an_ongoing_self_driven_trip_cannot_be_cancelled(): void
    {
        $trip = $this->trip('ongoing', 'paid');
        $this->providerReason('Car broke down');

        $this->getJson('/api/v1/rental/vendor/trip/status?trip_id='.$trip->id.'&trip_status=canceled&cancellation_reason='.urlencode('Car broke down'), $this->headers())
            ->assertStatus(403)->assertSee('An ongoing self driven trip can only be completed');
        $this->assertSame('ongoing', $trip->fresh()->trip_status);
    }

    public function test_the_customer_pays_the_deposit_online_or_from_the_wallet_only(): void
    {
        $trip = $this->trip();
        DB::table('trips')->where('id', $trip->id)->update(['user_id' => 9100004, 'is_guest' => 1]);
        $headers = ['zoneId' => json_encode([$this->zoneId]), 'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json'];

        $this->postJson('/api/v1/rental/user/trip/payment', ['guest_id' => '9100004', 'trip_id' => $trip->id,
            'payment_method' => 'cash_payment', 'payment_for' => 'deposit'], $headers)
            ->assertStatus(403)->assertSee('Pay the deposit from your wallet or online');

        $this->postJson('/api/v1/rental/user/trip/payment', ['guest_id' => '9100004', 'trip_id' => $trip->id,
            'payment_method' => 'wallet', 'payment_for' => 'deposit'], $headers)
            ->assertStatus(403)->assertSee('not available for guest users');
    }

    public function test_trip_pages_and_api_show_the_deposit(): void
    {
        $trip = $this->trip('completed', 'paid');
        DB::table('trips')->where('id', $trip->id)->update(['payment_status' => 'paid']);
        $this->claim($trip, ['method' => 'wallet'])->assertOk();
        DB::table('trips')->where('id', $trip->id)->update([
            'user_info' => json_encode(['contact_person_name' => 'A', 'contact_person_number' => '1', 'contact_person_email' => 'a@b.c']),
            'pickup_location' => json_encode(['location_name' => 'A', 'lat' => '23.8', 'lng' => '90.4']),
            'destination_location' => json_encode(['location_name' => 'B', 'lat' => '23.9', 'lng' => '90.5']),
        ]);
        DB::table('trip_details')->where('trip_id', $trip->id)->update(['vehicle_details' => json_encode(['name' => 'Car'])]);

        $this->asAdmin()->get(route('admin.rental.trip.details', $trip->id))
            ->assertOk()->assertSee('Deposit request')->assertSee('Under review');

        $deposit = $this->getJson('/api/v1/rental/vendor/trip/details?trip_id='.$trip->id, $this->headers())
            ->assertOk()->json('content.deposit');
        $this->assertSame('claimed', $deposit['status']);
        $this->assertFalse($deposit['claimable']);
        $this->assertSame('under_review', $deposit['claim']['status']);
        $this->assertSame('wallet', $deposit['claim']['method']);
    }

    public function test_the_admin_lists_and_exports_deposit_requests(): void
    {
        // The dev database may already hold deposits (rental:demo-trips): compare the change.
        $before = app(TripDepositService::class)->requestCounts();
        $wallet = $this->trip('completed', 'paid');
        DB::table('trips')->where('id', $wallet->id)->update(['payment_status' => 'paid']);
        $this->claim($wallet, ['method' => 'wallet'])->assertOk();
        $deducted = $this->trip('canceled', 'paid');
        $this->claim($deducted, ['method' => 'wallet'])->assertOk();
        $this->approve($deducted, ['deduct' => 1, 'deduction_amount' => 10, 'deduction_reason' => 'Scratch'])->assertRedirect();
        $unclaimed = $this->trip('canceled', 'paid');

        $list = fn (array $query = []) => $this->asAdmin()->get(route('admin.rental.trip.deposit-requests.list', $query));

        $list()->assertOk()->assertSee('Deposit request')->assertSee('Deduct &amp; approve request', false)
            ->assertSee(route('admin.rental.trip.details', $wallet->id), false)
            ->assertSee(route('admin.rental.trip.details', $deducted->id), false)
            ->assertDontSee(route('admin.rental.trip.details', $unclaimed->id), false)
            ->assertSee('depositApproveModal', false)->assertSee('Under review');

        $list(['tab' => 'deducted'])->assertOk()
            ->assertSee(route('admin.rental.trip.details', $deducted->id), false)
            ->assertDontSee(route('admin.rental.trip.details', $wallet->id), false);
        $list(['search' => (string) $wallet->id])->assertOk()
            ->assertSee(route('admin.rental.trip.details', $wallet->id), false)
            ->assertDontSee(route('admin.rental.trip.details', $deducted->id), false);
        $list(['search' => 'Osit'])->assertOk()->assertSee(route('admin.rental.trip.details', $wallet->id), false);

        $after = app(TripDepositService::class)->requestCounts();
        $this->assertSame(['all' => 2, 'under_review' => 1, 'approved' => 0, 'deducted' => 1],
            array_map(fn ($key) => $after[$key] - $before[$key], array_combine(array_keys($after), array_keys($after))));

        $this->asAdmin()->get(route('admin.rental.trip.deposit-requests.export', ['type' => 'csv']))->assertOk();
    }

    public function test_trip_pages_show_the_request_and_only_the_admin_approves(): void
    {
        $trip = $this->trip('completed', 'paid');
        DB::table('trips')->where('id', $trip->id)->update([
            'payment_status' => 'paid',
            'user_info' => json_encode(['contact_person_name' => 'A', 'contact_person_number' => '1', 'contact_person_email' => 'a@b.c']),
            'pickup_location' => json_encode(['location_name' => 'A', 'lat' => '23.8', 'lng' => '90.4']),
            'destination_location' => json_encode(['location_name' => 'B', 'lat' => '23.9', 'lng' => '90.5']),
        ]);
        DB::table('trip_details')->where('trip_id', $trip->id)->update(['vehicle_details' => json_encode(['name' => 'Car'])]);
        $methodId = $this->offlineMethod();
        $this->claim($trip, ['method' => 'offline', 'offline_method_id' => $methodId,
            'offline_info' => ['account_holder_name' => 'Jhon Doe', 'phone_number' => '01857412536']])->assertOk();

        $this->asAdmin()->get(route('admin.rental.trip.details', $trip->id))->assertOk()
            ->assertSee('Deposit request')->assertSee('Given payment method info')->assertSee('01857412536')
            ->assertSee(route('admin.rental.trip.deposit-approve', $trip->id), false)->assertSee('depositApproveModal', false)
            // Self-driven: the store is the pickup and return point; the deposit row under the header.
            ->assertSee('Store location')->assertSee('Customer need to visit store location for vehicle pickup &amp; return', false)
            ->assertSee('Security deposit money');
    }

    public function test_a_wallet_payment_never_debits_twice_or_past_the_balance(): void
    {
        $deposits = app(TripDepositService::class);

        // Two requests holding the same stale trip: the second finds the deposit locked and paid.
        $trip = $this->trip();
        $stale = Trips::findOrFail($trip->id);
        $stale->load('deposit');
        $this->assertTrue($deposits->payWithWallet($trip));
        $this->assertFalse($deposits->payWithWallet($stale));
        $this->assertEqualsWithDelta(400.0, $this->wallet(), 0.001);
        $this->assertSame(1, DB::table('wallet_transactions')->where(['user_id' => $this->userId, 'transaction_type' => 'rental_deposit_payment'])->count());

        // Paid online first: the wallet is not touched.
        $online = $this->trip();
        $this->assertTrue($deposits->markPaid($online, 'stripe', 'ref-1', 'customer', 100));
        $this->assertFalse($deposits->payWithWallet(Trips::findOrFail($online->id)));
        $this->assertEqualsWithDelta(400.0, $this->wallet(), 0.001);

        // Not enough in the wallet: refused, nothing written.
        DB::table('users')->where('id', $this->userId)->update(['wallet_balance' => 50]);
        $short = $this->trip();
        $this->assertFalse($deposits->payWithWallet($short));
        $this->assertSame('unpaid', $this->depositStatus($short));
        $this->assertEqualsWithDelta(50.0, $this->wallet(), 0.001);
    }

    public function test_the_deposit_records_what_the_gateway_actually_took(): void
    {
        $deposits = app(TripDepositService::class);

        // The deposit was repriced after the link went out: it holds what was paid.
        $trip = $this->trip();
        $this->assertTrue($deposits->markPaid($trip, 'stripe', 'ref-1', 'customer', 150));
        $this->assertEqualsWithDelta(150.0, (float) $this->deposit($trip)->amount, 0.001);
        $this->assertSame('Deposit was 100 when paid', DB::table('trip_deposit_ledger')->where(['trip_id' => $trip->id, 'type' => 'paid'])->value('note'));

        // A second payment (another link, or the wallet first) never adds to the deposit (decision 5,
        // round 5): it is only written on the ledger for a refund by hand, unannounced.
        $this->assertFalse($deposits->markPaid(Trips::findOrFail($trip->id), 'stripe', 'ref-2', 'customer', 150));
        $this->assertEqualsWithDelta(150.0, (float) $this->deposit($trip)->amount, 0.001);
        $this->assertSame(2, DB::table('trip_deposit_ledger')->where(['trip_id' => $trip->id, 'type' => 'paid'])->count());

        // After settlement there is nothing to join: recorded for a refund by hand, amount kept.
        $settled = $this->trip('completed', 'settled');
        $this->assertFalse($deposits->markPaid($settled, 'stripe', 'ref-3', 'customer', 100));
        $this->assertEqualsWithDelta(100.0, (float) $this->deposit($settled)->amount, 0.001);
        $this->assertStringContainsString('refund by hand', (string) DB::table('trip_deposit_ledger')->where('trip_id', $settled->id)->value('note'));
    }

    public function test_a_trip_edit_never_reprices_a_paid_deposit(): void
    {
        $trip = $this->trip('pending', 'paid');
        $snapshot = ['lines' => [['security_deposit' => 100, 'quantity' => 3]]];

        app(TripDepositService::class)->syncAmount($trip, $snapshot);
        $this->assertEqualsWithDelta(100.0, (float) $this->deposit($trip)->amount, 0.001);

        $unpaid = $this->trip();
        app(TripDepositService::class)->syncAmount($unpaid, $snapshot);
        $this->assertEqualsWithDelta(300.0, (float) $this->deposit($unpaid)->amount, 0.001);
    }

    public function test_a_failed_fare_payment_leaves_a_completed_trip_payable(): void
    {
        $trip = $this->trip('completed', 'paid');
        DB::table('trips')->where('id', $trip->id)->update(['completed' => now()]);

        trip_payment_fail((object) ['attribute_id' => $trip->id, 'payment_method' => 'stripe']);

        $trip->refresh();
        $this->assertSame('completed', $trip->trip_status);
        $this->assertNotNull($trip->payment_failed);
        $this->assertTrue(app(TripService::class)->fareIsPayable($trip));

        // A trip the old hook already moved to payment_failed is still payable.
        DB::table('trips')->where('id', $trip->id)->update(['trip_status' => 'payment_failed']);
        $this->assertTrue(app(TripService::class)->fareIsPayable($trip->fresh()));
    }

    public function test_the_customer_cannot_mark_cash_paid_on_a_trip_holding_a_deposit(): void
    {
        $trip = $this->trip('completed', 'paid');
        DB::table('zones')->where('id', $this->zoneId)->update(['cash_on_delivery' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'cash_on_delivery'], ['value' => json_encode(['status' => 1])]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();

        $this->actingAs($this->customer(), 'api')->postJson('/api/v1/rental/user/trip/payment',
            ['trip_id' => $trip->id, 'payment_method' => 'cash_payment'],
            ['Authorization' => 'Bearer test', 'moduleId' => (string) $this->moduleId, 'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json'])
            ->assertOk()->assertSee('Pay the provider in cash')
            ->assertJsonPath('content.payment_action_state', 'pending_confirmation');

        $trip->refresh();
        $this->assertSame('unpaid', $trip->payment_status);
        $this->assertSame('cash_payment', $trip->payment_method);
        $this->assertFalse(app(TripDepositService::class)->isClaimable($trip));
        $this->assertSame(0, DB::table('trip_transactions')->where('trip_id', $trip->id)->count());
    }

    /**
     * `payment_action_state` is what the app's "Pay Now" button reads: `pending_confirmation` only
     * once cash has actually been chosen (not merely because the trip has a deposit), `paid` once
     * the panel confirms it, and `none` for a trip with no payment attempt at all.
     */
    public function test_the_trip_resource_reports_the_payment_action_state_for_the_app(): void
    {
        $customerHeaders = ['Authorization' => 'Bearer test', 'moduleId' => (string) $this->moduleId,
            'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json'];
        $details = fn ($trip) => $this->actingAs($this->customer(), 'api')
            ->getJson('/api/v1/rental/user/trip/get-trip-details?trip_id='.$trip->id, $customerHeaders);

        $notYetAttempted = $this->trip('completed');
        DB::table('trips')->where('id', $notYetAttempted->id)->update(['payment_method' => null]);
        $details($notYetAttempted)->assertOk()->assertJsonPath('content.payment_action_state', 'none');

        $pending = $this->trip('completed');
        $details($pending)->assertOk()->assertJsonPath('content.payment_action_state', 'pending_confirmation');

        $paid = $this->trip('completed');
        DB::table('trips')->where('id', $paid->id)->update(['payment_status' => 'paid']);
        $details($paid)->assertOk()->assertJsonPath('content.payment_action_state', 'paid');
    }

    public function test_completed_and_canceled_trips_never_change_status_in_the_panels(): void
    {
        foreach (['completed', 'canceled'] as $closed) {
            $trip = $this->trip($closed, 'paid');

            foreach (['pending', 'confirmed', 'ongoing', $closed === 'completed' ? 'canceled' : 'completed'] as $target) {
                $this->asAdmin()->get(route('admin.rental.trip.status', ['id' => $trip->id, 'status' => $target]))->assertRedirect();
                $this->assertSame($closed, $trip->fresh()->trip_status, "{$closed} → {$target}");
                $this->assertSame('trip_status', app(TripService::class)->statusChangeBlocked($trip->fresh(), $target)['code'] ?? null);
            }

            // Re-applying the same final status is refused too (AP-064: re-cancelling overwrote who canceled).
            $this->assertNotNull(app(TripService::class)->statusChangeBlocked($trip->fresh(), $closed), 'its own status is final too');
        }
    }

    public function test_a_deduction_needs_a_vendor_and_adds_to_the_balance_in_one_update(): void
    {
        $trip = $this->trip('canceled', 'paid');
        $this->claim($trip, ['method' => 'wallet'])->assertOk();
        $before = $this->providerEarning();

        // No vendor behind the store: refused before the customer's wallet moves.
        DB::table('stores')->where('id', $this->storeId)->update(['vendor_id' => 0]);
        $this->assertSame('The store of this trip has no vendor to receive the deduction',
            app(TripDepositService::class)->approveClaim($trip, 20, 'Scratch', null));
        $this->assertSame('claimed', $this->depositStatus($trip));
        $this->assertEqualsWithDelta(500.0, $this->wallet(), 0.001);

        DB::table('stores')->where('id', $this->storeId)->update(['vendor_id' => $this->vendorId]);
        $this->assertNull(app(TripDepositService::class)->approveClaim($trip->fresh(), 20, 'Scratch', null));
        $this->assertEqualsWithDelta($before + 20, $this->providerEarning(), 0.001);
        $this->assertEqualsWithDelta(580.0, $this->wallet(), 0.001);
    }

    public function test_the_wallet_report_names_the_deposit_transactions(): void
    {
        $trip = $this->trip();
        app(TripDepositService::class)->payWithWallet($trip);

        $this->asAdmin()->get(route('admin.users.customer.wallet.report'))->assertOk()
            ->assertSee('Rental deposit payment')->assertSee('value="rental_deposit_refund"', false);
    }

    public function test_offline_is_offered_only_when_the_platform_and_a_method_allow_it(): void
    {
        $trip = $this->trip('canceled', 'paid');
        DB::table('zones')->where('id', $this->zoneId)->update(['offline_payment' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'offline_payment_status'], ['value' => 0]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();

        $this->assertFalse(app(TripDepositService::class)->claimOptions($trip)['offline'], 'platform switch off');

        $this->offlineMethod();
        $this->assertTrue(app(TripDepositService::class)->claimOptions($trip->fresh())['offline']);

        DB::table('offline_payment_methods')->update(['status' => 0]);
        $this->assertFalse(app(TripDepositService::class)->claimOptions($trip->fresh())['offline'], 'no active method');
    }
}
