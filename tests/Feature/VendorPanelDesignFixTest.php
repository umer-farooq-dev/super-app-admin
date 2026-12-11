<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreSubscription;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * Layout/design fixes from the 2026-11-19 vendor panel audit (F-06..F-12) that have logic or
 * files behind them. The pure CSS ones (F-06, F-07) were checked in the browser.
 */
class VendorPanelDesignFixTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    /**
     * The page-load chat poll (layouts/vendor/app.blade.php, under `@if($showChatPoll)`): the only
     * conversationList() call followed straight by the `conversation` URL check. The other call is
     * inside the push handler and runs only when a chat message arrives.
     */
    private const PAGE_LOAD_CHAT_POLL = "/conversationList\\(\\);\\s*if \\(getUrlParameter\\('conversation'\\)\\)/";

    /** F-09 / F-11: the same two gates vendor.message.list has. */
    public function test_can_open_chat_follows_approval_and_the_plan(): void
    {
        $store = (new Store)->forceFill(['approval_status' => Store::APPROVAL_APPROVED, 'store_business_model' => 'commission']);
        $this->assertTrue($store->canOpenChat());

        $store->approval_status = Store::APPROVAL_PENDING;
        $this->assertFalse($store->canOpenChat(), 'a store under review is refused by VendorMiddleware');

        $store->approval_status = Store::APPROVAL_APPROVED;
        $store->store_business_model = 'subscription';
        $store->setRelation('store_sub', (new StoreSubscription)->forceFill(['chat' => 0]));
        $this->assertFalse($store->canOpenChat(), 'a plan without chat is refused by the Subscription middleware');

        $store->setRelation('store_sub', (new StoreSubscription)->forceFill(['chat' => 1]));
        $this->assertTrue($store->canOpenChat());

        $store->store_business_model = 'unsubscribed';
        $this->assertFalse($store->canOpenChat());
    }

    /** F-09 / F-11 / F-12 on a real page: a pending store gets no chat link, no chat poll, and an honest banner. */
    public function test_a_pending_store_dashboard_has_no_chat_and_says_under_review(): void
    {
        $template = $this->storeTemplateOrSkip('grocery');
        $vendor = $this->makeVendor($template->zone_id);
        $pending = $this->copyStoreTo($vendor, $template, ['approval_status' => Store::APPROVAL_PENDING, 'status' => 0]);

        $html = $this->asVendor($vendor, $pending)->get('/vendor-panel')->assertOk()->getContent();

        $this->assertStringContainsString(translate('Welcome! Your store is under review.'), $html);
        $this->assertStringNotContainsString(translate('Welcome! Your store is active now.'), $html);
        $this->assertStringNotContainsString('data-id="ce-chat"', $html);
        $this->assertDoesNotMatchRegularExpression(self::PAGE_LOAD_CHAT_POLL, $html, 'the chat poll must not run for a store under review');
    }

    public function test_an_approved_commission_store_keeps_chat_and_the_active_banner(): void
    {
        $template = $this->storeTemplateOrSkip('grocery');
        $vendor = $this->makeVendor($template->zone_id);
        $store = $this->copyStoreTo($vendor, $template);

        $html = $this->asVendor($vendor, $store)->get('/vendor-panel')->assertOk()->getContent();

        $this->assertStringContainsString(translate('Welcome! Your store is active now.'), $html);
        $this->assertStringContainsString('data-id="ce-chat"', $html);
        $this->assertMatchesRegularExpression(self::PAGE_LOAD_CHAT_POLL, $html);
    }

    /** F-08 / F-10: the files the browser asked for now exist. */
    public function test_the_missing_editor_and_report_assets_exist(): void
    {
        foreach ([
            'assets/admin/ckeditor/config.js',
            'assets/admin/ckeditor/contents.css',
            'assets/admin/ckeditor/plugins/dialog/styles/dialog.css',
        ] as $path) {
            $this->assertFileExists(public_path($path));
        }

        $vendorCss = base_path('Modules/Service/public/assets/css/vendor/service-earning-report.css');
        preg_match('/@import url\("([^"]+)"\)/', file_get_contents($vendorCss), $m);
        $this->assertFileExists(dirname($vendorCss).'/'.$m[1]);
    }
}
