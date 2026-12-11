<?php

namespace Tests\Unit;

use Modules\AI\app\Agents\AiResponseContext;
use Modules\AI\app\Agents\PlatformAssistantAgent;
use Modules\AI\app\Agents\Tools\AddToCartTool;
use Modules\AI\app\Agents\Tools\GetAvailableLanguagesTool;
use Modules\AI\app\Agents\Tools\GetBestDealsTool;
use Modules\AI\app\Agents\Tools\GetBogoOfferDetailsTool;
use Modules\AI\app\Agents\Tools\GetBogoOffersTool;
use Modules\AI\app\Agents\Tools\GetBundlesTool;
use Modules\AI\app\Agents\Tools\GetCartItemsTool;
use Modules\AI\app\Agents\Tools\GetCategoriesTool;
use Modules\AI\app\Agents\Tools\GetHappyHourTool;
use Modules\AI\app\Agents\Tools\GetPlatformInfoTool;
use Modules\AI\app\Agents\Tools\GetPlatformStatsTool;
use Modules\AI\app\Agents\Tools\GetPopularItemsTool;
use Modules\AI\app\Agents\Tools\GetStoreDetailsTool;
use Modules\AI\app\Agents\Tools\RemoveFromCartTool;
use Modules\AI\app\Agents\Tools\SearchProductsTool;
use Modules\AI\app\Agents\Tools\SearchStoresTool;
use Modules\AI\app\Agents\Tools\UpdateCartQuantityTool;
use Modules\AI\app\Agents\Tools\UpdateUserContextTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The assistant is only handed the item, cart and promotion tools where the module type has a
 * per-item catalogue and runs promotions — read from config/module.php, never a hand-kept list.
 */
class AiAssistantToolGatingTest extends TestCase
{
    private const PROMOTION_TOOLS = [GetBogoOffersTool::class, GetBogoOfferDetailsTool::class, GetBundlesTool::class, GetHappyHourTool::class];

    private const CATALOG_TOOLS = [
        SearchProductsTool::class, GetPopularItemsTool::class, GetBestDealsTool::class,
        AddToCartTool::class, GetCartItemsTool::class, RemoveFromCartTool::class, UpdateCartQuantityTool::class,
    ];

    public static function catalogTypes(): array
    {
        return [['grocery'], ['food'], ['pharmacy'], ['ecommerce']];
    }

    public static function nonCatalogTypes(): array
    {
        return [['parcel'], ['rental'], ['service'], ['ride-share'], ['no-such-type']];
    }

    #[DataProvider('catalogTypes')]
    public function test_catalog_types_get_the_item_cart_and_promotion_tools(string $type): void
    {
        $tools = $this->toolClasses($type);

        foreach (array_merge(self::PROMOTION_TOOLS, self::CATALOG_TOOLS) as $class) {
            $this->assertContains($class, $tools, "{$type} is missing ".class_basename($class));
        }
    }

    #[DataProvider('nonCatalogTypes')]
    public function test_other_types_get_none_of_them(string $type): void
    {
        $tools = $this->toolClasses($type);

        foreach (array_merge(self::PROMOTION_TOOLS, self::CATALOG_TOOLS) as $class) {
            $this->assertNotContains($class, $tools, "{$type} was given ".class_basename($class));
        }

        // The tools every module keeps are still there.
        $this->assertContains(SearchStoresTool::class, $tools);
    }

    /** A chat with no module chosen keeps to the store and platform tools — no products, no cart. */
    public function test_the_general_mode_gets_only_the_platform_tools(): void
    {
        $this->assertSame([
            SearchStoresTool::class,
            GetStoreDetailsTool::class,
            GetPlatformInfoTool::class,
            GetPlatformStatsTool::class,
            GetAvailableLanguagesTool::class,
            GetCategoriesTool::class,
            UpdateUserContextTool::class,
        ], $this->toolClasses('general'));
    }

    public function test_the_flags_follow_the_module_config(): void
    {
        foreach (['grocery', 'food', 'pharmacy', 'ecommerce'] as $type) {
            $this->assertTrue((bool) config("module.{$type}.promotions"), "{$type} promotions flag");
            $this->assertTrue((bool) config("module.{$type}.item_catalog"), "{$type} item_catalog flag");
        }
    }

    private function toolClasses(string $type): array
    {
        $agent = new PlatformAssistantAgent(new AiResponseContext, moduleId: 1, zoneIds: [1], moduleType: $type);

        return array_map(fn ($tool) => $tool::class, [...$agent->tools()]);
    }
}
