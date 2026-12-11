<?php

namespace Tests\Unit;

use App\Support\Addon\AddonCompatibility;
use App\Support\Addon\CompatibleModuleActivator;
use Illuminate\Support\Facades\File;
use Nwidart\Modules\Contracts\ActivatorInterface;
use Tests\TestCase;

/**
 * An add-on whose version does not fit this core must never be loaded, and nothing in core may
 * treat it as switched on -- whichever side is out of date.
 *
 * The probe module is a throwaway folder under Modules/ with only an Addon/info.php: enough for
 * the version check, which reads nothing else.
 */
class AddonCompatibilityTest extends TestCase
{
    private const PROBE = 'ZzAddonCompatibilityProbe';

    protected function setUp(): void
    {
        parent::setUp();
        AddonCompatibility::forget();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(base_path('Modules/'.self::PROBE));
        AddonCompatibility::forget();
        parent::tearDown();
    }

    public function test_an_addon_older_than_the_core_minimum_is_outdated(): void
    {
        $minimum = AddonCompatibility::MINIMUM_ADDON_VERSIONS['Builder'];

        $issue = AddonCompatibility::checkInfo('Builder', ['version' => '0.1']);

        $this->assertSame(AddonCompatibility::ADDON_OUTDATED, $issue['reason']);
        $this->assertSame($minimum, $issue['required_addon_version']);
        $this->assertNull(AddonCompatibility::checkInfo('Builder', ['version' => $minimum]));
    }

    public function test_an_addon_with_a_minimum_but_no_version_is_outdated(): void
    {
        $issue = AddonCompatibility::checkInfo('Rental', ['name' => 'Rental']);

        $this->assertSame(AddonCompatibility::ADDON_OUTDATED, $issue['reason']);
    }

    public function test_versions_compare_numerically_not_as_strings(): void
    {
        // '1.10' sorts before '1.2' as a string; it is the newer release.
        $this->assertNull(AddonCompatibility::checkInfo('Builder', ['version' => '1.10']));
    }

    public function test_an_addon_that_needs_a_newer_core_is_rejected(): void
    {
        $issue = AddonCompatibility::checkInfo(self::PROBE, ['version' => '1.0', 'requires_core' => '99.0']);

        $this->assertSame(AddonCompatibility::CORE_OUTDATED, $issue['reason']);
        $this->assertSame('99.0', $issue['required_core_version']);
        $this->assertNull(AddonCompatibility::checkInfo(self::PROBE, ['version' => '1.0', 'requires_core' => AddonCompatibility::CORE_VERSION]));
    }

    public function test_a_module_without_addon_info_is_core_and_always_passes(): void
    {
        $this->assertTrue(AddonCompatibility::isCompatible('NoSuchModuleFolder'));
    }

    public function test_an_unreadable_info_file_is_not_loaded(): void
    {
        $this->writeProbeInfo("<?php return 'not an array';");

        $this->assertSame(AddonCompatibility::UNREADABLE, AddonCompatibility::check(self::PROBE)['reason']);
    }

    public function test_an_incompatible_addon_reads_as_off_everywhere_even_when_switched_on(): void
    {
        $this->writeProbeInfo("<?php return ['name' => 'Probe', 'is_published' => 1, 'version' => '1.0', 'requires_core' => '99.0'];");

        $this->assertSame(0, addon_published_status(self::PROBE));

        $activator = new CompatibleModuleActivator($this->app);
        $statuses = $this->withStoredStatus(true, fn () => [
            'enabled' => $activator->hasStatus(self::PROBE, true),
            'disabled' => $activator->hasStatus(self::PROBE, false),
        ]);

        $this->assertFalse($statuses['enabled']);
        $this->assertTrue($statuses['disabled']);
    }

    public function test_a_compatible_addon_follows_its_stored_status(): void
    {
        $this->writeProbeInfo("<?php return ['name' => 'Probe', 'is_published' => 1, 'version' => '1.0', 'requires_core' => '1.0'];");

        $this->assertSame(1, addon_published_status(self::PROBE));

        $this->assertTrue($this->withStoredStatus(true, fn () => (new CompatibleModuleActivator($this->app))->hasStatus(self::PROBE, true)));
        $this->assertFalse($this->withStoredStatus(false, fn () => (new CompatibleModuleActivator($this->app))->hasStatus(self::PROBE, true)));
    }

    public function test_nwidart_is_configured_with_the_checking_activator(): void
    {
        $this->assertInstanceOf(CompatibleModuleActivator::class, $this->app->make(ActivatorInterface::class));
    }

    public function test_every_reason_has_a_message(): void
    {
        foreach ([
            AddonCompatibility::checkInfo('Builder', ['version' => '0.1']),
            AddonCompatibility::checkInfo(self::PROBE, ['requires_core' => '99.0']),
        ] as $issue) {
            $this->assertStringContainsString('Probe', AddonCompatibility::describe('Probe', $issue));
        }
    }

    private function writeProbeInfo(string $php): void
    {
        File::ensureDirectoryExists(base_path('Modules/'.self::PROBE.'/Addon'));
        File::put(base_path('Modules/'.self::PROBE.'/Addon/info.php'), $php);
        AddonCompatibility::forget();
    }

    /**
     * Run $check against a statuses file that holds only the probe, so the real
     * modules_statuses.json is never written.
     */
    private function withStoredStatus(bool $enabled, callable $check): mixed
    {
        $file = tempnam(sys_get_temp_dir(), 'modules_statuses');
        File::put($file, json_encode([self::PROBE => $enabled]));
        $original = config('modules.activators.file.statuses-file');
        config(['modules.activators.file.statuses-file' => $file]);

        try {
            return $check();
        } finally {
            config(['modules.activators.file.statuses-file' => $original]);
            @unlink($file);
        }
    }
}
