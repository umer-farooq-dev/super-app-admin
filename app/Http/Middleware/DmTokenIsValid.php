<?php

namespace App\Http\Middleware;

use App\Support\ApiEnvelope;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use App\CentralLogics\Helpers;
use App\Models\DeliveryMan;

class DmTokenIsValid
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required|exists:delivery_men,auth_token'
        ]);
        if ($validator->fails()) {
            return response()->json(
                ApiEnvelope::make(config('response.unauthorized_401'), null, Helpers::error_processor($validator)),
                401
            );
        }
        // withoutGlobalScope('delivery_only'): that scope adds `is_delivery = 1`, and a
        // RideShare rider is `is_ride = 1, is_delivery = 0`. The scope exempts itself on
        // `api/*`, which is why every rider API route resolves fine -- but this middleware
        // also guards /broadcasting/auth/delivery-man, which is deliberately outside the
        // api group, so there the scope applied and firstOrFail() answered 404 for a rider
        // whose token the validator above had just accepted. A no-op on `api/*` paths,
        // where the scope was already off.
        $dm = DeliveryMan::withoutGlobalScope('delivery_only')
            ->where(['auth_token' => $request['token']])
            ->firstOrFail();
        auth()->guard('delivery_men')->login($dm);
        return $next($request);
    }
}
