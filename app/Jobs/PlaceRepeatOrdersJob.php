<?php

namespace App\Jobs;

use App\Http\Controllers\Api\V1\Customer\Order\OrderPlacementController;
use App\Models\Module;
use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PlaceRepeatOrdersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public int $parentId,
        public int $userId,
        public array $input,
        public array $headers,
        public array $dates,
        public int $count,
    ) {}

    public function handle(): void
    {
        $parent = Order::withoutGlobalScopes()->findOrFail($this->parentId);
        $user = User::findOrFail($this->userId);
        $placed = Order::withoutGlobalScopes()->where('parent_order_id', $parent->id)
            ->pluck('schedule_at')->map(fn ($at) => Carbon::parse($at)->toDateTimeString())->all();

        Config::set('module.current_module_data', Module::withStorage()->find($parent->module_id));

        DB::transaction(function () use ($parent, $user, $placed) {
            foreach (array_diff($this->dates, $placed) as $index => $date) {
                $request = Request::create('/api/v1/customer/order/place', 'POST', array_merge($this->input, [
                    'schedule_at' => $date,
                    'monthly_subscribe' => false,
                    'user' => $user,
                ]), [], [], $this->headers);
                $request->attributes->set('repeat_series', ['index' => $index, 'count' => $this->count]);
                app()->instance('request', $request);

                $body = app(OrderPlacementController::class)->placeNewOrder($request)->getData(true);

                if (! isset($body['order_id'])) {
                    throw new RuntimeException("Repeat order {$parent->id} could not place {$date}: ".json_encode($body['errors'] ?? $body));
                }

                Order::withoutGlobalScopes()->whereKey($body['order_id'])->update([
                    'repeat_type' => $parent->repeat_type,
                    'parent_order_id' => $parent->id,
                    'display_id' => Order::repeatDisplayId($parent->id, $index),
                    'order_attachment' => $parent->getRawOriginal('order_attachment'),
                ]);
            }
        });
    }
}
