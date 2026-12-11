<?php

use Modules\Rental\Http\Controllers\Api\V1\Vendor\Promotion\BannerController;
use Modules\Rental\Http\Controllers\Api\V1\Customer\Promotion\BannerController as RentalBannerController;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Promotion\CouponController;
use Modules\Rental\Http\Controllers\Api\V1\Customer\Promotion\CouponController as RentalCouponController;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Profile\ProfileController;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Store\ScheduleController;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Vehicle\BrandController;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Vehicle\CategoryController;
use Modules\Rental\Http\Controllers\Api\V1\Customer\Store\ProviderController as RentalProviderController;
use Modules\Rental\Http\Controllers\Api\V1\Customer\Store\ProviderReviewController;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Report\EarningReportController;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Report\TaxReportController;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Chat\ConversationController;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Store\BusinessSetupController;
use Modules\Rental\Http\Controllers\Api\V1\Customer\Vehicle\BrandController as RentalBrandController;
use Modules\Rental\Http\Controllers\Api\V1\Customer\Vehicle\CategoryController as RentalCategoryController;
use Modules\Rental\Http\Controllers\Api\V1\Customer\Vehicle\VehicleController as RentalVehicleController;
use Modules\Rental\Http\Controllers\Api\V1\Customer\Vehicle\ReviewController as VehicleReviewController;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Vehicle\DriverController;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Ai\VehicleAiController;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Vehicle\VehicleController;
use Modules\Rental\Http\Controllers\Api\V1\Customer\Wishlist\WishlistController as RentalWishlistController;
use Modules\Rental\Http\Controllers\Api\V1\Customer\Cart\CartController;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Trip\TripController as ProviderTripController;
use Modules\Rental\Http\Controllers\Api\V1\Customer\Trip\TripController;
use Modules\Rental\Http\Controllers\Api\V1\Customer\Trip\CancellationReasonController as TripCancellationReasonController;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Trip\CancellationReasonController as ProviderTripCancellationReasonController;
use Modules\Rental\Http\Controllers\Api\V1\Customer\Document\DocumentController as CustomerDocumentController;
use App\Http\Middleware\VendorApiPermission;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/
Route::middleware(['localization'])->prefix('rental')->name('rental.')->group(function () {
    // Employees: the vendor panel's role permissions per endpoint group (VendorApiPermission); the owner always passes.
    Route::middleware(['vendor.api'])->prefix('vendor')->group(function () {
        Route::middleware(VendorApiPermission::class.':driver')->prefix('driver')->name('driver.')->group(function () {
            Route::controller(DriverController::class)->group(function () {
                Route::get('list', 'index');
                Route::post('create', 'store');
                Route::post('update/{id}', 'update');
                Route::get('details/{id}', 'show');
                Route::get('status/{id}', 'updateStatus');
                Route::delete('delete/{id}', 'destroy');
            });
        });
        Route::prefix('vehicle')->name('vehicle.')->group(function () {
            Route::middleware(VendorApiPermission::class.':vehicle')->controller(VehicleController::class)->group(function () {
                Route::get('list', 'index');
                Route::get('edit/{id}', 'edit');
                Route::post('create', 'store');
                Route::post('update/{id}', 'update');
                Route::get('details/{id}', 'show');
                Route::get('status/{id}', 'updateStatus');
                Route::get('new-tag/{id}', 'updateNewTag');
                Route::delete('delete/{id}', 'destroy');
            });
            Route::middleware(VendorApiPermission::class.':reviews')->controller(VehicleController::class)->group(function () {
                Route::get('reviews', 'reviews');
                Route::put('reply-update', 'updateReply');
            });
            Route::middleware(VendorApiPermission::class.':vehicle')->prefix('ai')->name('ai.')->group(function () {
                Route::controller(VehicleAiController::class)->group(function () {
                    Route::get('generate-title-and-description', 'titleAndDescription');
                    Route::get('generate-other-data', 'otherData');
                    Route::get('generate-title-suggestions', 'titleSuggestions');
                    Route::post('generate-form-image', 'imageAnalysis');
                });
            });
        });
        Route::middleware(VendorApiPermission::class.':marketing')->prefix('banner')->name('vehicle.')->group(function () {
            Route::controller(BannerController::class)->group(function () {
                Route::get('list', 'index');
                Route::get('edit/{id}', 'show');
                Route::post('create', 'store');
                Route::post('update/{id}', 'update');
                Route::get('status/{id}', 'updateStatus');
                Route::get('featured/{id}', 'updateFeatured');
                Route::delete('delete/{id}', 'destroy');
            });
        });
        Route::middleware(VendorApiPermission::class.':marketing')->prefix('coupon')->name('coupon.')->group(function () {
            Route::controller(CouponController::class)->group(function () {
                Route::get('list', 'index');
                Route::post('create', 'store');
                Route::get('edit/{id}', 'show');
                Route::post('update/{id}', 'update');
                Route::get('status/{id}', 'updateStatus');
                Route::delete('delete/{id}', 'destroy');
            });
        });
        Route::prefix('profile')->name('profile.')->group(function () {
            Route::controller(ProfileController::class)->group(function () {
                Route::get('/', 'show');
                // The owner's own account: an employee token would edit the owner's profile.
                Route::post('update', 'update')->middleware(VendorApiPermission::class.':'.VendorApiPermission::OWNER);
            });
        });
        Route::middleware(VendorApiPermission::class.':store_setup')->prefix('schedule')->name('schedule.')->group(function () {
            Route::controller(ScheduleController::class)->group(function () {
                Route::post('/create', 'store');
                Route::delete('delete/{id}', 'destroy');
            });
        });
        Route::middleware(VendorApiPermission::class.':chat')->prefix('message')->name('message.')->group(function () {
            Route::controller(ConversationController::class)->group(function () {
                Route::get('list', 'index');
                Route::get('search-list', 'search');
                Route::get('details', 'show');
                Route::post('send', 'store');
            });
        });
        Route::middleware(VendorApiPermission::class.':trip')->prefix('trip')->name('trip.')->group(function () {
            Route::controller(ProviderTripController::class)->group(function () {
                Route::get('list/{all}', 'index');
                Route::get('summary', 'summary');
                Route::get('settlement-preview', 'settlementPreview');
                Route::get('details', 'show');
                Route::get('status', 'updateStatus');
                Route::get('payment', 'updatePaymentStatus');
                Route::put('assign-vehicle', 'assignVehicle');
                Route::put('assign-driver', 'assignDriver');
                Route::put('edit-trip', 'edit');
            });
            Route::get('cancellation-reasons', [ProviderTripCancellationReasonController::class, 'index']);
        });
        Route::controller(EarningReportController::class)->group(function () {
            Route::get('get-earning-report', 'index')->middleware(VendorApiPermission::class.':report');
            // The home screen's earnings cards and chart: the panel shows them under Dashboard.
            Route::get('earning-statistics', 'statistics')->middleware(VendorApiPermission::class.':dashboard');
        });
        Route::middleware(VendorApiPermission::class.':report')->controller(TaxReportController::class)->group(function () {
            Route::get('get-tax-report', 'index')->name('providerTax');
        });
        Route::middleware(VendorApiPermission::class.':vehicle')->group(function () {
            Route::get('category/list', [CategoryController::class, 'index']);
            Route::get('brand/list', [BrandController::class, 'index']);
        });
        Route::controller(BusinessSetupController::class)->group(function () {
            Route::post('update-business-setup', 'update')->middleware(VendorApiPermission::class.':store_setup');
            // Read by the vehicle form too (which rental options and trip types may be priced).
            Route::get('rental-config', 'rentalConfig')->middleware(VendorApiPermission::class.':store_setup,vehicle');
            Route::post('rental-config', 'updateRentalConfig')->middleware(VendorApiPermission::class.':store_setup');
        });
    });
    Route::middleware('module-check')->group(function () {
        Route::controller(RentalCouponController::class)->group(function () {
            Route::get('coupon/list/all', 'index');
        });
        Route::middleware('auth:api')->prefix('coupon')->group(function () {
            Route::controller(RentalCouponController::class)->group(function () {
                Route::get('list', 'index');
                Route::get('apply', 'apply');
            });
        });
        Route::prefix('banners')->group(function () {
            Route::controller(RentalBannerController::class)->group(function () {
                Route::get('/', 'index');
                Route::get('/{store_id}', 'listForStore');
            });
        });
        Route::prefix('vehicle')->group(function () {
            Route::controller(RentalVehicleController::class)->group(function () {
                Route::get('top-rated/', 'topRated');
                Route::get('search/', 'search');
                Route::get('search/suggestion', 'suggestion');
                Route::get('get-provider-vehicles', 'providerVehicles');
                Route::get('get-vehicle-details/{vehicle}', 'show');
            });
            Route::get('popular-suggestion/', [RentalBrandController::class, 'popular']);
            Route::get('reviews/{id}', [VehicleReviewController::class, 'index']);
            Route::controller(RentalCategoryController::class)->group(function () {
                Route::get('category-list/', 'index');
            });
            Route::controller(RentalBrandController::class)->group(function () {
                Route::get('brand-list/', 'index');
            });
        });
        Route::prefix('provider')->group(function () {
            Route::controller(RentalProviderController::class)->group(function () {
                Route::get('get-provider-details/{provider}', 'show');
                Route::get('get-provider-reviews/{provider}', [ProviderReviewController::class, 'index']);
                Route::get('popular', 'popular');
                Route::get('latest', 'latest');
                Route::get('verified', 'verified');
            });
        });
        Route::middleware('apiGuestCheck')->prefix('user')->group(function () {
            Route::prefix('cart')->group(function () {
                Route::controller(CartController::class)->group(function () {
                    Route::get('get-cart', 'index');
                    Route::post('add-to-cart', 'store');
                    Route::put('update-cart', 'update');
                    Route::put('update-user-data/{user_data}', 'updateUserData');
                    Route::delete('remove-vehicle/{cart_id}', 'destroy');
                    Route::delete('remove-cart', 'clear');
                    Route::delete('remove-multiple-cart', 'destroyMany');
                });
            });
            Route::prefix('trip')->group(function () {
                Route::controller(TripController::class)->group(function () {
                    Route::post('trip-booking', 'store');
                    Route::get('get-trip-list/{all}', 'index');
                    Route::get('get-trip-details', 'show');
                    Route::post('payment', 'pay');
                    Route::post('deposit-claim', 'depositClaim');
                    Route::put('cancel-trip', 'cancel');
                    Route::delete('delete-trip', 'destroy');
                    Route::post('get-tax', 'tax');
                });
            });
            Route::middleware('auth:api')->group(function () {
                Route::prefix('wish-list')->group(function () {
                    Route::controller(RentalWishlistController::class)->group(function () {
                        Route::get('/', 'index');
                        Route::post('add', 'store');
                        Route::delete('remove', 'destroy');
                    });
                });
                Route::prefix('review')->group(function () {
                    Route::controller(VehicleReviewController::class)->group(function () {
                        Route::post('add', 'store');
                    });
                });
                Route::controller(TripController::class)->group(function () {
                    Route::post('trip/reorder', 'reorder');
                });
                // Driving licence / identity documents for self-driven trips.
                Route::prefix('documents')->controller(CustomerDocumentController::class)->group(function () {
                    Route::get('/', 'index');
                    Route::post('/', 'store');
                });
            });
        });
        Route::controller(TripController::class)->group(function () {
            Route::get('customer/trip/last', 'lastTrips');
        });
        // Open to guests too, like customer/order/cancellation-reasons: a guest trip can be cancelled.
        Route::get('customer/trip/cancellation-reasons', [TripCancellationReasonController::class, 'index']);
    });
});
