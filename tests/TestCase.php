<?php

namespace Tests;

use App\Services\System\BusinessSettingService;
use App\Services\System\DistanceService;
use App\Services\System\MeasurementUnitService;
use App\Services\Zone\EtaConfigurationService;
use App\Services\Zone\SurgePriceService;
use App\Support\Notification\NotificationGate;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        app(EtaConfigurationService::class)->forgetActive();
        app(SurgePriceService::class)->flushMemo();
        app(DistanceService::class)->forgetUnit();
        app(MeasurementUnitService::class)->forgetUnits();
        NotificationGate::flush();
        StoreContext::forget();
        BusinessSettingService::forgetCache();
        config()->set('notification.duplicate_window', 0);
        config()->set('mail.driver', 'array');
        app('mail.manager')->forgetMailers();

        $this->useConfiguredHost();
        $this->keepCostLogsOutOfTheFieldLedger();
    }

    /**
     * The map-cost logs are read as evidence, so the suite must not write into them.
     *
     * A field log pulled from a box that had also run the suite held 1074 route-lookup records of
     * which most were `test-scope` and `telemetry` — enough to make the real traffic unreadable.
     * Pointing the two channels at their own directory keeps `rideshare:map-usage` honest.
     */
    protected function keepCostLogsOutOfTheFieldLedger(): void
    {
        foreach (['map_usage' => 'map-usage', 'ride_journey' => 'ride-journey'] as $channel => $file) {
            config()->set('logging.channels.'.$channel.'.path', self::costLogPath($file));
        }

        app('log')->forgetChannel('map_usage');
        app('log')->forgetChannel('ride_journey');
    }

    public static function costLogPath(string $file): string
    {
        return storage_path('logs/testing/'.$file.'.log');
    }

    protected function ensureMemoryLimit(string $limit): void
    {
        $wanted = $this->bytesOf($limit);
        $current = $this->bytesOf((string) ini_get('memory_limit'));

        if ($current === -1) {
            return;
        }

        ini_set('memory_limit', (string) max($wanted, $current, memory_get_usage(true)));
    }

    private function bytesOf(string $value): int
    {
        $value = trim($value);

        if ($value === '' || $value === '-1') {
            return -1;
        }

        $unit = strtolower(substr($value, -1));
        $number = (int) $value;

        return match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private function useConfiguredHost(): void
    {
        $host = config('app.host_domain');

        if (! $host) {
            return;
        }

        $this->baseUrl = 'http://'.$host;
        url()->forceRootUrl($this->baseUrl);
    }
}
