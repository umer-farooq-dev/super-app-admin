<?php

use App\Http\Controllers\Vendor\Business;
use App\Http\Controllers\Vendor\Chat;
use App\Http\Controllers\Vendor\DeliveryMan;
use App\Http\Controllers\Vendor\Disbursement;
use App\Http\Controllers\Vendor\Employee;
use App\Http\Controllers\Vendor\Item;
use App\Http\Controllers\Vendor\Pos;
use App\Http\Controllers\Vendor\Notification;
use App\Http\Controllers\Vendor\Prescription;
use App\Http\Controllers\Vendor\Profile;
use App\Http\Controllers\Vendor\Promotion;
use App\Http\Controllers\Vendor\Report;
use App\Http\Controllers\Vendor\Search;
use App\Http\Controllers\Vendor\Store;
use App\Http\Controllers\Vendor\Subscription;
use App\Http\Controllers\Vendor\System;
use App\Http\Controllers\Vendor\Wallet;
use App\Http\Controllers\Vendor\{
    DashboardController,
    ItemController,
    OrderController,
};
use Illuminate\Support\Facades\Route;


Route::name('vendor.')->group(function () {
    Route::middleware(['vendor', 'maintenance', 'actch:admin_panel'])->group(function () {
        // The panel's two levels (multi-store plan, Phase 5): the switcher, and the Business pages
        // about the vendor and all their stores. VendorMiddleware lets these through with no store
        // selected; every other page here needs one.
        Route::get('switch/{target}', [Business\OverviewController::class, 'switch'])->name('switch');

        // The feed reads at both levels -- every reachable store at Business, one store when one
        // is selected -- so it is a vendor-level route like the switcher. `open` acts on a row:
        // it selects the store the row is about before redirecting, which is the whole point of
        // the action button.
        Route::prefix('notification')->name('notification.')->group(function () {
            Route::get('list', [Notification\NotificationController::class, 'index'])->name('list');
            Route::get('open/{id}', [Notification\NotificationController::class, 'open'])->name('open');
        });
        // The Business level's three permissions (QA Vendor-47). `business_management` is still
        // what lets an actor reach this level at all (StoreContext::BUSINESS_PERMISSION); these
        // decide which of its pages they may open once here. A refusal lands on
        // VendorNav::businessLandingUrl(), never back on a page that would refuse again.
        Route::prefix('business')->name('business.')->group(function () {
            Route::get('/', [Business\OverviewController::class, 'dashboard'])->name('dashboard')->middleware('module:business_overview');
            // A Top performer / Most rated card: selects the item's store, then opens the item there.
            Route::get('open-item/{type}/{id}', [Business\OverviewController::class, 'openItem'])->name('open-item')
                ->whereIn('type', ['item', 'order', 'service', 'vehicle'])->whereNumber('id')->middleware('module:business_overview');
            Route::middleware(['module:store_management'])->prefix('stores')->name('stores.')->group(function () {
                Route::get('/', [Business\StoreController::class, 'index'])->name('index');
                Route::get('requests', [Business\StoreController::class, 'requests'])->name('requests');
                Route::get('create', [Business\StoreController::class, 'create'])->name('create');
                Route::get('modules', [Business\StoreController::class, 'modules'])->name('modules');
                Route::post('/', [Business\StoreController::class, 'store'])->name('store');
                // The plan step of a store that does not exist yet. Declared before `{store}`,
                // which would otherwise swallow `plan` as a store id.
                Route::get('plan', [Business\StoreController::class, 'planDraft'])->name('plan-draft');
                Route::post('plan', [Business\StoreController::class, 'saveDraftPlan'])->name('save-draft-plan');
                Route::get('{store}', [Business\StoreController::class, 'show'])->name('show');
                Route::get('{store}/plan', [Business\StoreController::class, 'plan'])->name('plan');
                Route::post('{store}/plan', [Business\StoreController::class, 'savePlan'])->name('save-plan');
                Route::post('{store}/active', [Business\StoreController::class, 'active'])->name('active');
                Route::delete('{store}', [Business\StoreController::class, 'destroy'])->name('destroy');
            });
            Route::middleware(['module:business_settings'])->prefix('settings')->name('settings.')->group(function () {
                Route::get('/', [Business\SettingController::class, 'index'])->name('index');
                Route::post('website-builder', [Business\SettingController::class, 'websiteBuilder'])->name('website-builder');
                Route::post('hours-mode', [Business\SettingController::class, 'hoursMode'])->name('hours-mode');
                Route::post('slot', [Business\SettingController::class, 'addSlot'])->name('add-slot');
                Route::get('slot/{slot}/remove', [Business\SettingController::class, 'removeSlot'])->name('remove-slot');
                Route::get('notifications', [Business\SettingController::class, 'notifications'])->name('notifications');
                Route::get('notifications/{type}/{key}/{channel}', [Business\SettingController::class, 'toggleNotification'])->name('notification-toggle');
            });
        });
        Route::controller(Search\SearchRoutingController::class)->group(function () {
            Route::post('search-routing', 'index')->middleware('throttle:120,1')->name('search.routing');
            Route::get('recent-search', 'recentSearch')->name('recent.search');
            Route::post('store-clicked-route', 'storeClickedRoute')->name('store.clicked.route');
        });
        Route::controller(System\LanguageController::class)->group(function () {
            Route::get('lang/{locale}', [System\LanguageController::class, 'lang'])->name('lang');
        });
        Route::controller(DashboardController::class)->group(function () {
            Route::get('/', 'index')->name('dashboard');
            Route::get('/get-store-data', 'storeData')->name('get-store-data');
            Route::post('/store-token', 'updateDeviceToken')->name('store.token');
            Route::post('/verified-badge-popup-seen', 'verifiedBadgePopupSeen')->name('verified-badge-popup-seen');
        });
        Route::middleware(['module:reviews' ,'subscription:reviews'])->group(function () {
            Route::controller(Item\ReviewController::class)->group(function () {
                Route::get('/reviews', 'index')->name('reviews');
                Route::get('/reviews_export', 'reviewsExport')->name('reviewsExport');
                Route::post('/store-reply/{id}', 'updateReply')->name('review-reply');
            });
        });
        Route::controller(Store\BusinessSettingsController::class)->group(function () {
            Route::get('site_direction', 'siteDirection')->name('site_direction');
        });
        Route::prefix('pos')->name('pos.')->group(function () {
            Route::middleware(['module:pos','subscription:pos' ])->group(function () {
                Route::controller(Pos\CatalogController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('single-items', 'items')->name('single_items');
                    Route::get('quick-view', 'quickView')->name('quick-view');
                    Route::get('quick-view-cart-item', 'quickViewCartItem')->name('quick-view-cart-item');
                    Route::post('item-stock-view', 'itemStockView')->name('item_stock_view');
                    Route::post('item-stock-view-update', 'itemStockViewUpdate')->name('item_stock_view_update');
                    Route::post('variant_price', 'variantPrice')->name('variant_price');
                });
                Route::controller(Pos\CartController::class)->group(function () {
                    Route::post('add-to-cart', 'addToCart')->name('add-to-cart');
                    Route::post('remove-from-cart', 'removeFromCart')->name('remove-from-cart');
                    Route::post('cart-items', 'cartItems')->name('cart_items');
                    Route::post('update-quantity', 'updateQuantity')->name('updateQuantity');
                    Route::post('empty-cart', 'emptyCart')->name('emptyCart');
                    Route::post('paid', 'updatePaid')->name('paid');
                    Route::post('discount', 'updateDiscount')->name('discount');
                });
                Route::controller(Pos\CheckoutController::class)->group(function () {
                    Route::post('order', 'placeOrder')->name('order');
                    // `update_tax` exists only on Admin/POSController, so this route has always
                    // resolved to no method at all -- probed, it answers 500 both before and after
                    // POSController went away. Kept pointing at this controller so the route name
                    // and that behaviour are unchanged; it is still deletion candidate D-4.
                    Route::post('tax', 'update_tax')->name('tax');
                });
                Route::controller(Pos\CustomerController::class)->group(function () {
                    Route::get('customers', 'search')->name('customers');
                    Route::post('customer-store', 'store')->name('customer-store');
                    Route::get('get-user-data', 'select')->name('getUserData');
                });
                // Split out of POSController (Phase 3, doc section 26.4), route names unchanged.
                Route::controller(Pos\DeliveryController::class)->group(function () {
                    Route::post('add-delivery-info', 'addAddress')->name('add-delivery-info');
                    Route::post('order-type', 'setOrderType')->name('order_type.set');
                    Route::get('delivery-coverage', 'coverage')->name('delivery_coverage');
                    Route::get('data', 'extraCharge')->name('extra_charge');
                });
                Route::prefix('delivery-type')->name('delivery_type.')->group(function () {
                    Route::controller(Pos\DeliveryController::class)->group(function () {
                        Route::get('get', 'types')->name('get');
                        Route::post('set', 'setType')->name('set');
                    });
                });
            });
        });
        Route::middleware(['module:business_plan'])->prefix('subscription')->name('subscriptionackage.')->group(function () {
            Route::controller(Subscription\SubscriptionController::class)->group(function () {
                Route::get('/subscriber-detail', 'index')->name('subscriberDetail');
                Route::post('/cancel-subscription/{id}', 'cancelSubscription')->name('cancelSubscription');
                Route::post('/switch-to-commission/{id}', 'switchToCommission')->name('switchToCommission');
                Route::post('/add-to-session', 'addToSession')->name('addToSession');
            });
            Route::controller(Subscription\PackageController::class)->group(function () {
                Route::get('/package-view/{id}/{store_id}', 'packageView')->name('packageView');
                Route::post('/package-buy', 'packageBuy')->name('packageBuy');
            });
            Route::controller(Subscription\TransactionController::class)->group(function () {
                Route::get('/subscriber-transactions/{id}', 'index')->name('subscriberTransactions');
                Route::get('/subscriber-transaction-export', 'subscriberTransactionExport')->name('subscriberTransactionExport');
                Route::get('/subscriber-wallet-transactions', 'subscriberWalletTransactions')->name('subscriberWalletTransactions');
                Route::get('/invoice/{id}', 'invoice')->name('invoice');
            });
        });
        Route::prefix('dashboard')->name('dashboard.')->group(function () {
            Route::controller(DashboardController::class)->group(function () {
                Route::post('order-stats', 'orderStats')->name('order-stats');
            });
        });
        Route::middleware(['module:category','subscription:category'])->prefix('category')->name('category.')->group(function () {
            Route::controller(Item\CategoryController::class)->group(function () {
                Route::get('get-all', 'nameList')->name('get-all');
                Route::get('list', 'index')->name('add');
                Route::get('sub-category-list', 'subIndex')->name('add-sub-category');
                Route::get('export-categories', 'exportCategories')->name('export-categories');
                Route::get('export-sub-categories', 'exportSubCategories')->name('export-sub-categories');
            });
        });
        Route::middleware(['module:my_category'])->prefix('store-category')->name('store-category.')->group(function () {
            Route::controller(Item\StoreCategoryController::class)->group(function () {
                Route::get('list', 'index')->name('list');
                Route::get('create', 'create')->name('create');
                Route::post('store', 'store')->name('store');
                Route::get('edit/{id}', 'getUpdateView')->name('edit');
                Route::post('update/{id}', 'update')->name('update');
                Route::get('status', 'updateStatus')->name('status');
                Route::get('priority/{id}', 'updatePriority')->name('priority');
                Route::delete('delete', 'delete')->name('delete');
                Route::get('get-all', 'getAll')->name('get-all');
                Route::get('export', 'exportList')->name('export');
                Route::get('items/{id}', 'assignItemsView')->name('items');
                Route::get('items/{id}/search', 'searchAssignableItems')->name('items.search');
                Route::post('items/{id}/assign', 'storeAssignedItems')->name('items.assign');
            });
        });
        Route::middleware(['module:role' ,'subscription:role'])->prefix('custom-role')->name('custom-role.')->group(function () {
            Route::controller(Employee\CustomRoleController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('create', 'create')->name('create');
                Route::post('create', 'store')->name('store');
                Route::get('edit/{id}', 'edit')->name('edit');
                Route::post('update/{id}', 'update')->name('update-role');
                Route::delete('delete/{id}', 'destroy')->name('delete');
                Route::get('view/{id}', [Employee\CustomRoleController::class, 'view'])->name('view');
            });
        });
        Route::prefix('delivery-man')->name('delivery-man.')->group(function () {
            Route::middleware(['module:deliveryman' ,'subscription:deliveryman'])->group(function () {
                Route::controller(DeliveryMan\DeliveryManController::class)->group(function () {
                    Route::get('add', 'index')->name('add');
                    Route::post('store', 'store')->name('store');
                });
            });
            Route::middleware(['module:deliveryman_list' ,'subscription:deliveryman_list'])->group(function () {
                Route::controller(DeliveryMan\DeliveryManController::class)->group(function () {
                    Route::get('preview/{id}/{tab?}', 'preview')->name('preview');
                    Route::get('list', 'list')->name('list');
                    Route::get('export', 'listExport')->name('export');
                });
                Route::prefix('reviews')->name('reviews.')->group(function () {
                    Route::controller(DeliveryMan\DeliveryManController::class)->group(function () {
                        Route::get('list', 'reviewsList')->name('list');
                    });
                });
                Route::controller(DeliveryMan\DeliveryManController::class)->group(function () {
                    Route::get('status/{id}/{status}', 'status')->name('status');
                    Route::get('earning/{id}/{status}', 'earning')->name('earning');
                    Route::get('edit/{id}', 'edit')->name('edit');
                    Route::post('update/{id}', 'update')->name('update');
                    Route::delete('delete/{id}', 'delete')->name('delete');
                    Route::get('get-deliverymen', 'getDeliverymen')->name('get-deliverymen');
                    Route::post('transation/search', 'transactionSearch')->name('transaction-search');
                });
            });
        });
        Route::middleware(['module:employee' ,'subscription:employee'])->prefix('employee')->name('employee.')->group(function () {
            Route::controller(Employee\EmployeeController::class)->group(function () {
                Route::get('add-new', 'create')->name('add-new');
                Route::post('add-new', 'store')->name('store');
                Route::get('list', 'index')->name('list');
                Route::get('edit/{id}', 'edit')->name('edit');
                Route::post('update/{id}', 'update')->name('update');
                Route::delete('delete/{id}', 'destroy')->name('delete');
                Route::get('list-export', 'listExport')->name('export-employee');
            });
        });
        Route::middleware(['module:item', 'subscription:item'])->prefix('pharmacy-item')->name('pharmacy-item.')->group(function () {
            Route::controller(Item\PharmacyItemController::class)->group(function () {
                Route::get('export/{type}', 'exportList')->name('export');
                Route::get('search-alternatives', 'searchAlternatives')->name('search-alternatives');
                Route::get('categories', 'categories')->name('categories');
                Route::get('conditions', 'conditions')->name('conditions');
            });
            Route::controller(Item\PharmacyStoreItemController::class)->prefix('store-item')->name('store-item.')->group(function () {
                Route::get('create/{itemId}', 'create')->name('create');
                Route::post('store/{itemId}', 'store')->name('store');
                Route::get('edit/{id}', 'edit')->name('edit');
                Route::post('update/{id}', 'update')->name('update');
            });
        });

        Route::middleware(['module:item' ,'subscription:item'])->prefix('item')->name('item.')->group(function () {
            Route::controller(ItemController::class)->group(function () {
                Route::get('add-new', 'index')->name('add-new');
                Route::post('store', 'store')->name('store');
                Route::get('edit/{id}', 'edit')->name('edit');
                Route::post('update/{id}', 'update')->name('update');
                Route::get('list', 'list')->name('list');
                Route::delete('delete/{id}', 'delete')->name('delete');
                Route::get('status/{id}/{status}', 'status')->name('status');
                Route::get('view/{id}', [ItemController::class, 'view'])->name('view');
                Route::get('remove-image', 'remove_image')->name('remove-image');
                Route::get('get-categories', 'get_categories')->name('get-categories');
                Route::get('recommended/{id}/{status}', 'recommended')->name('recommended');
                Route::get('get-brand-list', 'getBrandList')->name('getBrandList');
            });

            // Split out of ItemController (Phase 3, doc section 26.2). Same prefix and the same
            // route names -- `search` is the one that had no method behind it and answered 500.
            Route::controller(Item\BulkController::class)->group(function () {
                Route::get('bulk-import', 'importIndex')->name('bulk-import');
                Route::post('bulk-import', 'importData');
                Route::get('bulk-export', 'exportIndex')->name('bulk-export-index');
                Route::post('bulk-export', 'exportData')->name('bulk-export');
            });

            Route::controller(Item\VariationController::class)->group(function () {
                Route::post('variant-combination', 'combination')->name('variant-combination');
                Route::post('variant-price', 'price')->name('variant-price');
                Route::get('get-variations', 'getVariations')->name('get-variations');
                Route::post('food-variation-generate', 'foodVariationGenerator')->name('food-variation-generate');
                Route::post('variation-generate', 'variationGenerator')->name('variation-generate');
            });

            Route::controller(Item\ApprovalController::class)->group(function () {
                Route::get('pending/item/list', 'index')->name('pending_item_list');
                Route::get('requested/item/view/{id}', 'requestedView')->name('requested_item_view');
            });

            // Split out of ItemController (Phase 3, doc section 26.2), route names unchanged.
            Route::controller(Item\GalleryController::class)->group(function () {
                Route::get('product-gallery', 'index')->name('product_gallery');
                Route::get('item-view/{id}', 'itemView')->name('item-view');
            });

            Route::controller(Item\StockController::class)->group(function () {
                Route::get('stock-limit-list', 'index')->name('stock-limit-list');
                Route::post('search', 'search')->name('search');
                Route::get('get-stock', 'getStock')->name('get_stock');
                Route::post('stock-update', 'stockUpdate')->name('stock-update');
            });
        });
        // Flash sale is its own permission unit (grocery/ecommerce only) -- see App\Navigation\VendorNav
        Route::middleware(['module:flash_sale' ,'subscription:item'])->prefix('item')->name('item.')->group(function () {
            Route::controller(Item\FlashSaleController::class)->group(function () {
                Route::get('flash-sale', 'index')->name('flash_sale');
            });
        });
        Route::middleware(['module:banner','subscription:banner'])->prefix('banner')->name('banner.')->group(function () {
            Route::controller(Promotion\BannerController::class)->group(function () {
                Route::get('list', 'index')->name('list');
                Route::post('store', 'store')->name('store');
                Route::get('edit/{banner}', 'edit')->name('edit');
                Route::post('update/{banner}', 'update')->name('update');
                Route::get('status/{id}/{status}', 'updateStatus')->name('status_update');
                Route::delete('delete/{banner}', 'destroy')->name('delete');
            });
        });
        Route::middleware(['module:campaign','subscription:campaign'])->prefix('campaign')->name('campaign.')->group(function () {
            Route::controller(Promotion\CampaignController::class)->group(function () {
                Route::get('list', 'index')->name('list');
                Route::get('item/list', 'itemList')->name('itemlist');
                Route::get('remove-store/{campaign}/{store}', 'removeStore')->name('remove-store');
                Route::get('add-store/{campaign}/{store}', 'addStore')->name('add-store');
                Route::post('search-item', 'searchItem')->name('searchItem');
            });
        });
        Route::middleware(['module:wallet' ,'subscription:wallet'])->prefix('wallet')->name('wallet.')->group(function () {
            Route::controller(Wallet\WalletController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('request', 'withdrawRequest')->name('withdraw-request');
                Route::delete('close/{id}', 'closeRequest')->name('close-request');
                Route::get('method-list', 'methodList')->name('method-list');
                Route::post('make-collected-cash-payment', 'makePayment')->name('wallet_make_payment');
                Route::post('make-wallet-adjustment', 'makeWalletAdjustment')->name('make_wallet_adjustment');
                Route::get('wallet-payment-list', 'walletPaymentList')->name('wallet_payment_list');
                Route::get('disbursement-list', 'getDisbursementList')->name('getDisbursementList');
                Route::get('export', 'getDisbursementExport')->name('export');
            });
        });
        Route::middleware(['module:wallet_method' ,'subscription:wallet_method' ])->prefix('withdraw-method')->name('wallet-method.')->group(function () {
            Route::controller(Disbursement\WalletMethodController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('store/', 'store')->name('store');
                Route::get('default/{id}/{default}', 'default')->name('default');
                Route::delete('delete/{id}', 'destroy')->name('delete');
            });
        });
        // Gated on 'coupon' like the admin sidebar entries -- adding a permission key would leave
        // every existing role without it -- plus the module-type capability, since neither feature
        // exists outside grocery, food, pharmacy and ecommerce.
        Route::middleware(['module:coupon', 'promotion-module'])->prefix('bogo-offer')->name('bogo-offer.')
            ->controller(Promotion\BogoOfferController::class)->group(function () {
                Route::get('/', 'index')->name('list');
                Route::get('detail/{id}', 'getDetailView')->name('detail');
                Route::get('store-items', 'getStoreItems')->name('store-items');
                Route::post('join/{id}', 'join')->name('join');
                Route::post('resubmit/{id}', 'resubmit')->name('resubmit');
                Route::post('respond/{id}/{status}', 'respond')->name('respond');
                Route::delete('leave/{id}', 'leave')->name('leave');
            });

        Route::middleware(['module:coupon'])->prefix('bundle')->name('bundle.')->controller(Promotion\BundleController::class)->group(function () {
            Route::get('list', 'index')->name('list');
            Route::get('create', 'create')->name('create');
            Route::get('items', 'items')->name('items');
            Route::get('export', 'exportList')->name('export');
            Route::post('store', 'store')->name('store');
            Route::get('edit/{id}', 'edit')->name('edit');
            Route::post('edit/{id}', 'update')->name('update');
            Route::get('view/{id}', 'show')->name('view');
            Route::patch('status/{id}/{status}', 'updateStatus')->name('status');
            Route::delete('delete/{id}', 'destroy')->name('delete');
        });

        Route::middleware(['module:coupon', 'promotion-module'])->prefix('happy-hour')->name('happy-hour.')
            ->controller(Promotion\HappyHourController::class)->group(function () {
                Route::get('/', 'index')->name('list');
                Route::get('detail/{id}', 'getDetailView')->name('detail');
                Route::post('join/{id}', 'join')->name('join');
                Route::post('respond/{id}/{status}', 'respond')->name('respond');
                Route::delete('leave/{id}', 'leave')->name('leave');
            });

        Route::middleware(['module:coupon','subscription:coupon'])->prefix('coupon')->name('coupon.')->group(function () {
            Route::controller(Promotion\CouponController::class)->group(function () {
                Route::get('add-new', 'index')->name('add-new');
                Route::post('store', 'store')->name('store');
                Route::get('update/{id}', 'edit')->name('update');
                Route::post('update/{id}', 'update');
                Route::get('status/{id}/{status}', 'updateStatus')->name('status');
                Route::delete('delete/{id}', 'destroy')->name('delete');
                Route::get('view/{id}', 'viewCoupon')->name('viewCoupon');
                Route::get('generate-check-code', 'generateCheckCode')->name('generate-check-code');
            });
        });
        Route::prefix('advertisement')->name('advertisement.')->group(function () {
            Route::middleware(['module:advertisement' ,'subscription:advertisement'])->group(function () {
                Route::controller(Promotion\AdvertisementController::class)->group(function () {
                    Route::get('create/', 'create')->name('create');
                    Route::get('/copy-advertisement/{advertisement}', 'copyAdd')->name('copyAdd');
                    Route::post('/copy-add-post/{advertisement}', 'copyAddPost')->name('copyAddPost');
                    Route::post('store', 'store')->name('store');
                });
            });
            Route::middleware(['module:advertisement_list' ,'subscription:advertisement_list'])->group(function () {
                Route::controller(Promotion\AdvertisementController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('details/{advertisement}', 'show')->name('show');
                    Route::get('{advertisement}/edit', 'edit')->name('edit');
                    Route::put('update/{advertisement}', 'update')->name('update');
                    Route::delete('delete/{id}', 'destroy')->name('destroy');
                    Route::get('/status', 'status')->name('status');
                });
            });
        });
        Route::middleware(['module:addon','subscription:addon'])->prefix('addon')->name('addon.')->group(function () {
            Route::controller(Item\AddOnController::class)->group(function () {
                Route::get('add-new', 'index')->name('add-new');
                Route::post('store', 'store')->name('store');
                Route::get('edit/{id}', 'edit')->name('edit');
                Route::post('update/{id}', 'update')->name('update');
                Route::delete('delete/{id}', 'destroy')->name('delete');
            });
        });
        Route::middleware(['module:order'])->prefix('prescription-request')->name('prescription-request.')->controller(Prescription\PrescriptionRequestController::class)->group(function () {
            Route::get('list', 'index')->name('list');
            // Named explicitly: a bare 'view' action collides with the `view` facade alias, so
            // registration would depend on whether that alias happens to be loaded yet
            // (RouteActionCollisionTest). Same shape as the other `view` routes in this file.
            Route::get('view/{id}', [Prescription\PrescriptionRequestController::class, 'view'])->name('view');
            Route::get('medicines/{id}', 'medicines')->name('medicines');
            Route::post('submit/{id}', 'submit')->name('submit');
            Route::get('export/{type}', 'export')->name('export');
        });
        Route::middleware(['module:order'])->prefix('order')->name('order.')->group(function () {
            Route::controller(OrderController::class)->group(function () {
                Route::get('list/{status}', 'list')->name('list');
                Route::put('status-update/{id}', 'status')->name('status-update');
                Route::post('add-to-cart', 'add_to_cart')->name('add-to-cart');
                Route::post('remove-from-cart', 'remove_from_cart')->name('remove-from-cart');
                Route::post('update-cart-quantity', 'update_cart_quantity')->name('update-cart-quantity');
                Route::get('cart-list', 'cart_list')->name('cart-list');
                Route::get('search-items', 'search_items')->name('search-items');
                Route::post('update/{order}', 'update')->name('update');
                Route::get('edit-order/{order}', 'edit')->name('edit');
                Route::get('details/{id}', 'details')->name('details');
                Route::get('repeat/{id}', 'repeatDetails')->name('repeat');
                Route::post('repeat/{id}/cancel', 'cancelRepeat')->name('repeat-cancel');
                Route::post('repeat/{id}/reschedule', 'rescheduleRepeat')->name('repeat-reschedule');
                Route::get('repeat/{id}/invoice', 'repeatInvoice')->name('repeat-invoice');
                Route::get('status', 'status')->name('status');
                Route::get('quick-view', 'quick_view')->name('quick-view');
                Route::get('quick-view-cart-item', 'quick_view_cart_item')->name('quick-view-cart-item');
                Route::get('generate-invoice/{id}', 'generate_invoice')->name('generate-invoice');
                Route::get('invoice-sheet/{id}', 'invoice_sheet')->name('invoice-sheet');
                Route::post('add-payment-ref-code/{id}', 'add_payment_ref_code')->name('add-payment-ref-code');
                Route::post('add-order-proof/{id}', 'add_order_proof')->name('add-order-proof');
                Route::get('remove-proof-image', 'remove_proof_image')->name('remove-proof-image');
                Route::get('export-orders/{file_type}/{status}/{type}', 'export_orders')->name('export');
            });
        });
        Route::prefix('business-settings')->name('business-settings.')->group(function () {
            Route::middleware(['module:store_setup' ,'subscription:store_setup'])->group(function () {
                Route::controller(Store\BusinessSettingsController::class)->group(function () {
                    Route::get('store-setup', 'index')->name('store-setup');
                    Route::post('add-schedule', 'addSchedule')->name('add-schedule');
                    Route::get('remove-schedule/{store_schedule}', 'removeSchedule')->name('remove-schedule');
                    Route::get('update-active-status', 'updateActiveStatus')->name('update-active-status');
                    Route::post('update-setup/{store}', 'updateSetup')->name('update-setup');
                    Route::post('update-stock-setup/{store}', 'updateStockSetup')->name('update-stock-setup');
                    Route::post('update-meta-data/{store}', 'updateStoreMetaData')->name('update-meta-data');
                    Route::get('toggle-settings-status/{store}/{status}/{menu}', 'updateStatus')->name('toggle-settings');
                    Route::get('website-builder-status/{store}/{status}', 'updateWebsiteBuilderStatus')->name('website-builder-status');
                });
            });
            Route::middleware(['module:notification_setup' ,'subscription:notification_setup'])->group(function () {
                Route::controller(Store\BusinessSettingsController::class)->group(function () {
                    Route::get('notification-setup', 'notificationIndex')->name('notification-setup');
                    Route::get('notification-status-change/{key}/{type}', 'notificationStatusChange')->name('notification_status_change');
                });
            });
        });
        Route::middleware(['module:profile' ,'subscription:profile'])->prefix('profile')->name('profile.')->group(function () {
            Route::controller(Profile\ProfileController::class)->group(function () {
                Route::get('view', [Profile\ProfileController::class, 'view'])->name('view');
                Route::post('update', 'update')->name('update');
                Route::post('settings-password', 'updatePassword')->name('settings-password');
            });
        });
        Route::middleware(['module:my_shop' ,'subscription:my_shop'])->prefix('store')->name('shop.')->group(function () {
            Route::controller(Store\RestaurantController::class)->group(function () {
                // Array syntax, NOT the bare string: 'view' collides with the `view` facade
                // alias once anything resolves it, and the route then registers as the class
                // `view`. See RouteActionCollisionTest.
                Route::get('view', [Store\RestaurantController::class, 'view'])->name('view');
                Route::get('edit', 'edit')->name('edit');
                Route::post('update', 'update')->name('update');
                Route::post('update-message', 'updateMessage')->name('update-message');
            });
        });
        Route::middleware(['module:chat','subscription:chat'])->prefix('message')->name('message.')->group(function () {
            Route::controller(Chat\ConversationController::class)->group(function () {
                Route::get('list', 'index')->name('list');
                Route::post('store/{user_id}/{user_type}', 'store')->name('store');
                Route::get('view/{conversation_id}/{user_id}', [Chat\ConversationController::class, 'view'])->name('view');
            });
        });
        Route::prefix('report')->name('report.')->group(function () {
            Route::controller(Report\ExpenseReportController::class)->group(function () {
                Route::post('set-date', 'setDate')->name('set-date');
            });
            Route::middleware(['module:store_earning_report' ,'subscription:expense_report'])->group(function () {
                Route::controller(Report\StoreEarningReportController::class)->group(function () {
                    Route::get('store-earning-report', 'index')->name('store-earning-report');
                    Route::get('store-earning-summary', 'getStoreEarningSummary')->name('store-earning-summary');
                    Route::get('store-earning-breakdown', 'getStoreEarningBreakdown')->name('store-earning-breakdown');
                    Route::get('store-expense-breakdown', 'getStoreExpenseBreakdown')->name('store-expense-breakdown');
                    Route::get('store-earning-trend', 'getStoreEarningTrend')->name('store-earning-trend');
                    Route::get('store-earning-transactions', 'getStoreEarningTransactions')->name('store-earning-transactions');
                    Route::get('store-earning-export', 'exportStoreEarningTransactions')->name('store-earning-export');
                });
            });
            Route::middleware(['module:expense_report' ,'subscription:expense_report'])->group(function () {
                Route::controller(Report\ExpenseReportController::class)->group(function () {
                    Route::get('expense-report', 'index')->name('expense-report');
                    Route::get('expense-export', 'export')->name('expense-export');
                });
            });
            Route::middleware(['module:disbursement_report' ,'subscription:disbursement_report'])->group(function () {
                Route::controller(Report\DisbursementReportController::class)->group(function () {
                    Route::get('disbursement-report', 'index')->name('disbursement-report');
                    Route::get('disbursement-report-export/{type}', 'export')->name('disbursement-report-export');
                });
            });
            Route::middleware(['module:vat_report' ,'subscription:vat_report'])->group(function () {
                Route::controller(Report\VendorTaxReportController::class)->group(function () {
                    Route::get('vendor-tax-report', 'vendorTax')->name('vendorTax');
                    Route::get('vendor-tax-export', 'vendorTaxExport')->name('vendorTaxExport');
                });
            });
        });
    });
});
