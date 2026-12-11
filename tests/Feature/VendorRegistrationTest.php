<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\PhoneVerification;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\Zone;
use App\Services\Vendor\VendorRegistrationOtpService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Tests\TestCase;

/**
 * Sign-up creates a vendor ACCOUNT only (multi-store plan, decision #1) — web and app alike. The
 * account waits for the admin and has no store until the vendor adds one.
 */
class VendorRegistrationTest extends TestCase
{
    use DatabaseTransactions;

    private Zone $zone;

    private array $point;

    protected function setUp(): void
    {
        parent::setUp();

        $store = Store::withoutGlobalScopes()->whereNotNull('zone_id')->whereNotNull('latitude')->first();
        $zone = $store ? Zone::find($store->zone_id) : null;

        if (! $zone) {
            $this->markTestSkipped('dataset needs a store inside a zone');
        }

        $this->zone = $zone;
        // A store's own pin is known to sit inside its zone.
        $this->point = ['latitude' => $store->latitude, 'longitude' => $store->longitude];

        DB::table('business_settings')->updateOrInsert(['key' => 'toggle_store_registration'], ['value' => '1']);
        Helpers::clearBusinessSettingsCache();
        Http::fake(['www.google.com/recaptcha/*' => Http::response(['success' => true])]);
        // The form now requires a photo, so every sign-up here writes one. Faked so the suite
        // does not leave files behind on the real disk.
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    public function test_the_web_form_renders_without_store_fields(): void
    {
        $html = $this->get(route('restaurant.create'))->assertOk()->getContent();

        $this->assertStringContainsString('name="name"', $html);
        $this->assertStringContainsString('name="confirm_password"', $html);
        $this->assertStringNotContainsString('name="module_id"', $html);
        $this->assertStringNotContainsString('name="logo"', $html);
    }

    /**
     * The form the sign-up posts, minus the one-time code.
     *
     * A fresh fake photo each call: an UploadedFile is consumed by the request it is sent
     * with, so sharing one between the OTP step and the submit would send an empty file the
     * second time.
     */
    /**
     * The address a vendor types is the address they sign in with, so it is stored lower-cased
     * (F-11). A duplicate typed in another case was always caught, by MySQL's collation -- this is
     * about what gets written, which was whatever came off the form.
     */
    public function test_a_mixed_case_email_is_stored_lower_cased(): void
    {
        $typed = 'SignUp-'.Str::random(6).'@Example.Test';
        $phone = $this->phone();

        $this->withSession(['six_captcha' => 'abcde'])
            ->post(route('restaurant.otp.send'), $this->formPayload($typed, $phone))
            ->assertOk();

        $code = PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->value('token');

        $this->withSession(['six_captcha' => 'abcde'])
            ->post(route('restaurant.store'), ['otp' => $code] + $this->formPayload($typed, $phone))
            ->assertRedirect(route('home'));

        $stored = DB::table('vendors')->where('phone', $phone)->value('email');

        $this->assertNotSame($typed, mb_strtolower($typed), 'the probe address has to be mixed case');
        $this->assertSame(mb_strtolower($typed), $stored);
    }

    /**
     * '12345' and '@@@###' were accepted as an owner's name (F-10). The rule asks for a letter
     * rather than a character class, so a name in any script still passes.
     */
    public function test_a_name_without_letters_is_refused(): void
    {
        $expected = translate('messages.The owner name must include letters');

        foreach (['12345', '@@@###'] as $notAName) {
            $this->withSession(['six_captcha' => 'abcde'])
                ->postJson(route('restaurant.otp.send'), ['name' => $notAName] + $this->formPayload('n-'.Str::random(6).'@example.test', $this->phone()))
                ->assertStatus(422)
                ->assertJsonPath('errors.name.0', $expected);
        }

        $this->withSession(['six_captcha' => 'abcde'])
            ->postJson(route('restaurant.otp.send'), ['name' => 'আব্দুল করিম'] + $this->formPayload('n-'.Str::random(6).'@example.test', $this->phone()))
            ->assertOk();
    }

    /**
     * One sentence when registration is closed, wherever it is refused (F-07). The web said "No
     * data found" and the app "Store self registration disabled", so the two surfaces disagreed
     * about why. The web keeps its own shape -- a message and a redirect rather than the app's 403,
     * which for a browser beats a 404 -- but the words now match.
     */
    public function test_registration_closed_is_refused_in_the_same_words_on_both_surfaces(): void
    {
        $expected = translate('messages.Store self registration disabled');

        DB::table('business_settings')->updateOrInsert(['key' => 'toggle_store_registration'], ['value' => '0']);
        Helpers::clearBusinessSettingsCache();

        $this->get(route('restaurant.create'))->assertRedirect();
        $this->assertStringContainsString(
            $expected,
            implode(' ', collect((array) session('toastr::messages'))->pluck('message')->all()),
            'the web form has to say what the app says'
        );

        $this->withSession(['six_captcha' => 'abcde'])
            ->postJson(route('restaurant.otp.send'), $this->formPayload('closed-'.Str::random(6).'@example.test', $this->phone()))
            ->assertStatus(403)
            ->assertJsonPath('message', $expected);

        $app = $this->postApi('/api/v1/auth/vendor/register/send-otp', $this->appPayload('closed-app-'.Str::random(6).'@example.test', $this->phone()));
        $app->assertStatus(403);
        $this->assertStringContainsString($expected, $app->getContent());
    }

    /**
     * F-06: six of these fields carry old(), so the browser's own reset put the last rejected
     * submission BACK rather than clearing, and it could not touch the map pin, the photo preview,
     * the zone's select2 or a stale OTP. It also left the submit button enabled, because unticking
     * the terms box by reset fires no change event.
     *
     * No JavaScript runner in this repo, so this proves the handler is present, wired to each thing
     * it must clear, and that the helper it calls exists -- a missing helper being a runtime
     * TypeError no PHP test would catch. Whether the pin leaves the map needs a browser.
     */
    public function test_the_form_carries_a_reset_handler_for_what_the_browser_cannot_clear(): void
    {
        $html = $this->get(route('restaurant.create'))->assertOk()->getContent();

        $this->assertStringContainsString("addEventListener('reset'", $html, 'the reset handler has to be wired');

        foreach ([
            'clearMapSelection()',
            "#choice_zones').val(null)",
            'vendorImagePreview',
            'vendorOtp',
            "getElementById('signInBtn').disabled = true",
            "setProperty('display', 'none', 'important')",
        ] as $needle) {
            $this->assertStringContainsString($needle, $html, 'reset must deal with: '.$needle);
        }

        $this->assertStringContainsString(
            'function clearMapSelection()',
            file_get_contents(public_path('assets/admin/js/view-pages/map-functionality.js')),
            'the handler calls a helper that has to exist in the shared map script'
        );
    }

    /**
     * F-05, the half that can be proved here: a field the server rejects shows its message beside
     * that field. The regex matters -- it asserts the message is inside the element the panel's own
     * validator manages, where a plain assertSee would be satisfied by the toast this replaced.
     */
    public function test_a_rejected_field_shows_its_message_beside_the_field(): void
    {
        $payload = $this->formPayload('inline-'.Str::random(6).'@example.test', $this->phone());
        unset($payload['name']);

        $this->withSession(['six_captcha' => 'abcde'])
            ->post(route('restaurant.store'), $payload)
            ->assertSessionHasErrors('name');

        $html = $this->get(route('restaurant.create'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/class="form-validation-error[^"]*" data-for="name">\s*'.preg_quote(translate('messages.Owner full name is required'), '/').'/',
            $html,
            'the message has to render inside the name field\'s own error element'
        );
    }

    /**
     * The client-side half is the panel's own validator, not anything written for this page. It
     * attaches to `.validate-form`, sets `novalidate` so the browser stops blocking the submit
     * event, and puts its message in the field's `.error-wrapper`. What is asserted is that the
     * page is set up the way that validator needs -- which is exactly what was missing: the form
     * carried `.validate-form` for a long time with nothing on the page driving it.
     */
    public function test_the_form_is_wired_for_the_panel_validator(): void
    {
        $html = $this->get(route('restaurant.create'))->assertOk()->getContent();

        $this->assertStringContainsString('form-validation.js', $html, 'the validator has to be loaded on this layout');
        $this->assertStringContainsString('class="validate-form"', $html, 'the validator attaches to .validate-form');
        $this->assertSame(9, substr_count($html, 'error-wrapper'), 'every field the server can reject needs a wrapper');
        $this->assertStringNotContainsString('form.reportValidity()', $html, 'the native one-bubble path should be gone');
    }

    private function formPayload(string $email, string $phone): array
    {
        return [
            'name' => 'John Doe',
            'phone' => $phone,
            'zone_id' => $this->zone->id,
            'address' => 'New Eliphant road, Dhaka',
            'email' => $email,
            'password' => 'Secret#12345',
            'confirm_password' => 'Secret#12345',
            'image' => UploadedFile::fake()->image('owner.png', 200, 200),
            'custome_recaptcha' => 'abcde',
            // reCAPTCHA is on in this dataset, and setUp() fakes Google's answer.
            'g-recaptcha-response' => 'token',
        ] + $this->point;
    }

    private function phone(): string
    {
        return '+8801'.random_int(100000000, 999999999);
    }

    public function test_web_sign_up_creates_a_pending_vendor_and_no_store(): void
    {
        $email = 'signup-'.Str::random(6).'@example.test';
        $phone = $this->phone();

        // Step one: the form is checked and a code goes out.
        $this->withSession(['six_captcha' => 'abcde'])
            ->post(route('restaurant.otp.send'), $this->formPayload($email, $phone))
            ->assertOk()
            ->assertJsonPath('sent', true);

        $code = PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->value('token');
        $this->assertNotNull($code, 'the OTP step must leave a code to check against');

        // Step two: the code comes back and the account is made.
        $this->withSession(['six_captcha' => 'abcde'])
            ->post(route('restaurant.store'), ['otp' => $code] + $this->formPayload($email, $phone))
            ->assertRedirect(route('home'))
            ->assertSessionHas('registration_success');

        $vendor = Vendor::where('email', $email)->firstOrFail();
        $this->assertTrue($vendor->isPendingApproval());
        $this->assertSame(0, (int) $vendor->status);
        $this->assertSame((int) $this->zone->id, (int) $vendor->zone_id);
        $this->assertSame(0, Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)->count());

        // Spent, so the same code cannot make a second account.
        $this->assertFalse(PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->exists());
    }

    public function test_sign_up_without_a_code_creates_nothing(): void
    {
        $email = 'nootp-'.Str::random(6).'@example.test';

        $this->withSession(['six_captcha' => 'abcde'])
            ->post(route('restaurant.store'), $this->formPayload($email, $this->phone()))
            ->assertRedirect();

        $this->assertNull(Vendor::where('email', $email)->first());
    }

    public function test_sign_up_with_the_wrong_code_creates_nothing(): void
    {
        $email = 'badotp-'.Str::random(6).'@example.test';
        $phone = $this->phone();

        $this->withSession(['six_captcha' => 'abcde'])
            ->post(route('restaurant.otp.send'), $this->formPayload($email, $phone))->assertOk();

        $wrong = PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->value('token') === '0000' ? '1111' : '0000';

        $this->withSession(['six_captcha' => 'abcde'])
            ->post(route('restaurant.store'), ['otp' => $wrong] + $this->formPayload($email, $phone))
            ->assertRedirect();

        $this->assertNull(Vendor::where('email', $email)->first());
    }

    public function test_the_code_step_reports_form_errors_before_sending_anything(): void
    {
        $taken = Vendor::query()->whereNotNull('email')->value('email');

        if (! $taken) {
            $this->markTestSkipped('dataset needs an existing vendor');
        }

        $phone = $this->phone();

        $this->withSession(['six_captcha' => 'abcde'])
            ->postJson(route('restaurant.otp.send'), $this->formPayload($taken, $phone))
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->assertFalse(
            PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->exists(),
            'a form that cannot be submitted must not cost an SMS'
        );
    }

    public function test_the_checked_code_is_not_spent_by_the_check(): void
    {
        $phone = $this->phone();
        $otp = app(VendorRegistrationOtpService::class);
        $otp->send($phone);
        $code = PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->value('token');

        $this->post(route('restaurant.otp.check'), ['phone' => $phone, 'otp' => $code])
            ->assertOk()
            ->assertJsonPath('verified', true);

        $this->assertTrue(
            PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->exists(),
            'the modal only asks; the submit is what spends the code'
        );

        $this->post(route('restaurant.otp.check'), ['phone' => $phone, 'otp' => '9999'])
            ->assertStatus(422)
            ->assertJsonPath('verified', false);
    }

    /**
     * A code that has outlived its window is refused even though it is the right one, and the
     * modal's own check says so too, so the vendor finds out before submitting.
     */
    public function test_an_expired_code_creates_nothing(): void
    {
        $email = 'expired-'.Str::random(6).'@example.test';
        $phone = $this->phone();

        $this->withSession(['six_captcha' => 'abcde'])
            ->post(route('restaurant.otp.send'), $this->formPayload($email, $phone))->assertOk();

        $code = PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->value('token');
        $this->assertNotNull($code);

        // Ageing `created_at` is the same as waiting: it is what the expiry reads, and send() is
        // the only thing that writes it.
        PhoneVerification::withoutGlobalScopes()->where('phone', $phone)
            ->update(['created_at' => now()->subMinutes(5)]);

        $this->withSession(['six_captcha' => 'abcde'])
            ->post(route('restaurant.store'), ['otp' => $code] + $this->formPayload($email, $phone))
            ->assertRedirect();

        $this->assertNull(Vendor::where('email', $email)->first());

        $this->post(route('restaurant.otp.check'), ['phone' => $phone, 'otp' => $code])
            ->assertStatus(422)
            ->assertJsonPath('verified', false);
    }

    /**
     * The service's own interval is per phone, and nothing stops one caller cycling through
     * numbers — so the route carries the per-caller limit. Every number here is a new one, which
     * is why the interval cannot be what refuses the last request.
     */
    public function test_the_code_step_is_rate_limited_per_caller(): void
    {
        $email = 'flood-'.Str::random(6).'@example.test';

        for ($i = 0; $i < 5; $i++) {
            $this->withSession(['six_captcha' => 'abcde'])
                ->post(route('restaurant.otp.send'), $this->formPayload($email, $this->phone()))
                ->assertOk();
        }

        $blocked = $this->phone();

        $this->withSession(['six_captcha' => 'abcde'])
            ->postJson(route('restaurant.otp.send'), $this->formPayload($email, $blocked))
            ->assertStatus(429);

        // Refused by the middleware, so the controller never ran and no code was issued — which
        // also tells this apart from the service's own 429 for asking again too soon.
        $this->assertFalse(
            PhoneVerification::withoutGlobalScopes()->where('phone', $blocked)->exists(),
            'a throttled request must not cost an SMS'
        );
    }

    public function test_the_owner_photo_is_stored_on_the_vendor(): void
    {
        $email = 'photo-'.Str::random(6).'@example.test';
        $phone = $this->phone();

        $this->withSession(['six_captcha' => 'abcde'])
            ->post(route('restaurant.otp.send'), $this->formPayload($email, $phone))->assertOk();

        $code = PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->value('token');

        $this->withSession(['six_captcha' => 'abcde'])
            ->post(route('restaurant.store'), ['otp' => $code] + $this->formPayload($email, $phone))
            ->assertRedirect(route('home'));

        $vendor = Vendor::where('email', $email)->firstOrFail();
        $this->assertNotNull($vendor->image, 'the uploaded photo must land on the vendor row');
    }

    public function test_the_photo_is_required(): void
    {
        $email = 'nophoto-'.Str::random(6).'@example.test';
        $phone = $this->phone();

        $payload = $this->formPayload($email, $phone);
        unset($payload['image']);

        $this->withSession(['six_captcha' => 'abcde'])
            ->postJson(route('restaurant.otp.send'), $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('image');

        $this->assertFalse(PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->exists());
        $this->assertNull(Vendor::where('email', $email)->first());
    }

    /**
     * The app's form, minus the code. A fresh fake photo each call for the same reason as the
     * web payload: an UploadedFile is spent by the request it rides on.
     */
    private function appPayload(string $email, string $phone): array
    {
        return [
            'name' => 'Jane Roe',
            'phone' => $phone,
            'zone_id' => $this->zone->id,
            'address' => 'Gulshan 2',
            'email' => $email,
            'password' => 'Secret#12345',
            'image' => UploadedFile::fake()->image('owner.png', 200, 200),
        ] + $this->point;
    }

    /** The API answers JSON for a multipart post only when asked to. */
    private function postApi(string $url, array $payload)
    {
        return $this->post($url, $payload, ['Accept' => 'application/json']);
    }

    /**
     * One sentence for a pin outside the chosen zone, wherever it is decided. There used to be
     * five — "Coordinates out of zone", "Out of coverage", "Please place the marker inside the
     * available zones.", and the admin form's own — which made the same refusal look like four
     * different problems.
     */
    public function test_a_pin_outside_the_zone_is_refused_in_the_same_words_on_both_surfaces(): void
    {
        $expected = translate('messages.Please select a location within the selected zone.');
        // Not 0,0 — zone 1 on this dataset is a polygon wide enough to contain it.
        $outside = ['latitude' => '89.0', 'longitude' => '179.0'];
        $this->assertSame(
            0,
            Zone::query()->whereContains('coordinates', new Point(89.0, 179.0, POINT_SRID))->count(),
            'the probe point has to be outside every zone for this case to mean anything'
        );

        $this->withSession(['six_captcha' => 'abcde'])
            ->postJson(route('restaurant.otp.send'), $outside + $this->formPayload('zone-'.Str::random(6).'@example.test', $this->phone()))
            ->assertStatus(422)
            ->assertJsonPath('errors.latitude.0', $expected);

        $this->postApi('/api/v1/auth/vendor/register/send-otp', $outside + $this->appPayload('zone-app-'.Str::random(6).'@example.test', $this->phone()))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.message', $expected);
    }

    /** A taken email or phone says which one, rather than Laravel's "has already been taken." */
    public function test_a_taken_email_or_phone_says_which_one(): void
    {
        $taken = Vendor::query()->whereNotNull('email')->whereNotNull('phone')->first();

        if (! $taken) {
            $this->markTestSkipped('dataset needs an existing vendor');
        }

        $this->withSession(['six_captcha' => 'abcde'])
            ->postJson(route('restaurant.otp.send'), $this->formPayload($taken->email, $this->phone()))
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', translate('messages.This email is already registered'));

        $this->withSession(['six_captcha' => 'abcde'])
            ->postJson(route('restaurant.otp.send'), $this->formPayload('free-'.Str::random(6).'@example.test', $taken->phone))
            ->assertStatus(422)
            ->assertJsonPath('errors.phone.0', translate('messages.This phone number is already registered'));
    }

    /**
     * The field is labelled "Profile image", so the refusal names it. ImageFile is implicit and
     * answers a blank value itself, so a `required` entry in messages() could never do this — the
     * message is handed to the rule instead.
     */
    public function test_a_missing_photo_is_refused_by_name(): void
    {
        $payload = $this->appPayload('photo-'.Str::random(6).'@example.test', $this->phone());
        unset($payload['image']);

        $this->postApi('/api/v1/auth/vendor/register/send-otp', $payload)
            ->assertStatus(422)
            ->assertJsonPath('errors.0.message', translate('messages.Profile image is required'));
    }

    public function test_app_sign_up_creates_a_pending_vendor_and_no_store(): void
    {
        $email = 'app-signup-'.Str::random(6).'@example.test';
        $phone = $this->phone();

        $this->postApi('/api/v1/auth/vendor/register/send-otp', $this->appPayload($email, $phone))->assertOk();

        $code = PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->value('token');
        $this->assertNotNull($code, 'the app OTP step must leave a code to check against');

        $this->postApi('/api/v1/auth/vendor/register', ['otp' => $code] + $this->appPayload($email, $phone))
            ->assertOk()
            ->assertJsonPath('content.vendor_id', fn ($id) => (bool) $id);

        $vendor = Vendor::where('email', $email)->firstOrFail();
        $this->assertSame(['Jane', 'Roe'], [$vendor->f_name, $vendor->l_name]);
        $this->assertTrue($vendor->isPendingApproval());
        $this->assertNotNull($vendor->image, 'the app sends a profile photo too');
        $this->assertSame(0, Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)->count());

        // Spent, so the same code cannot register a second account.
        $this->assertFalse(PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->exists());
    }

    public function test_app_sign_up_without_a_code_creates_nothing(): void
    {
        $email = 'app-nootp-'.Str::random(6).'@example.test';

        $this->postApi('/api/v1/auth/vendor/register', $this->appPayload($email, $this->phone()))
            ->assertStatus(422);

        $this->assertNull(Vendor::where('email', $email)->first());
    }

    public function test_app_sign_up_with_the_wrong_code_creates_nothing(): void
    {
        $email = 'app-badotp-'.Str::random(6).'@example.test';
        $phone = $this->phone();

        $this->postApi('/api/v1/auth/vendor/register/send-otp', $this->appPayload($email, $phone))->assertOk();

        $issued = PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->value('token');
        $wrong = $issued === '000000' ? '111111' : '000000';

        $this->postApi('/api/v1/auth/vendor/register', ['otp' => $wrong] + $this->appPayload($email, $phone))
            ->assertStatus(403);

        $this->assertNull(Vendor::where('email', $email)->first());
    }

    public function test_the_app_code_step_reports_form_errors_before_sending_anything(): void
    {
        $taken = Vendor::query()->whereNotNull('email')->value('email');

        if (! $taken) {
            $this->markTestSkipped('dataset needs an existing vendor');
        }

        $phone = $this->phone();

        $this->postApi('/api/v1/auth/vendor/register/send-otp', $this->appPayload($taken, $phone))
            ->assertStatus(422);

        $this->assertFalse(
            PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->exists(),
            'a form that cannot be submitted must not cost an SMS'
        );
    }

    public function test_the_app_requires_a_profile_photo(): void
    {
        $email = 'app-nophoto-'.Str::random(6).'@example.test';
        $phone = $this->phone();

        $payload = $this->appPayload($email, $phone);
        unset($payload['image']);

        $this->postApi('/api/v1/auth/vendor/register/send-otp', $payload)->assertStatus(422);

        $this->assertFalse(PhoneVerification::withoutGlobalScopes()->where('phone', $phone)->exists());
        $this->assertNull(Vendor::where('email', $email)->first());
    }

    /**
     * 1.4 – 1.6: password reset for a vendor who has no store.
     *
     * Everything else about a vendor hangs off a store; this does not, and sign-up now leaves a
     * vendor in exactly that position for as long as the admin takes to approve them. Checked
     * end to end rather than read, because "it looks store-free" is how store-shaped bugs hide.
     */
    public function test_a_vendor_with_no_store_can_reset_their_password(): void
    {
        $email = 'noscore-'.Str::random(6).'@example.test';
        $vendor = Vendor::forceCreate([
            'f_name' => 'Storeless', 'email' => $email, 'phone' => $this->phone(),
            'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1,
        ]);

        $this->assertSame(0, Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)->count());

        $this->postJson('/api/v1/auth/vendor/forgot-password', ['email' => $email])->assertOk();

        $token = DB::table('password_resets')->where('email', $email)->value('token');
        $this->assertNotNull($token, 'the reset token must be issued without a store');

        $this->postJson('/api/v1/auth/vendor/verify-token', ['email' => $email, 'reset_token' => $token])
            ->assertOk();

        $this->putJson('/api/v1/auth/vendor/reset-password', [
            'email' => $email, 'reset_token' => $token,
            'password' => 'NewSecret#123', 'confirm_password' => 'NewSecret#123',
        ])->assertOk();

        $this->postJson('/api/v1/auth/vendor/login', [
            'email' => $email, 'password' => 'NewSecret#123', 'vendor_type' => 'owner',
        ])->assertOk()->assertJsonPath('content.level', 'business');
    }

    public function test_a_pending_vendor_cannot_sign_in_yet(): void
    {
        $email = 'pending-'.Str::random(6).'@example.test';
        Vendor::forceCreate([
            'f_name' => 'Pending', 'email' => $email, 'phone' => '+8801'.random_int(100000000, 999999999),
            'password' => bcrypt('Secret#12345'), 'approval_status' => Vendor::APPROVAL_PENDING, 'status' => 0,
        ]);

        $this->postJson('/api/v1/auth/vendor/login', ['email' => $email, 'password' => 'Secret#12345', 'vendor_type' => 'owner'])
            ->assertStatus(403);
    }
}
