<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * Service and rental sidebars: Reviews and Chat are their own "Customer engagement" section, as in
 * the other modules, not the tail of the Business section.
 */
class ProviderEngagementSectionTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    private Vendor $vendor;

    /** @var array<string, Store> */
    private array $stores = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Service') || ! addon_published_status('Rental')) {
            $this->markTestSkipped('needs the Service and Rental addons');
        }

        $this->vendor = $this->makeVendor($this->storeTemplateOrSkip('grocery')->zone_id);

        foreach (['service', 'rental'] as $type) {
            $this->stores[$type] = $this->copyStoreTo($this->vendor, $this->storeTemplateOrSkip($type), ['zone_id' => $this->vendor->zone_id]);
        }
    }

    /** The markup of one v2 panel, from its opening tag to the next panel. */
    private function panel(string $html, string $name): string
    {
        $this->assertSame(1, preg_match('/data-panel="'.$name.'"(.*?)(?=<div class="v2-panel-content" data-panel=|<\/aside>\s*<\/aside>)/s', $html, $m), "no {$name} panel");

        return $m[1];
    }

    public static function dashboards(): array
    {
        return [
            'service' => ['service', 'vendor.service.dashboard', 'sce-rev', 'sce-chat', 'business'],
            'rental' => ['rental', 'vendor.providerDashboard', 'rce-rev', 'rce-chat', 'settings'],
        ];
    }

    #[DataProvider('dashboards')]
    public function test_reviews_and_chat_have_their_own_section_not_the_business_one(string $kind, string $route, string $reviewId, string $chatId, string $businessPanel): void
    {
        $html = $this->asVendor($this->vendor, $this->stores[$kind])->get(route($route))->assertOk()->getContent();

        $engagement = $this->panel($html, 'engagement');
        $this->assertStringContainsString('data-id="'.$chatId.'"', $engagement, 'Chat sits in the engagement section');
        $this->assertStringContainsString('vendor-panel/message', $html);

        // The rail has a button for it...
        $this->assertStringContainsString('data-section="engagement"', $html);

        // ...and neither leaf is left in the Business section.
        $business = $this->panel($html, $businessPanel);
        $this->assertStringNotContainsString('vendor.message.list', $business);
        $this->assertStringNotContainsString(route('vendor.message.list'), $business);
        $this->assertStringNotContainsString($chatId, $business);
    }

    #[DataProvider('dashboards')]
    public function test_the_old_v1_sidebar_has_the_same_heading(string $kind, string $route): void
    {
        $html = $this->asVendor($this->vendor, $this->stores[$kind])->get(route($route))->assertOk()->getContent();

        $this->assertStringContainsString('nav-subtitle" title="Customer engagement"', preg_replace('/\s+/', ' ', str_replace("\n", ' ', $html)) ?: '', 'the v1 sidebar heads the pair with Customer engagement');
    }

    public function test_the_chat_page_highlights_the_engagement_section(): void
    {
        foreach (['service' => 'sce-chat', 'rental' => 'rce-chat'] as $kind => $chatId) {
            $html = $this->asVendor($this->vendor, $this->stores[$kind])->get(route('vendor.message.list'))->assertOk()->getContent();

            $this->assertMatchesRegularExpression('/<div id="v2-shell"[^>]*data-active-section="engagement"|data-active-section="engagement"/', $html, "{$kind}: chat opens on the engagement section");
        }
    }
}
