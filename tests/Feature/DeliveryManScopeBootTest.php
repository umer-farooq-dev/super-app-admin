<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use App\Scopes\ZoneScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeliveryManScopeBootTest extends TestCase
{
    use DatabaseTransactions;

    private function pureRiderId(): int
    {
        return (int) DB::table('delivery_men')
            ->where('is_ride', 1)->where('is_delivery', 0)->value('id');
    }

    private function bootAgainstPath(string $path): void
    {
        Model::clearBootedModels();
        $this->app->instance('request', Request::create($path, 'GET'));
        DeliveryMan::query()->getModel();
    }

    private function resolveOn(string $path, int $id): ?int
    {
        $this->app->instance('request', Request::create($path, 'GET'));

        return DeliveryMan::withoutGlobalScope(ZoneScope::class)->find($id)?->id;
    }

    public function test_a_rider_resolves_on_an_api_path_whatever_the_process_booted_against(): void
    {
        $id = $this->pureRiderId();

        $this->bootAgainstPath('/api/v1/rideshare/customer/ride/list-running');
        $this->assertSame($id, $this->resolveOn('/api/v1/rideshare/customer/ride/list-running', $id));

        $this->bootAgainstPath('/admin/login');
        $this->assertSame($id, $this->resolveOn('/api/v1/rideshare/customer/ride/list-running', $id),
            'the process booted against a web request, so delivery_only stuck and hid every pure rider from the api');
    }

    public function test_the_admin_list_still_hides_pure_riders(): void
    {
        $id = $this->pureRiderId();

        $this->bootAgainstPath('/admin/login');
        $this->assertNull($this->resolveOn('/admin/delivery-man/list', $id),
            'the admin delivery-man list must keep showing delivery men only');
    }

    protected function tearDown(): void
    {
        Model::clearBootedModels();
        parent::tearDown();
    }
}
