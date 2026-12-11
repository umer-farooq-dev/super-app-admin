<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Http\Requests\Vendor\Business\BusinessStoreRequest;
use App\Services\Order\RepeatOrderService;
use App\Services\System\ValidationErrorService;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Builder\Http\Requests\WishlistToggleRequest;
use Tests\TestCase;

/**
 * Doc section 154: validation moved out of non-panel controllers into FormRequests. Each test pins the exact
 * failure reply the controller used to build inline (compared against the old code at the time of the move).
 */
class NonPanelValidatorMovesTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<string,string> translate() writes every new message key into these files; put them back after each test. */
    private array $langFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['en', 'bn'] as $locale) {
            $path = resource_path("lang/$locale/messages.php");
            $this->langFiles[$path] = (string) file_get_contents($path);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->langFiles as $path => $contents) {
            file_put_contents($path, $contents);
        }

        parent::tearDown();
    }

    /** @return array<string,string> */
    private function vendorHeaders(): array
    {
        $store = Store::withoutGlobalScopes()->whereHas('module', fn ($q) => $q->whereIn('module_type', ['grocery', 'food', 'pharmacy']))->approved()->orderBy('id')->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs an approved grocery/food/pharmacy store');
        }

        $vendor = Vendor::forceCreate([
            'f_name' => 'App', 'l_name' => 'Owner', 'email' => 'app-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'zone_id' => $store->zone_id, 'auth_token' => Str::random(40),
        ]);
        DB::table('stores')->where('id', $store->id)->update(['vendor_id' => $vendor->id]);

        return ['Authorization' => 'Bearer '.$vendor->auth_token, 'vendorType' => 'owner', \App\Support\Vendor\StoreContext::HEADER => (string) $store->id, 'Accept' => 'application/json'];
    }

    public function test_the_vendor_app_schedule_slot_keeps_its_422_envelope_with_translated_field_errors(): void
    {
        $headers = $this->vendorHeaders();

        $empty = $this->postJson('/api/v1/vendor/business/config/schedule', [], $headers)->assertStatus(422);
        $this->assertSame('unprocessable_entity_422', $empty->json('identical_code'));
        $this->assertNull($empty->json('content'));
        $this->assertSame(['day', 'opening_time', 'closing_time'], array_column($empty->json('errors'), 'code'));
        $this->assertSame('The day field is required.', $empty->json('errors.0.message'));

        $reversed = $this->postJson('/api/v1/vendor/business/config/schedule', ['day' => 2, 'opening_time' => '18:00:00', 'closing_time' => '09:00:00'], $headers)->assertStatus(422);
        $this->assertSame(['closing_time'], array_column($reversed->json('errors'), 'code'));
    }

    public function test_the_service_auto_fill_image_check_keeps_its_one_line_message(): void
    {
        $headers = $this->vendorHeaders();

        $missing = $this->post('/api/v1/vendor/service/ai/analyze-image', [], $headers)->assertStatus(422);
        $this->assertSame('Image is required', $missing->json('message'));

        $text = $this->post('/api/v1/vendor/service/ai/analyze-image', ['image' => \Illuminate\Http\UploadedFile::fake()->createWithContent('a.txt', 'hello')], $headers)->assertStatus(422);
        $this->assertSame('Image must be a valid image file Image must be in format: jpeg, jpg, png, gif, webp', $text->json('message'));
    }

    public function test_the_storefront_wishlist_toggle_fails_exactly_as_the_inline_validator_did(): void
    {
        foreach ([[], ['item_id' => 'abc'], ['item_id' => '']] as $body) {
            $new = $old = null;

            try {
                $this->resolveWishlistRequest($body);
            } catch (ValidationException $e) {
                $new = $e;
            }

            try {
                Validator::make($body, ['item_id' => 'required|integer'])->validate();
            } catch (ValidationException $e) {
                $old = $e;
            }

            $this->assertNotNull($new);
            $this->assertNotNull($old);
            $this->assertSame($old->errors(), $new->errors());
            $this->assertSame($old->errorBag, $new->errorBag);

            $request = Request::create('/wishlist/toggle', 'POST', $body, [], [], ['HTTP_REFERER' => 'http://localhost/wishlist']);
            $this->app->instance('request', $request);
            $handler = app(ExceptionHandler::class);
            $this->assertSame($handler->render($request, $old)->getTargetUrl(), $handler->render($request, $new)->getTargetUrl());
        }

        $this->assertSame('7', $this->resolveWishlistRequest(['item_id' => '7'])->validated('item_id'));
    }

    public function test_the_repeat_order_schedule_check_matches_the_inline_block_it_replaced(): void
    {
        $future = fn (int $days) => now()->addDays($days)->format('Y-m-d H:i:s');
        $valid = ['repeat_type' => 'weekly', 'dates' => [$future(2), $future(9)], 'payment_method' => 'cash_on_delivery', 'cart' => [['id' => 1]]];
        $inputs = [
            'valid' => $valid,
            'empty' => [],
            'bad type' => ['repeat_type' => 'daily'] + $valid,
            'dates not an array' => ['dates' => 'tomorrow'] + $valid,
            'no dates' => ['dates' => []] + $valid,
            'past date' => ['dates' => [now()->subDay()->format('Y-m-d H:i:s')]] + $valid,
            'not a date' => ['dates' => ['soon']] + $valid,
            'too many dates' => ['dates' => array_map($future, range(1, 366))] + $valid,
            'online payment' => ['payment_method' => 'digital_payment'] + $valid,
            'no cart' => ['cart' => null] + $valid,
        ];

        foreach (['en', 'bn'] as $locale) {
            app()->setLocale($locale);

            foreach ($inputs as $name => $input) {
                $this->assertSame($this->inlineRepeatScheduleErrors($input), app(RepeatOrderService::class)->scheduleErrors($input), "$locale / $name");
            }
        }

        $this->assertSame([], app(RepeatOrderService::class)->scheduleErrors($valid));
        $this->assertNotSame([], app(RepeatOrderService::class)->scheduleErrors([]));
    }

    /** OrderPlacementController::placeRepeatOrder's validator, copied literally from before the move (limit 365 inlined). */
    private function inlineRepeatScheduleErrors(array $input): array
    {
        $validator = Validator::make($input, [
            'repeat_type' => 'required|in:weekly,monthly,custom',
            'dates' => 'required|array|min:1|max:365',
            'dates.*' => 'required|date|after:now',
            'payment_method' => 'required|in:cash_on_delivery',
            'cart' => 'required',
        ], [
            'repeat_type.required' => translate('Select weekly, monthly or custom repeat'),
            'repeat_type.in' => translate('Select weekly, monthly or custom repeat'),
            'dates.required' => translate('Select at least one date for the repeat order'),
            'dates.array' => translate('Select at least one date for the repeat order'),
            'dates.min' => translate('Select at least one date for the repeat order'),
            'dates.max' => translate('You can schedule up to :max dates', ['max' => 365]),
            'dates.*.required' => translate('Enter a valid date and time for the repeat order'),
            'dates.*.date' => translate('Enter a valid date and time for the repeat order'),
            'dates.*.after' => translate('Repeat order date and time must be in the future'),
            'payment_method.required' => translate('Select a payment method'),
            'payment_method.in' => translate('Repeat order is available only with cash on delivery'),
            'cart.required' => translate('Your cart is empty'),
        ]);

        return $validator->fails() ? app(\App\Services\System\ValidationErrorService::class)->format($validator) : [];
    }

    public function test_the_vendor_app_store_form_check_matches_the_inline_validator_it_replaced(): void
    {
        $store = Store::withoutGlobalScopes()->orderBy('id')->first();
        $inputs = [
            'empty' => [],
            'name only' => ['name' => ['Shop'], 'lang' => ['default']],
            'junk' => ['name' => [''], 'address' => [''], 'lang' => ['default'], 'zone_id' => 'x', 'module_id' => 'y', 'email' => 'nope', 'phone' => '1'],
        ];

        foreach (['en', 'bn'] as $locale) {
            app()->setLocale($locale);

            foreach ($inputs as $name => $input) {
                foreach ([null, $store?->id] as $storeId) {
                    $validator = Validator::make($input, BusinessStoreRequest::rules($storeId), BusinessStoreRequest::messages());
                    $old = $validator->fails() ? app(ValidationErrorService::class)->format($validator) : [];

                    $this->assertSame($old, BusinessStoreRequest::errors($input, $storeId), "$locale / $name / store ".json_encode($storeId));
                    $this->assertNotSame([], $old, "$name must still fail");
                }
            }
        }
    }

    private function resolveWishlistRequest(array $body): WishlistToggleRequest
    {
        $base = Request::create('/wishlist/toggle', 'POST', $body, [], [], ['HTTP_REFERER' => 'http://localhost/wishlist']);
        $this->app->instance('request', $base);
        $this->app['url']->setRequest($base);
        $request = WishlistToggleRequest::createFromBase($base);
        $request->setContainer($this->app)->setRedirector($this->app->make('redirect'));
        $request->validateResolved();

        return $request;
    }
}
