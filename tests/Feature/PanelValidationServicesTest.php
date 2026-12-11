<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AccountTransactionController;
use App\Http\Controllers\Admin\BusinessSettingsController;
use App\Http\Controllers\Admin\ItemController;
use App\Http\Controllers\Admin\Promotion\BogoOfferController;
use App\Http\Controllers\Admin\Promotion\HappyHourController;
use App\Http\Requests\Panel\Admin\Promotion\BogoOfferRequest;
use App\Models\Admin;
use App\Models\BogoOffer;
use App\Models\BogoOfferStore;
use App\Models\HappyHour;
use App\Services\Item\ItemValidation;
use App\Services\Payment\AccountTransactionValidation;
use App\Services\System\BusinessSettingsValidation;
use App\Models\Setting;
use App\Services\Promotion\BogoOfferValidation;
use App\Services\Promotion\HappyHourValidation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Validation that lives in a SERVICE instead of a FormRequest, because the controller needs it to run at a particular moment
 * (doc sections 129 to 135): `AccountTransactionValidation::collectCash()`, `HappyHourValidation`, `BogoOfferValidation`, `ItemValidation` and `BusinessSettingsValidation`.
 *
 * Why a service and not a FormRequest: `AccountTransactionController::store()` takes the validator UNEVALUATED. It adds a
 * cross-check error to the message bag (which runs the rules, so rule failures come out in front of it), does its lookups, and only
 * then asks `fails()`; it adds "No data found" / "Insufficient balance" to the same bag. A FormRequest would validate before any of
 * that and change what an invalid request answers. Every route case below ends BEFORE the write (a success reply is the body `200`),
 * and the wallet event is faked.
 */
class PanelValidationServicesTest extends TestCase
{
    use DatabaseTransactions;

    private function validator(array $data)
    {
        return app(AccountTransactionValidation::class)->collectCash(Request::create('/x', 'POST', $data));
    }

    private function submit(array $data)
    {
        Event::fake([\App\Events\Account\DeliveryManCashCollected::class]);
        $admin = Admin::where('role_id', 1)->first();
        $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 4]);

        return $this->postJson('admin/transactions/account-transaction/store', $data);
    }

    private function codes($response): array
    {
        return array_column($response->json('errors') ?? [], 'code');
    }

    // ---- the rules

    public function test_the_collect_cash_form_passes_when_a_store_names_its_vendor_or_its_store(): void
    {
        $this->assertFalse($this->validator(['type' => 'store', 'method' => 'cash', 'vendor_id' => 5, 'amount' => '10'])->fails());
        $this->assertFalse($this->validator(['type' => 'store', 'method' => 'cash', 'store_id' => 5, 'amount' => '0.01'])->fails());
    }

    public function test_a_store_needs_one_of_vendor_or_store_and_a_deliveryman_or_rider_needs_their_own_id(): void
    {
        $this->assertSame(['vendor_id', 'store_id'], array_keys($this->validator(['type' => 'store', 'method' => 'cash', 'amount' => '5'])->errors()->messages()));
        $this->assertSame(['deliveryman_id'], array_keys($this->validator(['type' => 'deliveryman', 'method' => 'cash', 'amount' => '5'])->errors()->messages()));
        $this->assertSame(['rider_id'], array_keys($this->validator(['type' => 'rider', 'method' => 'cash', 'amount' => '5'])->errors()->messages()));
        $this->assertFalse($this->validator(['type' => 'deliveryman', 'method' => 'cash', 'deliveryman_id' => 1, 'amount' => '5'])->fails());
    }

    public function test_the_type_the_method_and_the_amount_are_checked(): void
    {
        $this->assertSame(['type', 'method', 'amount'], array_keys($this->validator([])->errors()->messages()));
        $this->assertTrue($this->validator(['type' => 'admin', 'method' => 'cash', 'amount' => '5'])->errors()->has('type'));
        foreach (['abc', '0', '-4', '0.001'] as $amount) {
            $this->assertTrue($this->validator(['type' => 'rider', 'method' => 'cash', 'rider_id' => 1, 'amount' => $amount])->errors()->has('amount'), "amount $amount");
        }
    }

    // ---- the contract that is the reason this is a service

    /** Not evaluated until someone asks: adding to the bag FIRST runs the rules, so rule failures sit in front of the added error. */
    public function test_the_validator_is_returned_unevaluated_and_added_errors_come_after_the_rule_failures(): void
    {
        $v = $this->validator(['type' => 'store', 'vendor_id' => 5]);   // no method, no amount

        $v->getMessageBag()->add('from type', 'Can not select both deliveryman and vendor');

        $this->assertSame(['method', 'amount', 'from type'], array_keys($v->errors()->messages()));
    }

    // ---- the controller

    public function test_the_controller_still_takes_a_plain_request_so_it_runs_before_the_validation(): void
    {
        $this->assertSame(Request::class, (new ReflectionMethod(AccountTransactionController::class, 'store'))->getParameters()[0]->getType()->getName());
    }

    public function test_the_cross_check_answers_after_the_rule_failures(): void
    {
        $res = $this->submit(['type' => 'store', 'vendor_id' => 1, 'deliveryman_id' => 1, 'rider_id' => 1, 'amount' => 'abc']);

        $res->assertOk();
        $this->assertSame(['method', 'amount', 'from type'], $this->codes($res));
    }

    public function test_an_unknown_payer_answers_no_data_found_and_a_huge_amount_answers_insufficient_balance(): void
    {
        $res = $this->submit(['type' => 'store', 'vendor_id' => 999999999, 'method' => 'cash', 'amount' => '5']);
        $this->assertSame([['code' => 'amount', 'message' => 'No data found']], $res->json('errors'));

        $vendor = DB::table('vendors')->orderBy('id')->value('id');
        if ($vendor) {
            $res = $this->submit(['type' => 'store', 'vendor_id' => $vendor, 'method' => 'cash', 'amount' => '99999999999999']);
            $this->assertSame([['code' => 'amount', 'message' => 'Insufficient balance']], $res->json('errors'));
        }
    }

    /**
     * ODDITY, pinned: the payer is looked up BEFORE the rules are asked, so a vendor id sent as an array makes the lookup throw and
     * the answer is a 500 even when a rule has failed too. A FormRequest would have answered the rule failure instead; this is the
     * reason the validation stayed where it is. If this ever becomes a normal error, the lookup was moved after the check.
     */
    public function test_ODDITY_a_malformed_vendor_id_is_a_500_even_when_a_rule_has_failed(): void
    {
        $this->submit(['type' => 'store', 'vendor_id' => [1], 'method' => 'cash'])->assertStatus(500);
    }

    // ---- HappyHourValidation (section 130)

    private function happy(array $over = [], ?HappyHour $existing = null, bool $images = true): array
    {
        $data = $over + ['title' => ['Promo'], 'lang' => ['default'], 'short_description' => ['short'], 'discount' => '10', 'duration_type' => 'daily', 'start_time' => '10:00', 'date_range' => '2027-01-01 - 2027-01-10'];
        $files = $images ? ['cover_image' => UploadedFile::fake()->image('c.png', 30, 30), 'icon' => UploadedFile::fake()->image('i.png', 30, 30)] : [];

        return array_keys(app(HappyHourValidation::class)->form(Request::create('/x', 'POST', $data, [], $files), $existing)->errors()->messages());
    }

    public function test_a_complete_happy_hour_form_passes(): void
    {
        $this->assertSame([], $this->happy());
        $this->assertSame([], $this->happy(['duration_type' => 'weekly', 'weekly_days' => 'Mon,Tue']));
        $this->assertSame([], $this->happy(['duration_type' => 'custom', 'custom_days' => '2027-01-01,2027-01-02', 'custom_times' => '10:00,11:00']));
        $this->assertSame([], $this->happy(['is_permanent' => '1', 'duration_type' => 'weekly', 'weekly_days' => 'Mon', 'date_range' => null]), 'a permanent weekly rule needs no date range');
        $this->assertContains('date_range', $this->happy(['duration_type' => 'weekly', 'weekly_days' => 'Mon', 'date_range' => null]), 'but a weekly rule that is not permanent does');
    }

    public function test_the_basic_fields_are_checked(): void
    {
        $this->assertContains('title.0', $this->happy(['title' => ['']]));
        $this->assertContains('title.0', $this->happy(['title' => [str_repeat('x', 101)]]));
        $this->assertContains('short_description.0', $this->happy(['short_description' => [str_repeat('y', 151)]]));
        $this->assertContains('lang', $this->happy(['lang' => null]));
        foreach (['0', '-1', '100.5', 'abc', ''] as $discount) {
            $this->assertContains('discount', $this->happy(['discount' => $discount]), "discount $discount");
        }
        $this->assertContains('duration_type', $this->happy(['duration_type' => 'monthly']));
    }

    /** Creating needs both pictures; editing keeps the ones it has. */
    public function test_the_pictures_are_required_on_create_and_optional_on_edit(): void
    {
        $this->assertSame(['cover_image', 'icon'], $this->happy([], null, false));
        $this->assertSame([], $this->happy([], new HappyHour(), false));
    }

    public function test_the_schedule_fields_depend_on_the_duration_type(): void
    {
        $this->assertContains('start_time', $this->happy(['start_time' => null]));
        $this->assertContains('start_time', $this->happy(['start_time' => '23:30']));
        $this->assertContains('date_range', $this->happy(['date_range' => null]));
        $this->assertContains('weekly_days', $this->happy(['duration_type' => 'weekly']));
        $this->assertSame(['custom_days', 'custom_times'], array_values(array_intersect(['custom_days', 'custom_times'], $this->happy(['duration_type' => 'custom', 'start_time' => null, 'date_range' => null]))));
        $this->assertContains('min_order_amount', $this->happy(['min_order_enabled' => '1']));
    }

    public function test_the_range_must_run_forwards_and_not_start_or_end_in_the_past(): void
    {
        $this->assertContains('date_range', $this->happy(['date_range' => '2027-02-10 - 2027-02-01']));
        $this->assertContains('date_range', $this->happy(['date_range' => '2020-01-01 - 2020-01-10']));
        $this->assertContains('date_range', $this->happy(['date_range' => '2027-01-01 - 2020-01-10']));
        // each past-date rule on its own: a start in the past with an end in the future, and the other way round
        $this->assertSame(['date_range'], $this->happy(['date_range' => '2020-01-01 - 2027-01-10']), 'the start alone');
        $this->assertSame(['date_range'], $this->happy(['date_range' => '2027-01-01 - 2026-12-31']) , 'a reversed range: only the order rule');
    }

    public function test_a_custom_schedule_needs_a_time_for_every_day_and_sane_days_and_times(): void
    {
        $custom = fn (string $days, string $times) => $this->happy(['duration_type' => 'custom', 'custom_days' => $days, 'custom_times' => $times, 'start_time' => null, 'date_range' => null]);

        $this->assertContains('custom_times', $custom('2027-01-01,2027-01-02', '10:00'), 'a day without a time');
        $this->assertContains('custom_days', $custom('2027-01-01,2027-01-01', '10:00,11:00'), 'the same day twice');
        $this->assertContains('custom_days', $custom('2020-01-01', '10:00'), 'a day in the past');
        $this->assertContains('custom_days', $custom('notadate', '10:00'));
        $this->assertContains('custom_times', $custom('2027-01-01', '9am'));
        $this->assertContains('custom_times', $custom('2027-01-01', '23:30'), 'not at or after 23:00');
        $this->assertSame([], $custom('2027-01-01', '22:59'));
    }

    /** A date the record already held stays valid on edit; only newly added ones must be today or later. */
    public function test_an_edit_keeps_the_past_days_the_record_already_had(): void
    {
        $existing = (new HappyHour())->forceFill(['custom_days' => ['2020-01-01'], 'start_date' => '2020-01-01']);
        $data = ['duration_type' => 'custom', 'custom_days' => '2020-01-01', 'custom_times' => '10:00', 'start_time' => null, 'date_range' => null];

        $this->assertContains('custom_days', $this->happy($data), 'a new happy hour may not start there');
        $this->assertNotContains('custom_days', $this->happy($data, $existing), 'but an existing one that already did may keep it');
    }

    /** An edit may keep the start the record already had, even when that is in the past; a new happy hour may not. */
    public function test_an_edit_may_keep_an_older_start_date_but_not_move_to_a_new_one(): void
    {
        $existing = (new HappyHour())->forceFill(['start_date' => '2020-01-01']);

        $this->assertContains('date_range', $this->happy(['date_range' => '2020-01-01 - 2027-01-10']), 'a new happy hour');
        $this->assertNotContains('date_range', $this->happy(['date_range' => '2020-01-01 - 2027-01-10'], $existing), 'the edit keeps its old start');
        $this->assertContains('date_range', $this->happy(['date_range' => '2019-06-01 - 2027-01-10'], $existing), 'but may not start even earlier');
    }

    public function test_the_store_picker_wants_a_list_of_integers(): void
    {
        $errors = fn (array $data) => app(HappyHourValidation::class)->enrollment(Request::create('/x', 'POST', $data))->errors()->messages();

        $this->assertSame([], $errors(['store_ids' => [1, '2']]));
        $this->assertSame(['store_ids'], array_keys($errors([])));
        $this->assertSame('Please select a store', $errors([])['store_ids'][0]);
        $this->assertSame(['store_ids'], array_keys($errors(['store_ids' => 'abc'])));
        $this->assertSame(['store_ids'], array_keys($errors(['store_ids' => []])));
        $this->assertSame(['store_ids.0'], array_keys($errors(['store_ids' => ['a']])));
    }

    public function test_a_refusal_needs_a_reason_of_at_most_255_characters(): void
    {
        $errors = fn (array $data) => app(HappyHourValidation::class)->rejectionReason(Request::create('/x', 'POST', $data))->errors()->messages();

        $this->assertSame([], $errors(['rejection_reason' => str_repeat('r', 255)]));
        $this->assertSame('Rejection reason is required', $errors([])['rejection_reason'][0]);
        $this->assertSame('Rejection reason is required', $errors(['rejection_reason' => ''])['rejection_reason'][0]);
        $this->assertArrayHasKey('rejection_reason', $errors(['rejection_reason' => str_repeat('r', 256)]));
        $this->assertArrayHasKey('rejection_reason', $errors(['rejection_reason' => ['x']]));
    }

    // ---- the guards that must still come first (these are why it is a service)

    public function test_the_validators_moved_out_of_the_controller(): void
    {
        foreach (['buildValidator', 'validateDateRangeOrder', 'validateCustomSchedule', 'earliestAllowedDate'] as $method) {
            $this->assertFalse(method_exists(HappyHourController::class, $method), "$method is in the service now");
        }
    }

    public function test_a_missing_happy_hour_is_a_404_before_anything_is_validated(): void
    {
        $admin = Admin::where('role_id', 1)->first();
        $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 4]);

        $this->postJson('admin/happy-hour/edit/999999999', ['discount' => '0'])->assertNotFound();
        $this->postJson('admin/happy-hour/add-store/999999999', [])->assertNotFound();
    }

    /** An ended happy hour answers "already ended" even to a bad payload: the guard runs before the validation. */
    public function test_an_ended_happy_hour_refuses_before_it_validates_the_store_ids(): void
    {
        $ended = HappyHour::where('module_id', 4)->get()->first(fn ($h) => $h->hasEnded());
        if (! $ended) {
            $this->markTestSkipped('no ended happy hour in module 4');
        }
        $admin = Admin::where('role_id', 1)->first();
        $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 4]);

        $res = $this->postJson("admin/happy-hour/add-store/{$ended->id}", ['store_ids' => ['not-an-integer']]);

        $res->assertStatus(403);
        $this->assertSame([['code' => 'happy_hour', 'message' => 'This happy hour has already ended']], $res->json('errors'));
    }

    // ---- BogoOfferValidation (section 131)

    private function bogo(array $over = [], ?BogoOffer $offer = null, bool $image = true): array
    {
        Carbon::setTestNow('2026-11-08 12:00:00');
        $data = $over + ['title' => ['Promo'], 'lang' => ['default'], 'description' => ['d'], 'buy_qty' => '1', 'get_qty' => '1', 'start_date' => '2027-01-01 10:00', 'end_date' => '2027-02-01 10:00', 'order_types' => ['delivery']];
        $files = $image ? ['image' => UploadedFile::fake()->image('a.png', 30, 30)] : [];

        if ($offer) {
            return app(BogoOfferValidation::class)->form(Request::create('/x', 'POST', $data, [], $files), $offer)->errors()->messages();
        }

        // the create form is a FormRequest: go through the real class, so the test also proves it applies the shared rules
        $request = BogoOfferRequest::create('/x', 'POST', $data, [], $files);
        $request->setContainer(app())->setRedirector(app('redirect'));

        return (fn () => $this->getValidatorInstance())->call($request)->errors()->messages();
    }

    /** An offer with no enrolments: not locked, and it started on the given day. */
    private function unlockedOffer(string $start): BogoOffer
    {
        $offer = new BogoOffer();
        $offer->start_date = Carbon::parse($start);

        return $offer;
    }

    public function test_a_complete_bogo_form_passes(): void
    {
        $this->assertSame([], $this->bogo());
        $this->assertSame([], $this->bogo(['order_types' => ['delivery', 'take_away'], 'usage_limit_total' => '5', 'usage_limit_per_customer' => '1']));
        $this->assertSame([], $this->bogo(['description' => null, 'order_types' => null]), 'description and order types are optional');
    }

    public function test_the_title_the_description_and_the_language_list_are_checked(): void
    {
        $this->assertSame(['title', 'title.0'], array_keys($this->bogo(['title' => null])), 'a missing list fails the array rule and the default entry');
        $this->assertSame('Default title is required', $this->bogo(['title' => null])['title.0'][0]);
        $this->assertSame(['title.0'], array_keys($this->bogo(['title' => [str_repeat('x', 31)]])));
        $this->assertSame([], $this->bogo(['title' => [str_repeat('x', 30)]]));
        $this->assertSame(['title.1'], array_keys($this->bogo(['title' => ['ok', str_repeat('x', 31)]])));
        $this->assertSame([], $this->bogo(['title' => ['ok', null]]));
        $this->assertSame(['description.0'], array_keys($this->bogo(['description' => [str_repeat('y', 151)]])));
        $this->assertSame(['description'], array_keys($this->bogo(['description' => 'text'])));
        $this->assertSame(['lang'], array_keys($this->bogo(['lang' => null])));
    }

    public function test_the_picture_is_required_on_create_and_optional_on_edit(): void
    {
        $this->assertSame(['image'], array_keys($this->bogo([], null, image: false)));
        $this->assertSame([], $this->bogo([], $this->unlockedOffer('2027-01-01'), image: false));
    }

    public function test_the_window_may_not_start_or_end_in_the_past_or_run_backwards(): void
    {
        $this->assertSame(['start_date'], array_keys($this->bogo(['start_date' => '2026-01-01 10:00'])));
        $this->assertSame('The offer cannot start in the past', $this->bogo(['start_date' => '2026-01-01 10:00'])['start_date'][0]);
        $this->assertSame(['start_date'], array_keys($this->bogo(['start_date' => 'soon'])));
        $this->assertSame(['start_date'], array_keys($this->bogo(['start_date' => null])));
        $this->assertSame(['end_date'], array_keys($this->bogo(['end_date' => null])));
        $this->assertSame(['end_date'], array_keys($this->bogo(['end_date' => '2027-01-01 10:00'])), 'a window of zero length is refused');
        $this->assertSame([], $this->bogo(['end_date' => '2027-01-01 10:01']));
        $this->assertSame(['end_date'], array_keys($this->bogo(['end_date' => '2026-12-01 10:00'])));
        // an end before today also breaks the "not in the past" rule, whose message is the custom one
        $this->assertContains('The offer cannot end before it starts or in the past', $this->bogo(['end_date' => '2026-11-01 10:00'])['end_date']);
        $this->assertSame(['start_date', 'end_date'], array_keys($this->bogo(['start_date' => '2026-01-01 10:00', 'end_date' => '2026-02-01 10:00'])));
    }

    public function test_an_edit_may_keep_an_older_start_but_not_move_to_a_new_past_one(): void
    {
        $offer = $this->unlockedOffer('2026-10-01');

        $this->assertSame([], $this->bogo(['start_date' => '2026-10-01 10:00'], $offer), 'the stored start is the floor');
        $this->assertSame([], $this->bogo(['start_date' => '2026-10-15 10:00'], $offer));
        $this->assertSame(['start_date'], array_keys($this->bogo(['start_date' => '2026-09-30 10:00'], $offer)), 'but nothing earlier than it');
        $this->assertSame(['start_date'], array_keys($this->bogo(['start_date' => '2026-10-01 10:00'], $this->unlockedOffer('2027-03-01'))), 'a stored start in the future does not lower the floor below today');
    }

    public function test_the_quantities_are_required_until_the_offer_is_locked(): void
    {
        $this->assertSame(['buy_qty', 'get_qty'], array_keys($this->bogo(['buy_qty' => null, 'get_qty' => null])));
        $this->assertSame(['buy_qty'], array_keys($this->bogo(['buy_qty' => '0'])));
        $this->assertSame(['get_qty'], array_keys($this->bogo(['get_qty' => 'a'])));
        $this->assertSame(['buy_qty', 'get_qty'], array_keys($this->bogo(['buy_qty' => null, 'get_qty' => null], $this->unlockedOffer('2027-01-01'))), 'still required on an edit while nothing is built');

        $locked = BogoOffer::whereHas('enrollments')->where('module_id', 4)->first();
        if (! $locked) {
            $this->markTestSkipped('no offer with an enrolment in module 4');
        }
        // the quantities are frozen once a store has built a bundle: they are not validated at all
        $errors = $this->bogo(['buy_qty' => '0', 'get_qty' => 'a', 'start_date' => $locked->start_date->format('Y-m-d H:i'), 'end_date' => '2030-01-01 10:00'], $locked, image: false);
        $this->assertArrayNotHasKey('buy_qty', $errors);
        $this->assertArrayNotHasKey('get_qty', $errors);
    }

    public function test_the_usage_limits_and_order_types_are_checked(): void
    {
        $this->assertSame(['usage_limit_total'], array_keys($this->bogo(['usage_limit_total' => '0'])));
        $this->assertSame(['usage_limit_per_customer'], array_keys($this->bogo(['usage_limit_per_customer' => 'x'])));
        $this->assertSame([], $this->bogo(['usage_limit_total' => null, 'usage_limit_per_customer' => null]));
        $this->assertSame(['order_types.0'], array_keys($this->bogo(['order_types' => ['bogus']])));
        $this->assertSame('Unsupported order type', $this->bogo(['order_types' => ['bogus']])['order_types.0'][0]);
        $this->assertSame(['order_types.1'], array_keys($this->bogo(['order_types' => ['delivery', 'parcel']])));
        $this->assertSame(['order_types'], array_keys($this->bogo(['order_types' => 'delivery'])));
    }

    public function test_the_enrolment_forms_want_both_item_lists_and_a_store(): void
    {
        $items = ['buy_items' => [['item_id' => 1]], 'get_items' => [['item_id' => 2]]];
        $new = fn (array $d) => array_keys(app(BogoOfferValidation::class)->newEnrollment(Request::create('/x', 'POST', $d))->errors()->messages());
        $rework = fn (array $d) => array_keys(app(BogoOfferValidation::class)->enrollmentItems(Request::create('/x', 'POST', $d))->errors()->messages());

        $this->assertSame([], $new(['store_id' => 45] + $items));
        $this->assertSame(['store_id', 'buy_items', 'get_items'], $new([]));
        $this->assertSame(['store_id'], $new(['store_id' => 'abc'] + $items));
        $this->assertSame(['buy_items'], $new(['store_id' => 45, 'buy_items' => [], 'get_items' => $items['get_items']]));
        $this->assertSame(['get_items'], $new(['store_id' => 45, 'buy_items' => $items['buy_items']]));
        $this->assertSame(['buy_items', 'get_items'], $new(['store_id' => 45, 'buy_items' => 'a', 'get_items' => 'b']));

        $this->assertSame([], $rework($items));
        $this->assertSame(['buy_items', 'get_items'], $rework([]));
        $this->assertSame(['buy_items'], $rework(['get_items' => $items['get_items']]));
        $this->assertSame(['get_items'], $rework(['buy_items' => $items['buy_items']]));
        $this->assertSame([], $rework(['store_id' => 'abc'] + $items), 'the store is not part of a rework');
    }

    public function test_a_bogo_refusal_needs_a_reason_of_at_most_255_characters(): void
    {
        $reason = fn (array $d) => app(BogoOfferValidation::class)->rejectionReason(Request::create('/x', 'POST', $d))->errors()->messages();
        $this->assertSame([], $reason(['rejection_reason' => str_repeat('r', 255)]));
        $this->assertSame('Rejection reason is required', $reason([])['rejection_reason'][0]);
        $this->assertSame('Rejection reason is required', $reason(['rejection_reason' => ''])['rejection_reason'][0]);
        $this->assertArrayHasKey('rejection_reason', $reason(['rejection_reason' => str_repeat('r', 256)]));
        $this->assertArrayHasKey('rejection_reason', $reason(['rejection_reason' => ['x']]));
    }

    // ---- the guards that must still come first (these are why it is a service)

    private function asAdmin(): void
    {
        $admin = Admin::where('role_id', 1)->first();
        $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 4]);
    }

    public function test_the_bogo_validators_moved_out_of_the_controller(): void
    {
        foreach (['rules', 'messages', 'earliestAllowedDate'] as $method) {
            $this->assertFalse(method_exists(BogoOfferController::class, $method), "$method is in the service now");
        }
        $this->assertFalse(method_exists(BogoOfferValidation::class, 'storePicker'), 'the store picker is a FormRequest now');
    }

    public function test_a_missing_or_foreign_bogo_offer_is_a_404_before_anything_is_validated(): void
    {
        $this->asAdmin();
        $foreign = BogoOffer::where('module_id', '!=', 4)->value('id');

        foreach (array_filter([999999999, $foreign]) as $id) {
            $this->postJson("admin/bogo-offer/edit/$id", ['order_types' => ['bogus']])->assertNotFound();
            $this->postJson("admin/bogo-offer/add-store/$id", [])->assertNotFound();
            $this->postJson("admin/bogo-offer/enrollment/$id/1", [])->assertNotFound();
            $this->postJson("admin/bogo-offer/confirmation/$id/1/rejected", [])->assertNotFound();
        }
    }

    public function test_an_ended_bogo_offer_refuses_before_it_validates_the_store(): void
    {
        $ended = BogoOffer::where('module_id', 4)->get()->first(fn ($o) => $o->end_date && $o->end_date->isPast());
        if (! $ended) {
            $this->markTestSkipped('no ended offer in module 4');
        }
        $this->asAdmin();

        $res = $this->postJson("admin/bogo-offer/add-store/{$ended->id}", ['store_id' => 'not-an-integer']);

        $res->assertStatus(403);
        $this->assertSame([['code' => 'offer', 'message' => 'This offer has already ended']], $res->json('errors'));
    }

    public function test_a_decided_enrolment_refuses_before_its_items_are_validated(): void
    {
        $approved = BogoOfferStore::where('status', 'approved')->whereHas('bogoOffer', fn ($q) => $q->where('module_id', 4))->first();
        if (! $approved) {
            $this->markTestSkipped('no approved enrolment in module 4');
        }
        $this->asAdmin();

        $res = $this->postJson("admin/bogo-offer/enrollment/{$approved->bogo_offer_id}/{$approved->id}", []);

        $res->assertStatus(403);
        $this->assertSame('status', $res->json('errors.0.code'));
    }

    // ---- ItemValidation (section 134)

    /** Field errors of the store (or update) form. The category is left out on purpose in the route tests below; here it is sent. */
    private function item(array $over = [], string $form = 'store', string $module = 'food', bool $image = true, array $files = []): array
    {
        Config::set('module.current_module_type', $module);
        $data = $over + ['name' => ['Item'], 'description' => ['desc'], 'category_id' => '1', 'price' => '10', 'store_id' => '1', 'discount' => '0'];
        $files = $files + ($image ? ['image' => UploadedFile::fake()->image('a.png', 30, 30)] : []);

        return app(ItemValidation::class)->$form(Request::create('/x', 'POST', $data, [], $files))->errors()->messages();
    }

    public function test_a_complete_item_form_passes(): void
    {
        $this->assertSame([], $this->item());
        $this->assertSame([], $this->item([], 'update', image: false));
        $this->assertSame([], $this->item(['discount' => null]));
    }

    public function test_the_name_the_description_the_category_and_the_store_are_checked_on_both_forms(): void
    {
        foreach (['store', 'update'] as $form) {
            $this->assertSame(['name.0'], array_keys($this->item(['name' => ['']], $form)), $form);
            $this->assertSame('Default name is required', $this->item(['name' => ['']], $form)['name.0'][0], $form);
            $this->assertSame(['name.1'], array_keys($this->item(['name' => ['ok', str_repeat('n', 192)]], $form)), $form);
            $this->assertSame([], $this->item(['name' => ['ok', str_repeat('n', 191)]], $form), $form);
            $this->assertSame(['description.0'], array_keys($this->item(['description' => ['']], $form)), $form);
            $this->assertSame('Default description is required', $this->item(['description' => ['']], $form)['description.0'][0], $form);
            $this->assertSame(['description.1'], array_keys($this->item(['description' => ['d', str_repeat('d', 1001)]], $form)), $form);
            $this->assertSame([], $this->item(['description' => ['d', str_repeat('d', 1000)]], $form), $form);
            $this->assertStringContainsString('1000', $this->item(['description' => ['d', str_repeat('d', 1001)]], $form)['description.1'][0], $form);
            $this->assertSame(['category_id'], array_keys($this->item(['category_id' => null], $form)), $form);
            $this->assertSame('Category required', $this->item(['category_id' => null], $form)['category_id'][0], $form);
            $this->assertSame(['store_id'], array_keys($this->item(['store_id' => null], $form)), $form);
        }
        $this->assertSame(['description', 'description.0'], array_keys($this->item(['description' => 'text'], 'update')), 'an edit wants a list of descriptions');
    }

    public function test_the_price_and_the_discount_are_checked_on_both_forms(): void
    {
        foreach (['store', 'update'] as $form) {
            $this->assertSame(['price'], array_keys($this->item(['price' => null], $form)), $form);
            $this->assertSame(['price'], array_keys($this->item(['price' => 'abc'], $form)), $form);
            $this->assertSame(['price'], array_keys($this->item(['price' => '0'], $form)), $form);
            $this->assertSame(['price'], array_keys($this->item(['price' => '1000000000000'], $form)), $form);
            $this->assertSame([], $this->item(['price' => '999999999999.999'], $form), $form);
            $this->assertSame(['discount'], array_keys($this->item(['discount' => 'x'], $form)), $form);
            $this->assertSame(['discount'], array_keys($this->item(['discount' => '-1'], $form)), $form);
            $this->assertSame([], $this->item(['discount' => '0'], $form), $form);
        }
    }

    public function test_the_picture_is_required_unless_the_module_is_food_or_the_item_comes_from_the_gallery(): void
    {
        $this->assertSame(['image'], array_keys($this->item([], 'store', 'ecommerce', image: false)));
        $this->assertSame('Thumbnail image is required', $this->item([], 'store', 'ecommerce', image: false)['image'][0]);
        $this->assertSame([], $this->item([], 'store', 'food', image: false));
        $this->assertSame([], $this->item(['product_gellary' => '1'], 'store', 'ecommerce', image: false));
        $this->assertSame([], $this->item([], 'update', 'ecommerce', image: false), 'an edit never needs a new picture');
    }

    public function test_the_video_fields_are_checked_on_both_forms(): void
    {
        foreach (['store', 'update'] as $form) {
            $this->assertSame(['video_upload_type'], array_keys($this->item(['video_upload_type' => 'zip'], $form)), $form);
            $this->assertSame(['video_link'], array_keys($this->item(['video_link' => 'ftp://example.com/v'], $form)), $form);
            $this->assertSame(['video_link'], array_keys($this->item(['video_link' => 'not a url'], $form)), $form);
            $this->assertSame(['video_link'], array_keys($this->item(['video_link' => 'http://'], $form)), $form.': a scheme alone is not a link');
            $this->assertSame(['video_link'], array_keys($this->item(['video_link' => 'http://exa mple.com/v'], $form)), $form);
            $this->assertSame([], $this->item(['video_link' => 'https://example.com/v'], $form), $form);
            $this->assertSame([], $this->item(['video_link' => 'http://example.com/v'], $form), $form);
            $this->assertSame(['remove_video'], array_keys($this->item(['remove_video' => '2'], $form)), $form);
            $this->assertSame([], $this->item(['remove_video' => '1'], $form), $form);
            $this->assertSame(['video'], array_keys($this->item([], $form, files: ['video' => UploadedFile::fake()->create('v.txt', 5, 'text/plain')])), $form);
        }
    }

    public function test_the_generators_validators_want_their_list(): void
    {
        $bag = fn (string $method, array $d) => array_keys(app(ItemValidation::class)->$method(Request::create('/x', 'POST', $d))->errors()->messages());

        $this->assertSame([], $bag('foodVariations', ['options' => [['name' => 'Size']]]));
        $this->assertSame(['options'], $bag('foodVariations', []));
        $this->assertSame([], $bag('variationChoice', ['choice' => ['Color']]));
        $this->assertSame(['choice'], $bag('variationChoice', ['choice' => '']));
        $this->assertSame(['choice'], $bag('variationChoice', []));
    }

    // ---- the guards and the order that must stay (these are why it is a service)

    public function test_the_validators_moved_out_of_the_item_controller(): void
    {
        foreach (['productVideoValidationRules', 'productVideoMaxSizeKb', 'videoLinkRule'] as $method) {
            $this->assertFalse(method_exists(ItemController::class, $method), "$method is in the service now");
        }
        foreach (['store', 'update', 'food_variation_generator', 'variation_generator'] as $method) {
            $this->assertSame(\Illuminate\Http\Request::class, (new ReflectionMethod(ItemController::class, $method))->getParameters()[0]->getType()->getName(), "$method must stay a plain Request: the pharmacy hand-off comes first");
        }
    }

    /** The category is left out of every payload: nothing here can pass, so no item is saved and no file is written. */
    public function test_the_discount_error_is_added_after_the_rule_errors_and_the_reply_is_the_code_list(): void
    {
        $this->asAdmin();
        $payload = ['name' => ['Item'], 'description' => ['desc'], 'price' => '10', 'store_id' => '1', 'discount_type' => 'amount', 'discount' => '10'];

        $res = $this->postJson('admin/item/store', $payload);

        $res->assertOk();
        $this->assertSame([['code' => 'category_id', 'message' => 'Category required'], ['code' => 'unit_price', 'message' => 'Discount must be less than the unit price']], $res->json('errors'));

        $res = $this->postJson('admin/item/store', ['discount' => '5'] + $payload);
        $this->assertSame(['category_id'], array_column($res->json('errors'), 'code'));
    }

    public function test_a_variation_generator_that_is_given_a_bad_option_answers_its_own_message(): void
    {
        $this->asAdmin();
        $option = ['name' => 'Size', 'type' => 'single', 'min' => 3, 'max' => 1, 'values' => [['label' => 'S', 'optionPrice' => 0]]];

        $res = $this->postJson('admin/item/food-variation-generate', ['options' => [$option]]);

        // translate() on the expected side as well: a key that is new to the lang file reads differently on its first lookup
        $this->assertSame([['code' => 'name', 'message' => translate('messages.Minimum value can not be greater then maximum value')]], $res->json('errors'));
    }

    // ---- BusinessSettingsValidation (section 135)

    private function bsErrors(string $method, array $data, array $files = [], ...$more): array
    {
        return app(BusinessSettingsValidation::class)->$method(Request::create('/x', 'POST', $data, [], $files), ...$more)->errors()->messages();
    }

    public function test_the_units_must_be_one_of_the_known_values_with_the_unit_message(): void
    {
        $ok = ['distance_unit' => 'km', 'weight_unit' => 'kg', 'dimension_unit' => 'cm'];

        $this->assertSame([], $this->bsErrors('units', $ok));
        $this->assertSame([], $this->bsErrors('units', ['distance_unit' => 'mi', 'weight_unit' => 'lb', 'dimension_unit' => 'in']));
        $this->assertSame(['distance_unit', 'weight_unit', 'dimension_unit'], array_keys($this->bsErrors('units', [])));
        $this->assertSame(['distance_unit'], array_keys($this->bsErrors('units', ['distance_unit' => 'xx'] + $ok)));
        $this->assertSame(['weight_unit'], array_keys($this->bsErrors('units', ['weight_unit' => 'ton'] + $ok)));
        $this->assertSame(['dimension_unit'], array_keys($this->bsErrors('units', ['dimension_unit' => 'mm'] + $ok)));
        // the other systems' units are not accepted for a field, only its own two
        foreach ([['distance_unit', ['nm', 'm', 'kg', 'cm']], ['weight_unit', ['t', 'g', 'km', 'in']], ['dimension_unit', ['mm', 'm', 'kg', 'km']]] as [$field, $wrong]) {
            foreach ($wrong as $value) {
                $this->assertSame([$field], array_keys($this->bsErrors('units', [$field => $value] + $ok)), "$field=$value");
            }
        }
        // a blank, a missing and a wrong value each get the field's own message
        foreach ([['distance_unit', 'distance'], ['weight_unit', 'weight'], ['dimension_unit', 'dimension']] as [$field, $word]) {
            $this->assertSame("Please select a $word unit", $this->bsErrors('units', array_diff_key($ok, [$field => 1]))[$field][0], "$field missing");
            $this->assertSame("Please select a $word unit", $this->bsErrors('units', [$field => ''] + $ok)[$field][0], "$field blank");
            $this->assertSame("Please select a $word unit", $this->bsErrors('units', [$field => 'x'] + $ok)[$field][0], "$field wrong");
        }
    }

    public function test_the_ride_share_messages_are_limited_and_a_switched_on_one_needs_its_default_language_text(): void
    {
        $types = ['customer' => NOTIFICATION_FOR_RIDE_SHARE_CUSTOMER, 'driver' => NOTIFICATION_FOR_RIDE_SHARE_DRIVER];
        $first = 'customer_'.NOTIFICATION_FOR_RIDE_SHARE_CUSTOMER[0]['key'];
        $second = 'customer_'.NOTIFICATION_FOR_RIDE_SHARE_CUSTOMER[1]['key'];
        $driver = 'driver_'.NOTIFICATION_FOR_RIDE_SHARE_DRIVER[0]['key'];
        $check = fn (array $d, $index = 0) => $this->bsErrors('rideShareMessages', $d, [], $types, $index);

        $this->assertSame([], $check([]));
        $this->assertSame([], $check([$first.'_message' => [str_repeat('m', 255)]]));
        $this->assertSame([$first.'_message.0'], array_keys($check([$first.'_message' => [str_repeat('m', 256)]])));
        $this->assertSame([$driver.'_message.0'], array_keys($check([$driver.'_message' => [str_repeat('m', 256)]])), 'every user type is limited');
        $this->assertSame([$first.'_message'], array_keys($check([$first.'_message' => 'text'])));
        $this->assertStringContainsString('255', $check([$first.'_message' => [str_repeat('m', 256)]])[$first.'_message.0'][0]);

        // switched on: the default-language text is required, and blank counts as missing
        $this->assertSame([$first.'_message.0'], array_keys($check([$first.'_status' => '1'])));
        $this->assertSame([$first.'_message.0'], array_keys($check([$first.'_status' => '1', $first.'_message' => ['   ']])));
        $this->assertSame([], $check([$first.'_status' => '1', $first.'_message' => ['Done']]));
        $this->assertSame([$second.'_message.0'], array_keys($check([$first.'_status' => '1', $first.'_message' => ['Done'], $second.'_status' => '1'])), 'each switched-on one is checked');
        $this->assertSame([$driver.'_message.0'], array_keys($check([$driver.'_status' => '1'])));
        $this->assertSame('Write a message for '.translate(NOTIFICATION_FOR_RIDE_SHARE_CUSTOMER[0]['value']).' or switch it off', $check([$first.'_status' => '1'])[$first.'_message.0'][0]);

        // the default language is the one at the given index, not always the first
        $this->assertSame([$first.'_message.1'], array_keys($check([$first.'_status' => '1', $first.'_message' => ['Hi', '']], 1)));
        $this->assertSame([], $check([$first.'_status' => '1', $first.'_message' => ['', 'Hi']], 1));
        // a message is checked even when it is switched off
        $this->assertSame([$first.'_message.0'], array_keys($check([$first.'_message' => [str_repeat('m', 256)]])));
    }

    public function test_the_landing_page_checks_want_a_mode_a_url_and_a_zip(): void
    {
        $this->assertSame([], $this->bsErrors('landingMode', ['landing_integration_via' => 'url']));
        $this->assertSame([], $this->bsErrors('landingMode', ['landing_integration_via' => 'file_upload']));
        $this->assertSame([], $this->bsErrors('landingMode', ['landing_integration_via' => 'none']));
        $this->assertSame(['landing_integration_via'], array_keys($this->bsErrors('landingMode', [])));
        foreach (['ftp', 'other', 'URL', 'zip'] as $wrong) {
            $this->assertSame(['landing_integration_via'], array_keys($this->bsErrors('landingMode', ['landing_integration_via' => $wrong])), $wrong);
        }

        $this->assertSame([], $this->bsErrors('landingUrl', ['redirect_url' => 'https://example.com/x']));
        $this->assertSame(['redirect_url'], array_keys($this->bsErrors('landingUrl', [])));
        $this->assertSame(['redirect_url'], array_keys($this->bsErrors('landingUrl', ['redirect_url' => 'nope'])));

        $zip = fn () => ['file_upload' => UploadedFile::fake()->create('site.zip', 4, 'application/zip')];
        $txt = fn () => ['file_upload' => UploadedFile::fake()->create('site.txt', 4, 'text/plain')];
        $this->assertSame([], $this->bsErrors('landingZip', ['file_exist' => '0'], $zip()));
        $this->assertSame(['file_upload'], array_keys($this->bsErrors('landingZip', ['file_exist' => '0'])));
        $this->assertSame('Zip file is required', $this->bsErrors('landingZip', ['file_exist' => '0'])['file_upload'][0]);
        $this->assertSame([], $this->bsErrors('landingZip', ['file_exist' => '1']), 'with a zip already stored the upload is optional');
        $this->assertSame(['file_upload'], array_keys($this->bsErrors('landingZip', ['file_exist' => '1'], $txt())), 'but a file that is sent must be a zip');
    }

    // ---- the guards and the order that must stay

    public function test_the_validators_moved_out_of_the_business_settings_controller(): void
    {
        $this->assertFalse(defined(BusinessSettingsController::class.'::NOTIFICATION_MESSAGE_MAX'), 'the limit lives in the service now');
        foreach (['business_setup', 'update_fcm_messages_ride_share', 'landing_page_settings_update', 'payment_config_update'] as $method) {
            $this->assertSame(Request::class, (new ReflectionMethod(BusinessSettingsController::class, $method))->getParameters()[0]->getType()->getName(), "$method must stay a plain Request: its guards run first");
        }
    }

    /** A bad landing mode answers the {status:error, message} reply and changes nothing. */
    public function test_a_bad_landing_mode_answers_the_status_error_reply(): void
    {
        $this->asAdmin();

        $res = $this->postJson('admin/business-settings/update-landing-setup', ['choose_admin_landing' => 'custom', 'landing_integration_via' => 'ftp']);

        $res->assertOk();
        $this->assertSame(['status' => 'error', 'message' => 'The selected landing integration via is invalid.'], $res->json());
        $res = $this->postJson('admin/business-settings/update-landing-setup', ['choose_admin_landing' => 'custom', 'landing_integration_via' => 'url', 'redirect_url' => 'nope']);
        $this->assertSame('error', $res->json('status'));
    }

    /** The gateway form is validated once and that result is what is stored (twice: live and test). Runs inside the rolled-back test transaction. */
    public function test_a_gateway_save_stores_exactly_the_validated_fields_as_live_and_test_values(): void
    {
        $row = Setting::where('key_name', 'paytm')->where('settings_type', 'payment_config')->first();
        if (! $row || ! isset(json_decode((string) $row->additional_data)->gateway_image)) {
            $this->markTestSkipped('paytm has no stored logo here, so a save without a picture is refused');
        }
        $this->asAdmin();

        $this->post('admin/business-settings/third-party/payment-method-update', [
            'gateway' => 'paytm', 'gateway_title' => 'Probe', 'mode' => 'test', 'status' => '1',
            'merchant_key' => 'k1', 'merchant_id' => 'm1', 'merchant_website_link' => 'https://probe.test', 'not_a_field' => 'x',
        ]);

        $saved = Setting::where('key_name', 'paytm')->where('settings_type', 'payment_config')->first();
        $expected = ['gateway' => 'paytm', 'mode' => 'test', 'status' => '1', 'merchant_key' => 'k1', 'merchant_id' => 'm1', 'merchant_website_link' => 'https://probe.test'];
        $this->assertEquals($expected, $saved->live_values);
        $this->assertEquals($expected, $saved->test_values);
        $this->assertSame('test', $saved->mode);
        $this->assertSame(1, $saved->is_active);
    }
}
