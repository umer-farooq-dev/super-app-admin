<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\System\AddonController;
use App\Models\Admin;
use Tests\TestCase;

/**
 * The add-on screen takes `path` from a form and acts on it: publish and activation `include()`
 * it, delete removes it. An empty `path` resolved to the project root, so the delete route wiped
 * the whole application on 2026-10-28. These cases are that regression.
 */
class AddonPathGuardTest extends TestCase
{
    public static function dangerousPaths(): array
    {
        return [
            'empty' => [''],
            'project root' => ['.'],
            'parent' => ['../..'],
            'absolute' => ['/etc'],
            'a module with no Addon dir' => ['Modules/TaxModule/NoSuchSubdir'],
            'not a module at all' => ['app'],
            'storage' => ['storage/app'],
        ];
    }

    /** @dataProvider dangerousPaths */
    public function test_the_whitelist_rejects_a_path_that_is_not_an_addon(string $path): void
    {
        $paths = $this->addonPaths();

        $this->assertNotContains($path, $paths, "'{$path}' must never be an accepted add-on path");
    }

    public function test_the_whitelist_accepts_only_real_addon_directories(): void
    {
        foreach ($this->addonPaths() as $path) {
            $this->assertMatchesRegularExpression('#^Modules/[A-Za-z0-9_]+$#', $path);
            $this->assertDirectoryExists(base_path($path.'/Addon'), "{$path} is listed but has no Addon folder");
        }
    }

    /** @dataProvider dangerousPaths */
    public function test_the_delete_route_refuses_it_and_removes_nothing(string $path): void
    {
        $admin = Admin::where('role_id', 1)->where('is_logged_in', 1)->first();

        if (! $admin) {
            $this->markTestSkipped('needs the master admin');
        }

        $this->actingAs($admin, 'admin')
            ->withSession(['login_remember_token' => $admin->login_remember_token])
            ->post(route('admin.business-settings.system-addon.delete'), ['path' => $path])
            ->assertNotFound();

        // the app is still here
        $this->assertFileExists(base_path('composer.json'));
        $this->assertDirectoryExists(base_path('app'));
        $this->assertDirectoryExists(base_path('Modules'));
    }

    private function addonPaths(): array
    {
        $method = new \ReflectionMethod(AddonController::class, 'addonPaths');
        $method->setAccessible(true);

        return $method->invoke(app(AddonController::class));
    }
}
