<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * A2: the SEO "Max snippet" / "Max video preview" value inputs have no label, so the shared
 * error toast named them by their placeholder ("0"). The vehicle form's meta script must hand
 * each value field its label, right after the field name, on the admin and vendor create pages.
 */
class RentalVehicleWizardSeoLabelTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        Storage::fake('public');
        app()->setLocale('en');

        $this->admin = Admin::forceCreate([
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'seo-admin-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1])->save();
        DB::table('stores')->where('id', $this->storeId)->update(['item_section' => 1]);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    /** Each value field's name is followed by its label in the page script. */
    private function assertValueFieldsAreNamed(string $html): void
    {
        foreach (['meta_max_snippet_value' => 'Max snippet', 'meta_max_video_preview_value' => 'Max video preview'] as $field => $label) {
            $this->assertSame($label, translate('messages.'.$label), 'the test assumes the English label');
            $this->assertMatchesRegularExpression(
                '/'.preg_quote($field, '/').'[\'"]\s*,\s*"'.preg_quote($label, '/').'"/',
                $html,
                "$field must be followed by its label \"$label\" in the meta script"
            );
        }
    }

    public function test_admin_create_names_the_seo_value_fields(): void
    {
        $html = $this->actingAs($this->admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $this->admin->login_remember_token,
            'local' => 'en',
        ])->get(route('admin.rental.provider.vehicle.create'))->assertOk()->getContent();

        $this->assertValueFieldsAreNamed($html);
    }

    public function test_vendor_create_names_the_seo_value_fields(): void
    {
        $html = $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            'vendor_store_id' => $this->storeId,
            'local' => 'en',
        ])->get(route('vendor.vehicle.create'))->assertOk()->getContent();

        $this->assertValueFieldsAreNamed($html);
    }
}
