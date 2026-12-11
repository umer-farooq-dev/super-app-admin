<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\CentralLogics\Helpers;
use App\Services\Store\StoreService;
use Brian2694\Toastr\Facades\Toastr;

class Subscription
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next,$module): Response
    {
        if (auth('vendor_employee')->check() || auth('vendor')->check()) {
            $store= Helpers::get_store_data();
            // A plan is a store's (decision #12); the Business level's pages (wallet, payout
            // methods) are the vendor's and no plan limits them.
            if(! $store){
                return $next($request);
            }
            if($store->store_business_model== 'commission'){
                return $next($request);
            }


            elseif($store->store_business_model == 'unsubscribed') {
                Toastr::error(translate('messages.Your subscription is expired. You can only process your on going orders.'));
                return back();
            }
            elseif($store->store_business_model == 'none') {
                // A store still under review that never got a plan (added before a plan was required)
                // is put on commission, so it can set up its items while it waits.
                if ($store->isPendingApproval() && Helpers::commission_check()) {
                    app(StoreService::class)->setBusinessModel($store, 'commission', null);
                    return $next($request);
                }
                // The header's no-plan bar links the owner to the plan step.
                Toastr::error(translate('Please chose a business plan to continue your services'));
                return back();
            }


            elseif($store->store_business_model == 'subscription') {
                    // A store under review holds the plan it was created with; approval starts it.
                    // Until then that plan's features govern the pages the store may open.
                    $store_sub = $store->effective_subscription;
                    if($store_sub == null){
                        Toastr::error(translate('messages.You are not subscribed to any package'));
                        return back();
                    } else {

                    $modulePermissons = [
                        'reviews' => $store_sub?->review,
                        'pos' => $store_sub?->pos,
                        'deliveryman' => $store_sub?->self_delivery,
                        'chat' => $store_sub?->chat,
                    ];
                    if (in_array($module,['reviews','pos','deliveryman','chat']) ) {
                        if ($modulePermissons[$module] == 1) {
                            return $next($request);
                        } else {
                            Toastr::error(translate('messages.Your package does not include this section'));
                            return back();
                        }
                    }
                }
            }


        }
        return $next($request);
    }
}
