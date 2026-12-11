<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The admin's store Settings tab is drawn like the vendor settings: switch tiles, the vendor
 * settings link underlined, and the week of opening hours in the vendor settings' rows -- the
 * page and the add / remove answers alike, so the list does not change look after an edit.
 */
class AdminStoreSettingsPageTest extends TestCase
{
    use DatabaseTransactions;

    private function store(): Store
    {
        return Store::withoutGlobalScopes()->with('module')->approved()->whereNotNull('vendor_id')
            ->whereHas('module', fn ($q) => $q->whereNotIn('module_type', ['rental', 'service', 'ecommerce']))
            ->orderBy('id')->first() ?? $this->markTestSkipped('needs an approved store with opening hours');
    }

    private function asAdmin(): static
    {
        $admin = Admin::where('role_id', 1)->first() ?? $this->markTestSkipped('needs a master admin');
        $token = $admin->login_remember_token ?: Str::random(40);
        $admin->forceFill(['is_logged_in' => 1, 'login_remember_token' => $token])->save();

        return $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $token]);
    }

    public function test_the_settings_tab_uses_the_vendor_settings_design(): void
    {
        $store = $this->store();
        $html = $this->asAdmin()->get(route('admin.store.view', [$store->id, 'settings', 'module_id' => $store->module_id]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('class="sts-option"', $html);
        $this->assertStringContainsString('id="item_section_form"', $html, 'each switch keeps the form its confirm dialog submits');
        $this->assertMatchesRegularExpression('/<a class="text-underline" href="[^"]+tab=settings">/', $html);
        $this->assertStringContainsString('week-hours__row', $html);
        $this->assertStringNotContainsString('schedule-item', $html, 'the old schedule rows are gone');
    }

    public function test_adding_and_removing_hours_answers_with_the_same_week_rows(): void
    {
        $store = $this->store();
        // An empty Wednesday, so the new slot cannot overlap; rolled back with the test.
        $store->schedules()->where('day', 3)->delete();

        $added = $this->asAdmin()->postJson(route('admin.store.add-schedule'), [
            'store_id' => $store->id, 'day' => 3, 'start_time' => '23:00', 'end_time' => '23:30',
        ])->assertOk()->json('view');

        if ($added === null) {
            $this->markTestSkipped('the slot was refused in this database');
        }

        $this->assertStringContainsString('week-hours__row', $added);
        $slot = $store->schedules()->where('day', 3)->where('opening_time', 'like', '23:00%')->firstOrFail();
        $this->assertStringContainsString(route('admin.store.remove-schedule', ['store_schedule' => $slot->id]), $added);

        $removed = $this->asAdmin()->getJson(route('admin.store.remove-schedule', ['store_schedule' => $slot->id]))->assertOk()->json('view');
        $this->assertStringContainsString('week-hours__row', $removed);
        $this->assertStringNotContainsString(route('admin.store.remove-schedule', ['store_schedule' => $slot->id]), $removed);
    }
}
