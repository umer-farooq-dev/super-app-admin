<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Module;
use Tests\TestCase;

class CashbackAllCustomersPickerTest extends TestCase
{
    public function test_cashback_form_requests_the_all_customers_option(): void
    {
        $html = view('admin-views.promotions.cashback.partials._form', [
            'cashback' => null,
            'language' => [],
            'selected_customers' => [],
            'submitIcon' => 'tio-checkmark-circle-outlined',
            'submitLabel' => 'Submit',
        ])->render();

        $this->assertStringContainsString(
            route('admin.users.customer.select-list', ['all' => 1]),
            $html,
        );
    }

    public function test_customer_picker_returns_a_selectable_all_customers_option(): void
    {
        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        $response = $this->actingAs($admin, 'admin')->withSession([
            'current_module' => Module::query()->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ])->getJson(route('admin.users.customer.select-list', [
            'all' => 1,
            'q' => 'zzzznobodyhasthisname',
        ]));

        $response->assertOk()->assertExactJson([
            ['id' => 'all', 'text' => translate('All customers')],
        ]);
    }
}
