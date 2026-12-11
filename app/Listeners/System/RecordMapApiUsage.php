<?php

namespace App\Listeners\System;

use App\Events\MapApiCalled;
use Illuminate\Support\Facades\Log;

/**
 * The cost ledger for the five paid map endpoints behind /api/v1/config/*.
 *
 * These go to `map_usage` only, never to `ride_journey`. A passenger typing a destination and a
 * grocery customer typing a delivery address hit the same autocomplete endpoint, so there is no way
 * to tell ride traffic from the rest at this layer — pouring all of it into the per-ride journey
 * trace would drown the thing a tester is trying to read. `module_id` is what separates them when
 * totalling the bill.
 */
class RecordMapApiUsage
{
    public function handle(MapApiCalled $event): void
    {
        Log::channel('map_usage')->info('map_api_call', [
            'api' => $event->api,
            'billed' => $event->billed(),
            'error' => $event->error,
            'module_id' => $this->moduleId(),
            'rider_id' => auth('delivery_men')->id(),
            'customer_id' => auth('api')->id(),
            'actor' => auth('delivery_men')->id() !== null
                ? 'driver'
                : (auth('api')->id() !== null ? 'customer' : 'guest'),
            'at' => now()->toIso8601String(),
        ]);
    }

    /**
     * Guests search before they log in, which is exactly when autocomplete runs hottest, so the
     * module header is often the only thing attributing a call to anything at all.
     */
    private function moduleId(): ?int
    {
        $header = request()->header('moduleId');

        if ($header === null) {
            return null;
        }

        $id = getModuleId($header);

        return is_numeric($id) ? (int) $id : null;
    }
}
