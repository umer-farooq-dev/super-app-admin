<?php

namespace Tests\Feature;

use App\Http\Controllers\HomeController;
use App\Models\AdminFeature;
use App\Models\AdminPromotionalBanner;
use App\Models\AdminSpecialCriteria;
use App\Models\AdminTestimonial;
use App\Models\BusinessSetting;
use App\Models\DataSetting;
use App\Models\DeliveryMan;
use App\Models\DeliverymanLoyaltyPointHistory;
use App\Models\DeliverymanReferralHistory;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\SubscriptionTransaction;
use App\Models\Zone;
use App\Services\DeliveryMan\DeliveryManService;
use App\Services\Marketing\AdminFeatureService;
use App\Services\Marketing\AdminPromotionalBannerService;
use App\Services\Marketing\AdminSpecialCriteriaService;
use App\Services\Marketing\AdminTestimonialService;
use App\Services\Order\OrderService;
use App\Services\Order\OrderTransactionService;
use App\Services\Payment\SubscriptionTransactionService;
use App\Services\System\DataSettingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Row 7: every model query that sat in HomeController now lives in a service. Each test runs the
 * literal old query beside the new call, and demands the same SQL (text and bindings, in order)
 * and the same rows. Read-only.
 */
class HomeControllerQueryMovesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-15 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{0: array, 1: mixed} the queries a call sent, and what it returned */
    private function captured(callable $call): array
    {
        // Once-per-process lookups (model boot, settings caches) would land in whichever call runs first.
        try {
            $call();
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = $call();
        $log = array_map(fn ($q) => [$q['query'], $q['bindings']], DB::getQueryLog());
        DB::disableQueryLog();

        return [$log, $result];
    }

    private function same(callable $old, callable $new, string $what): void
    {
        [$oldSql, $oldResult] = $this->captured($old);
        [$newSql, $newResult] = $this->captured($new);

        $this->assertNotEmpty($oldSql, $what);
        $this->assertSame($oldSql, $newSql, "$what: SQL differs");
        $this->assertSame(json_encode($oldResult), json_encode($newResult), "$what: rows differ");
    }

    public function test_landing_page_queries_match(): void
    {
        $this->same(
            fn () => DataSetting::with('translations', 'storage')->where('type', 'admin_landing_page')->get(),
            fn () => app(DataSettingService::class)->adminLandingRows(),
            'admin landing rows'
        );
        $this->same(fn () => AdminPromotionalBanner::withStorage()->where('status', 1)->get()->toArray(), fn () => app(AdminPromotionalBannerService::class)->activeForLanding()->toArray(), 'banners');
        $this->same(fn () => AdminFeature::withStorage()->where('status', 1)->get()->toArray(), fn () => app(AdminFeatureService::class)->activeForLanding()->toArray(), 'features');
        $this->same(fn () => AdminSpecialCriteria::withStorage()->where('status', 1)->get(), fn () => app(AdminSpecialCriteriaService::class)->activeForLanding(), 'criterias');
        $this->same(fn () => AdminTestimonial::withStorage()->where('status', 1)->get(), fn () => app(AdminTestimonialService::class)->activeForLanding(), 'testimonials');
    }

    /** The landing zones list: the old private zone_format() over its own query, against the shared zone method. */
    public function test_landing_zones_match_the_old_zone_format(): void
    {
        $old = function () {
            $storage = [];
            foreach (Zone::where('status', 1)->with('modules.storage')->get() as $item) {
                $storage[] = [
                    'id' => $item['id'],
                    'name' => $item['name'],
                    'display_name' => $item['display_name'] ? $item['display_name'] : $item['name'],
                    'modules' => $item->modules->pluck('module_name'),
                ];
            }

            return $storage;
        };
        $this->assertNotEmpty($old());
        $this->assertSame(json_encode($old()), json_encode(app(\App\Services\Zone\ZoneService::class)->getActiveWithModules()));
    }

    public function test_setting_lookups_match(): void
    {
        $keys = DataSetting::query()->limit(6)->pluck('key')->push('no-such-key')->all();
        foreach ($keys as $key) {
            $this->same(fn () => DataSetting::where(['key' => $key])->first(), fn () => app(DataSettingService::class)->firstByKey($key), "firstByKey $key");
            $this->assertSame(
                DataSetting::where(['key' => $key])->first() ? DataSetting::where(['key' => $key])->first()->value : '',
                HomeController::get_settings($key)
            );
            $this->assertSame(DataSetting::where(['key' => $key])->first()?->value, HomeController::get_settings_status($key));
            foreach (['en', 'bn'] as $lang) {
                $old = function () use ($key, $lang) {
                    $data = DataSetting::withoutGlobalScope('translate')->with(['translations' => function ($query) use ($lang) {
                        return $query->where('locale', $lang);
                    }])->where(['key' => $key])->first();
                    if ($data && count($data->translations) > 0) {
                        return $data->translations[0]['value'];
                    }

                    return $data ? $data->value : '';
                };
                $this->assertSame($old(), HomeController::get_settings_localization($key, $lang), "localized $key/$lang");
            }
        }

        $this->same(
            fn () => DataSetting::where('type', 'maintenance_mode')->whereIn('key', ['maintenance_message_setup'])->pluck('value', 'key')->map(fn ($value) => json_decode($value, true))->toArray(),
            fn () => app(DataSettingService::class)->maintenanceMessageSetupDecoded(),
            'maintenance message'
        );
        $this->same(fn () => BusinessSetting::where('key', 'logo')->first(), fn () => app(\App\Services\System\BusinessSettingService::class)->firstRowByKey('logo'), 'logo row');
    }

    public function test_invoice_queries_match(): void
    {
        $tx = SubscriptionTransaction::query()->value('id');
        $order = Order::query()->value('id');
        $dm = DeliveryMan::query()->value('id');
        if (! $order || ! $dm) {
            $this->markTestSkipped('No orders or delivery men.');
        }

        foreach (array_filter([$tx, 999999999]) as $id) {
            $find = fn () => SubscriptionTransaction::with(['store.vendor', 'package:id,package_name,price'])->findOrFail($id);
            $new = fn () => app(SubscriptionTransactionService::class)->findForInvoiceOrFail($id);
            $this->sameOrSame404($find, $new, "subscription $id");
        }
        foreach ([$order, 999999999] as $id) {
            $this->sameOrSame404(fn () => Order::with(['parcel_category', 'weight', 'dimension'])->findOrFail($id), fn () => app(OrderService::class)->findForParcelInvoiceOrFail($id), "order $id");
        }
        foreach ([$dm, 999999999] as $id) {
            $this->sameOrSame404(fn () => DeliveryMan::findOrFail($id), fn () => app(DeliveryManService::class)->findOrFailBasic($id), "dm $id");
        }
    }

    private function sameOrSame404(callable $old, callable $new, string $what): void
    {
        $thrown = fn (callable $c) => (function () use ($c) {
            try {
                return $this->captured($c);
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                return 'not-found';
            }
        })();
        $a = $thrown($old);
        $b = $thrown($new);
        $this->assertSame(is_array($a) ? $a[0] : $a, is_array($b) ? $b[0] : $b, "$what: SQL or outcome differs");
        $this->assertSame(is_array($a) ? json_encode($a[1]) : $a, is_array($b) ? json_encode($b[1]) : $b, "$what: rows differ");
    }

    public function test_earning_statement_queries_match(): void
    {
        $dmIds = OrderTransaction::query()->whereNotNull('delivery_man_id')->limit(2)->pluck('delivery_man_id')->push(999999999)->all();
        $ranges = [[null, null, null], ['this_year', null, null], ['this_month', null, null], ['custom', '2026-01-01', '2026-12-31']];

        foreach ($dmIds as $id) {
            foreach ($ranges as [$range, $from, $to]) {
                foreach (['all', 'delivery_fee', 'delivery_tips'] as $type) {
                    $this->same(function () use ($id, $range, $from, $to, $type) {
                        $query = OrderTransaction::where('delivery_man_id', $id)
                            ->with('order:id,payment_method')
                            ->select(['id', 'order_id', 'delivery_man_id', 'dm_tips', 'original_delivery_charge', 'delivery_fee_comission', 'created_at']);
                        $query = $query->applyDateFilter($range, $from, $to);
                        if ($type === 'delivery_fee') {
                            $query->where('original_delivery_charge', '>', 0);
                        } elseif ($type === 'delivery_tips') {
                            $query->where('dm_tips', '>', 0);
                        }

                        return $query->get();
                    }, fn () => app(OrderTransactionService::class)->earningStatementRows($id, $range, $from, $to, $type), "earnings $id/$range/$type");
                }
                $this->same(
                    fn () => DeliverymanReferralHistory::where('delivery_man_id', $id)->applyDateFilter($range, $from, $to)->select(['id', 'transaction_id', 'amount', 'refer_type', 'created_at'])->latest()->latest()->get(),
                    fn () => app(DeliveryManService::class)->referralEarningsForStatement($id, $range, $from, $to),
                    "referral $id/$range"
                );
                $this->same(
                    fn () => DeliverymanLoyaltyPointHistory::where('delivery_man_id', $id)->applyDateFilter($range, $from, $to)->where('point_conversion_type', 'debit')->select(['id', 'transaction_id', 'transaction_type', 'converted_amount', 'point', 'created_at'])->latest()->get(),
                    fn () => app(DeliveryManService::class)->loyaltyEarningsForStatement($id, $range, $from, $to),
                    "loyalty $id/$range"
                );
            }
        }
    }
}
