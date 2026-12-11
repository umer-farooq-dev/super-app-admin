<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConversationController;
use App\Http\Controllers\Admin\CustomerWalletController;
use App\Http\Controllers\Admin\POSController;
use App\Http\Controllers\Admin\Promotion\BogoOfferController;
use App\Http\Controllers\Admin\Promotion\HappyHourController;
use App\Http\Controllers\Admin\System\AddonController;
use App\Http\Controllers\Admin\Vendor\VendorManagementController;
use App\Http\Requests\Panel\Admin\Conversation\ReplyRequest;
use App\Http\Requests\Panel\Admin\Pos\DeliveryAddressRequest;
use App\Http\Requests\Panel\Admin\Promotion\BogoOfferRequest;
use App\Http\Requests\Panel\Admin\Promotion\BogoStoreItemsRequest;
use App\Http\Requests\Panel\Admin\Promotion\HappyHourRequest;
use App\Http\Requests\Panel\Admin\Vendor\AddSlotRequest;
use App\Http\Requests\Panel\Admin\Vendor\AddStoreRequest;
use App\Http\Requests\Panel\Admin\System\AddonUploadRequest;
use App\Http\Requests\Panel\Admin\Wallet\AddFundRequest;
use App\Models\Admin;
use App\Models\Vendor;
use App\Services\System\ValidationErrorService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

/**
 * The admin FormRequests that replaced inline `Validator::make()` calls (doc section 127):
 * `AddFundRequest`, `Conversation\ReplyRequest`, `AddonUploadRequest`, `Pos\DeliveryAddressRequest`, `Vendor\AddSlotRequest` and `Vendor\AddStoreRequest` (doc section 128).
 *
 * The requests are validated DIRECTLY and never reach their controllers, on purpose: a valid conversation reply sends a push
 * notification, a valid add-on zip is unpacked into `Modules/`, and a valid wallet top-up notifies the customer. What is pinned
 * here is (a) which payloads pass, (b) the exact failure reply each screen's JavaScript reads, and (c) that the controller
 * method really takes the request (so the rules cannot be bypassed by a later edit).
 */
class PanelAdminValidationRequestsTest extends TestCase
{
    use DatabaseTransactions;

    /** Validate $class against a payload. Answers null when it passes, else [status, decoded body]. */
    private function failure(string $class, array $payload, array $files = []): ?array
    {
        $request = $class::create('/probe', 'POST', $payload, [], $files);
        $request->setContainer(app())->setRedirector(app('redirect'));

        try {
            $request->validateResolved();
        } catch (HttpResponseException $e) {
            $r = $e->getResponse();

            return [$r->getStatusCode(), json_decode($r->getContent(), true)];
        }

        return null;
    }

    private function userId(): int
    {
        $id = DB::table('users')->orderBy('id')->value('id');
        if (! $id) {
            $this->markTestSkipped('no customer');
        }

        return (int) $id;
    }

    // ---- wiring: the controller methods take the requests

    public function test_the_controller_methods_take_their_form_requests(): void
    {
        foreach ([
            [CustomerWalletController::class, 'add_fund', AddFundRequest::class],
            [ConversationController::class, 'store', ReplyRequest::class],
            [AddonController::class, 'upload', AddonUploadRequest::class],
            [POSController::class, 'addDeliveryInfo', DeliveryAddressRequest::class],
            [VendorManagementController::class, 'addSlot', AddSlotRequest::class],
            [VendorManagementController::class, 'addStore', AddStoreRequest::class],
            [BogoOfferController::class, 'add', BogoOfferRequest::class],
            [BogoOfferController::class, 'getStoreItems', BogoStoreItemsRequest::class],
            [HappyHourController::class, 'add', HappyHourRequest::class],
        ] as [$controller, $method, $request]) {
            $this->assertSame($request, (new ReflectionMethod($controller, $method))->getParameters()[0]->getType()->getName(), "$controller::$method");
        }
    }

    // ---- AddFundRequest

    public function test_a_wallet_top_up_with_a_customer_and_an_amount_passes(): void
    {
        $this->assertNull($this->failure(AddFundRequest::class, ['customer_id' => $this->userId(), 'amount' => '5']));
        $this->assertNull($this->failure(AddFundRequest::class, ['customer_id' => $this->userId(), 'amount' => '0.01', 'reference' => str_repeat('x', 191)]));
    }

    public function test_a_wallet_top_up_that_is_wrong_answers_the_ajax_error_at_422_grouped_by_field(): void
    {
        $uid = $this->userId();
        foreach ([
            'nothing' => [[], ['customer_id', 'amount']],
            'unknown customer' => [['customer_id' => 999999999, 'amount' => '5'], ['customer_id']],
            'no amount' => [['customer_id' => $uid], ['amount']],
            'amount not a number' => [['customer_id' => $uid, 'amount' => 'abc'], ['amount']],
            'amount zero' => [['customer_id' => $uid, 'amount' => '0'], ['amount']],
            'amount below one cent' => [['customer_id' => $uid, 'amount' => '0.001'], ['amount']],
            'reference too long' => [['customer_id' => $uid, 'amount' => '5', 'reference' => str_repeat('x', 192)], ['reference']],
        ] as $label => [$payload, $fields]) {
            [$status, $body] = $this->failure(AddFundRequest::class, $payload);

            $this->assertSame(422, $status, $label);
            $this->assertFalse($body['ok'], $label);
            $this->assertSame('error', $body['type'], $label);
            $this->assertSame($fields, array_keys($body['errors']), $label);
            $this->assertIsArray($body['errors'][$fields[0]], 'each field maps to a LIST of messages');
        }
    }

    // ---- Conversation\ReplyRequest

    public function test_a_reply_with_text_passes(): void
    {
        $this->assertNull($this->failure(ReplyRequest::class, ['reply' => 'hello']));
    }

    /** A reply with pictures needs no text: the text is required only when the request has no `images` field at all. */
    public function test_a_reply_with_pictures_needs_no_text(): void
    {
        $this->assertNull($this->failure(ReplyRequest::class, ['images' => ['a.png']]));
        $this->assertNull($this->failure(ReplyRequest::class, ['images' => []]), 'the field being there is what counts, not its content');
        $this->assertNull($this->failure(ReplyRequest::class, ['images' => '']), 'a blank value still counts as the field being there (has(), not filled())');
        $this->assertNull($this->failure(ReplyRequest::class, ['images' => null]), 'so does null');
        $this->assertNull($this->failure(ReplyRequest::class, ['images' => ['a.png'], 'reply' => '']));
    }

    public function test_a_reply_with_neither_text_nor_pictures_answers_the_error_list_at_200(): void
    {
        foreach (['nothing' => [], 'blank' => ['reply' => ''], 'spaces' => ['reply' => '   '], 'null' => ['reply' => null], 'empty list' => ['reply' => []]] as $label => $payload) {
            [$status, $body] = $this->failure(ReplyRequest::class, $payload);

            $this->assertSame(200, $status, "$label: the chat screen reads the list from a 200");
            $this->assertSame([['code' => 'reply', 'message' => 'The reply field is required.']], $body['errors'], $label);
        }
    }

    // ---- AddonUploadRequest

    public function test_a_zip_within_the_limit_passes(): void
    {
        $this->assertNull($this->failure(AddonUploadRequest::class, [], ['file_upload' => UploadedFile::fake()->create('addon.zip', 100, 'application/zip')]));
    }

    public function test_an_addon_upload_that_is_wrong_answers_the_first_message_at_200(): void
    {
        foreach ([
            'no file' => [[], [], 'The file upload field is required.'],
            'a text file' => [[], ['file_upload' => UploadedFile::fake()->create('a.txt', 10, 'text/plain')], 'The file upload must be a file of type: zip.'],
            'a php file' => [[], ['file_upload' => UploadedFile::fake()->create('a.php', 10, 'application/x-httpd-php')], 'The file upload must be a file of type: zip.'],
            'a zip over the limit' => [[], ['file_upload' => UploadedFile::fake()->create('big.zip', (ADDON_MAX_FILE_SIZE * 1024) + 1, 'application/zip')], null],
        ] as $label => [$data, $files, $message]) {
            [$status, $body] = $this->failure(AddonUploadRequest::class, $data, $files);

            $this->assertSame(200, $status, $label);
            $this->assertSame('error', $body['status'], $label);
            $this->assertSame(['status', 'message'], array_keys($body), "$label: exactly these two keys");
            $message === null ? $this->assertStringContainsString((string) (ADDON_MAX_FILE_SIZE * 1024), $body['message'], $label) : $this->assertSame($message, $body['message'], $label);
        }
    }

    public function test_the_size_limit_is_the_addon_constant_in_kilobytes(): void
    {
        $limit = ADDON_MAX_FILE_SIZE * 1024;

        $this->assertNull($this->failure(AddonUploadRequest::class, [], ['file_upload' => UploadedFile::fake()->create('edge.zip', $limit, 'application/zip')]), 'exactly the limit passes');
        $this->assertNotNull($this->failure(AddonUploadRequest::class, [], ['file_upload' => UploadedFile::fake()->create('over.zip', $limit + 1, 'application/zip')]), 'one kilobyte over fails');
    }

    // ---- Pos\DeliveryAddressRequest

    private function address(array $override = []): array
    {
        return $override + ['contact_person_name' => 'A Name', 'contact_person_number' => '+8801712345678', 'longitude' => '90.4', 'latitude' => '23.8'];
    }

    public function test_a_complete_pos_delivery_address_passes(): void
    {
        $this->assertNull($this->failure(DeliveryAddressRequest::class, $this->address()));
    }

    public function test_a_pos_delivery_address_that_is_wrong_answers_the_error_list_at_200(): void
    {
        foreach ([
            'nothing' => [[], ['contact_person_name', 'contact_person_number', 'longitude', 'latitude']],
            'no name' => [array_diff_key($this->address(), ['contact_person_name' => 1]), ['contact_person_name']],
            'spaces for a name' => [$this->address(['contact_person_name' => '   ']), ['contact_person_name']],
            'no phone' => [array_diff_key($this->address(), ['contact_person_number' => 1]), ['contact_person_number']],
            'no longitude' => [array_diff_key($this->address(), ['longitude' => 1]), ['longitude']],
            'no latitude' => [array_diff_key($this->address(), ['latitude' => 1]), ['latitude']],
            'a phone of letters' => [$this->address(['contact_person_number' => 'abcdef']), ['contact_person_number']],
        ] as $label => [$payload, $codes]) {
            [$status, $body] = $this->failure(DeliveryAddressRequest::class, $payload);

            $this->assertSame(200, $status, "$label: the POS screen reads the list from a 200");
            $this->assertSame($codes, array_column($body['errors'], 'code'), $label);
            $this->assertNotSame('', $body['errors'][0]['message'], $label);
        }
    }

    public function test_a_bad_phone_gets_the_phone_message(): void
    {
        [, $body] = $this->failure(DeliveryAddressRequest::class, $this->address(['contact_person_number' => 'abcdef']));

        $this->assertSame('Please enter a valid phone number.', $body['errors'][0]['message']);
    }

    // ---- Vendor\AddSlotRequest and Vendor\AddStoreRequest (over HTTP, invalid payloads ONLY: a valid add-store creates a store)

    private function asAdmin(): void
    {
        $admin = Admin::where('role_id', 1)->first();
        $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 4]);
    }

    private function anyVendorId(): int
    {
        $id = DB::table('vendors')->orderBy('id')->value('id');
        if (! $id) {
            $this->markTestSkipped('no vendor');
        }

        return (int) $id;
    }

    public function test_a_bad_slot_for_a_vendor_that_exists_answers_the_error_list_at_200(): void
    {
        $this->asAdmin();
        $vid = $this->anyVendorId();
        $ok = ['day' => '2', 'start_time' => '09:00', 'end_time' => '17:00'];

        foreach ([
            'nothing' => [[], ['day', 'start_time', 'end_time']],
            'day out of range' => [['day' => '7'] + $ok, ['day']],
            'start not a time' => [['start_time' => '25:00'] + $ok, ['start_time', 'end_time']],   // `after:start_time` cannot compare with an invalid start
            'end before start' => [['end_time' => '08:00'] + $ok, ['end_time']],
        ] as $label => [$payload, $codes]) {
            $res = $this->postJson("admin/users/vendor/settings/$vid/slot", $payload);

            $res->assertOk();
            $this->assertSame($codes, array_column($res->json('errors'), 'code'), $label);
        }
    }

    public function test_a_slot_that_ends_before_it_starts_gets_the_custom_message(): void
    {
        $this->asAdmin();

        $res = $this->postJson('admin/users/vendor/settings/'.$this->anyVendorId().'/slot', ['day' => '2', 'start_time' => '09:00', 'end_time' => '08:00']);

        $this->assertSame('End time must be after the start time', $res->json('errors.0.message'));
    }

    /** The vendor is checked BEFORE the payload: a bad payload for a vendor that does not exist is a 404, not a list of errors. */
    public function test_a_bad_slot_for_a_missing_vendor_is_a_404_not_a_validation_error(): void
    {
        $this->asAdmin();

        $this->postJson('admin/users/vendor/settings/999999999/slot', [])->assertNotFound();
        $this->postJson('admin/users/vendor/settings/999999999/slot', ['day' => 'x', 'start_time' => 'x', 'end_time' => 'x'])->assertNotFound();
    }

    public function test_an_add_store_with_nothing_filled_in_answers_the_error_list_at_200(): void
    {
        $this->asAdmin();

        $res = $this->postJson('admin/users/vendor/add-store/'.$this->anyVendorId(), []);

        $res->assertOk();
        $codes = array_column($res->json('errors'), 'code');
        foreach (['name.0', 'address.0', 'latitude', 'longitude', 'email', 'phone', 'zone_id', 'store_module_id'] as $must) {
            $this->assertContains($must, $codes, $must);
        }
    }

    /** The vendor comes from the URL, not the form: an approved vendor in the URL satisfies `vendor_id`, a missing one does not. */
    public function test_the_vendor_in_the_url_is_the_one_that_is_checked(): void
    {
        $this->asAdmin();
        $approved = DB::table('vendors')->where('approval_status', Vendor::APPROVAL_APPROVED)->value('id');
        if (! $approved) {
            $this->markTestSkipped('no approved vendor');
        }

        $forApproved = array_column($this->postJson("admin/users/vendor/add-store/$approved", [])->json('errors'), 'code');
        $forMissing = $this->postJson('admin/users/vendor/add-store/999999999', [])->json('errors');

        $this->assertNotContains('vendor_id', $forApproved);
        $this->assertSame('vendor_id', $forMissing[0]['code']);
        $this->assertSame('Select an approved vendor', $forMissing[0]['message']);
    }

    // ---- BogoOfferRequest and BogoStoreItemsRequest (doc section 132). Their rules are tested field by field in PanelValidationServicesTest.

    public function test_a_bogo_create_form_that_is_wrong_answers_the_error_list_at_403(): void
    {
        $payload = ['title' => ['Promo'], 'lang' => ['default'], 'buy_qty' => '1', 'get_qty' => '1', 'start_date' => '2027-01-01 10:00', 'end_date' => '2027-02-01 10:00'];
        $image = ['image' => UploadedFile::fake()->image('a.png', 30, 30)];

        $this->assertNull($this->failure(BogoOfferRequest::class, $payload, $image));

        [$status, $body] = $this->failure(BogoOfferRequest::class, ['order_types' => ['bogus']] + $payload, $image);
        $this->assertSame(403, $status);
        $this->assertSame([['code' => 'order_types.0', 'message' => 'Unsupported order type']], $body['errors']);

        [$status, $body] = $this->failure(BogoOfferRequest::class, []);
        $this->assertSame(403, $status);
        $codes = array_column($body['errors'], 'code');
        foreach (['title.0', 'lang', 'image', 'start_date', 'end_date', 'buy_qty', 'get_qty'] as $must) {
            $this->assertContains($must, $codes, $must);
        }
    }

    public function test_the_bogo_store_picker_needs_an_integer_store_and_answers_the_error_list_at_403(): void
    {
        $this->assertNull($this->failure(BogoStoreItemsRequest::class, ['store_id' => '45']));

        foreach ([[], ['store_id' => 'abc'], ['store_id' => ''], ['store_id' => [1]]] as $payload) {
            [$status, $body] = $this->failure(BogoStoreItemsRequest::class, $payload);
            $this->assertSame(403, $status);
            $this->assertSame('store_id', $body['errors'][0]['code']);
        }
    }

    // ---- HappyHourRequest (doc section 133). The field rules and the schedule checks are tested in PanelValidationServicesTest.

    public function test_a_happy_hour_create_form_that_is_wrong_answers_the_error_list_at_403(): void
    {
        $payload = ['title' => ['Promo'], 'lang' => ['default'], 'short_description' => ['short'], 'discount' => '10', 'duration_type' => 'daily', 'start_time' => '10:00', 'date_range' => '2027-01-01 - 2027-01-10'];
        $images = fn () => ['cover_image' => UploadedFile::fake()->image('c.png', 30, 30), 'icon' => UploadedFile::fake()->image('i.png', 30, 30)];

        $this->assertNull($this->failure(HappyHourRequest::class, $payload, $images()));

        // a field rule
        [$status, $body] = $this->failure(HappyHourRequest::class, ['discount' => '0'] + $payload, $images());
        $this->assertSame(403, $status);
        $this->assertSame('discount', $body['errors'][0]['code']);

        // a check that only the after() hook makes: the date range running backwards
        [$status, $body] = $this->failure(HappyHourRequest::class, ['date_range' => '2027-02-10 - 2027-02-01'] + $payload, $images());
        $this->assertSame(403, $status);
        $this->assertSame('date_range', $body['errors'][0]['code']);

        [$status, $body] = $this->failure(HappyHourRequest::class, []);
        $this->assertSame(403, $status);
        $codes = array_column($body['errors'], 'code');
        foreach (['title.0', 'lang', 'cover_image', 'icon', 'discount', 'duration_type'] as $must) {
            $this->assertContains($must, $codes, $must);
        }
    }

    // ---- ValidationErrorService::formatMessages (the facade-free way to format an error a controller adds itself)

    public function test_formatting_plain_messages_gives_the_same_list_as_formatting_a_validator(): void
    {
        $service = app(ValidationErrorService::class);
        $validator = \Illuminate\Support\Facades\Validator::make(['a' => ''], ['a' => 'required', 'b' => 'required']);

        $this->assertSame($service->format($validator), $service->formatMessages($validator->errors()->getMessages()));
    }

    public function test_formatting_plain_messages_keeps_only_the_first_message_per_field_and_the_field_order(): void
    {
        $this->assertSame(
            // the expected side goes through translate() too: the text of a key that is not yet in the lang file depends on the file's state
            [['code' => 'amount', 'message' => translate('First')], ['code' => 'time', 'message' => translate('Only')]],
            app(ValidationErrorService::class)->formatMessages(['amount' => ['First', 'Second'], 'time' => ['Only']]),
        );
        $this->assertSame([], app(ValidationErrorService::class)->formatMessages([]));
    }
}
