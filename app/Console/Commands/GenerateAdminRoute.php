<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\BuildsSearchRouteIndex;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

class GenerateAdminRoute extends Command
{
    use BuildsSearchRouteIndex;

    private const NAMESPACE_MODULE_TYPES = ['rental', 'ride-share'];

    private const LAYOUT = 'layouts.admin';

    private const EXCLUDED_TERMS = [
        'system-addons', 'drivemond', 'get-tax-details', 'get-tax-export',
        'admin/transactions/report/vendor-wise-taxes', 'admin/transactions/report/vendor-tax-report',
        'service/report/provider-tax-report',
    ];

    protected $signature = 'generate:admin-route {--dry-run : Report what would change without writing the file} {--prune : Delete rows whose route or page no longer exists in this install}';

    protected $description = 'Generate admin formatted routes';

    public function handle()
    {
        $adminRoutes = collect(Route::getRoutes()->getRoutesByMethod()['GET'])->filter(function ($route) {
            return Str::startsWith($route->uri(), 'admin');
        });

        $jsonFilePath = public_path('admin_formatted_routes.json');
        $formattedRoutes = [];

        foreach ($adminRoutes as $route) {
            $uri = $route->uri();

            if (preg_match('/\{(.*?)\}/', $uri)) {
                continue;
            }

            if ($this->termMatches(uri: $uri, terms: self::EXCLUDED_TERMS)) {
                $this->skip(reason: 'excluded term', uri: $uri);

                continue;
            }

            $bladePath = $this->fullPageOnly($this->getBladePathFromController($route), self::LAYOUT);

            if (! $bladePath) {
                $this->skip(reason: 'no full-page view', uri: $uri);

                continue;
            }

            $formattedRoutes = $this->genetateRouteJsonFileFormate($formattedRoutes, $bladePath, $this->getRouteName($route->getName()), $uri);
        }

        $formattedRoutes = $this->manualyAddedBladePath($formattedRoutes);
        $existingRoutes = file_exists($jsonFilePath) ? (json_decode(file_get_contents($jsonFilePath), true) ?? []) : [];

        [$rows, $stats] = $this->syncRoutes(existing: $existingRoutes, generated: $formattedRoutes, routes: $adminRoutes, prune: (bool) $this->option('prune'));
        $rows = $this->applyNavTitleOverrides($this->manualyAddedBladePartialsPath($rows));

        $dryRun = (bool) $this->option('dry-run');
        $this->reportSync(stats: $stats, dryRun: $dryRun);
        $this->writeRoutes(path: $jsonFilePath, rows: $rows, before: $existingRoutes, dryRun: $dryRun);

        return 0;
    }


    function getBladePathFromController($route)
    {
        $action = $route->getAction();
        $controller = $action['controller'] ?? null;

        if ($controller && is_string($controller) && str_contains($controller, '@')) {
            list($controllerClass, $method) = explode('@', $controller, 2);

            if (class_exists($controllerClass) && method_exists($controllerClass, $method)) {
                return $this->extractViewPathFromMethod($controllerClass, $method, 0);
            }
        }

        return null;
    }

    private function extractViewPathFromMethod($controllerClass, $method, $depth)
    {
        if ($depth > 3 || !method_exists($controllerClass, $method)) {
            return null;
        }

        $reflectionMethod = new \ReflectionMethod($controllerClass, $method);
        $filename = $reflectionMethod->getFileName();
        $startLine = $reflectionMethod->getStartLine();
        $endLine = $reflectionMethod->getEndLine();

        if (!$filename || !file_exists($filename)) {
            return null;
        }

        $file = file($filename);
        $methodBody = implode('', array_slice($file, $startLine - 1, $endLine - $startLine + 1));

        preg_match_all("/view\\(['\"](.*?)['\"]/", $methodBody, $literals);
        $bladePath = collect($literals[1])->first(fn ($path) => ! str_starts_with($path, 'errors.'));

        if ($bladePath) {

            if (preg_match_all('/\{\$(\w+)\}/', $bladePath, $varMatches)) {
                $moduleTypes =config('module.module_type');
                $viewBasePaths =null;

                foreach ($moduleTypes as $type) {
                    $resolvedPath = $bladePath;
                    foreach ($varMatches[1] as $varName) {
                        $resolvedPath = str_replace('{$' . $varName . '}', $type, $resolvedPath);
                    }
                    $filePath = str_replace('.', '/', $resolvedPath);
                    if (View::exists($filePath)) {
                        $fullPath = View::getFinder()->find($filePath);
                        if (file_exists($fullPath)) {
                            $viewBasePaths[$type] =$filePath;
                        }
                    }
                }

                return $viewBasePaths;
            }
            return str_replace('.', '/', $bladePath);
        }

        if (preg_match('/view\(\s*(?:self|static|' . preg_quote($controllerClass, '/') . ')::([A-Za-z0-9_]+)\s*\.\s*[\'"](.*?)[\'"]/', $methodBody, $constMatches)) {
            $constName = $constMatches[1];
            $suffix = $constMatches[2];

            try {
                $reflectionClass = new \ReflectionClass($controllerClass);
                if ($reflectionClass->hasConstant($constName)) {
                    $bladePath = $reflectionClass->getConstant($constName) . $suffix;

                    return str_replace('.', '/', $bladePath);
                }
            } catch (\ReflectionException $exception) {
            }
        }

        if (preg_match('/view\(\s*([\\\\A-Za-z0-9_]+)::([A-Za-z0-9_]+)\s*\[\s*VIEW\s*\]/', $methodBody, $enumMatches)) {
            $enumViewPath = $this->resolveEnumViewPath($controllerClass, $enumMatches[1], $enumMatches[2]);
            if ($enumViewPath) {
                return str_replace('.', '/', $enumViewPath);
            }
        }

        if (preg_match_all('/\$this->(\w+)\s*\(/', $methodBody, $calls)) {
            foreach (array_unique($calls[1]) as $calledMethod) {
                if ($calledMethod === $method) {
                    continue;
                }
                $result = $this->extractViewPathFromMethod($controllerClass, $calledMethod, $depth + 1);
                if ($result) {
                    return $result;
                }
            }
        }

        return null;
    }

    private function resolveEnumViewPath($controllerClass, $classRef, $const)
    {
        try {
            $fqcn = $this->resolveClassReference($controllerClass, $classRef);
            if ($fqcn && defined("$fqcn::$const")) {
                $value = constant("$fqcn::$const");
                if (is_array($value) && !empty($value['view'])) {
                    return $value['view'];
                }
            }
        } catch (\Throwable $exception) {
        }
        return null;
    }

    private function resolveClassReference($controllerClass, $classRef)
    {
        $classRef = ltrim($classRef, '\\');
        if (str_contains($classRef, '\\')) {
            return $classRef;
        }
        if (in_array($classRef, ['self', 'static'])) {
            return $controllerClass;
        }
        $file = (new \ReflectionClass($controllerClass))->getFileName();
        if (!$file || !file_exists($file)) {
            return null;
        }
        $contents = file_get_contents($file);
        if (preg_match_all('/use\s+([^\s;]+?)(?:\s+as\s+(\w+))?\s*;/', $contents, $uses, PREG_SET_ORDER)) {
            foreach ($uses as $use) {
                $fqcn = $use[1];
                $alias = $use[2] ?? null;
                $name = $alias ?: substr(strrchr('\\' . $fqcn, '\\'), 1);
                if ($name === $classRef) {
                    return $fqcn;
                }
            }
        }
        return null;
    }

    private function manualyAddedBladePartialsPath(array $formattedArray): array
    {
        try {
            $bladePartials = [
                'admin-views/dashboard-grocery' => [
                    'admin-views.partials._top-restaurants',
                    'admin-views.partials._zone-change',
                    'admin-views.partials._popular-restaurants',
                    'admin-views.partials._top-selling-foods',
                    'admin-views.partials._top-rated-foods',
                    'admin-views.partials._top-deliveryman',
                    'admin-views.partials._top-customer'
                ],
                'admin-views/dashboard-food' => [
                    'admin-views.partials._top-restaurants',
                    'admin-views.partials._zone-change',
                    'admin-views.partials._popular-restaurants',
                    'admin-views.partials._top-selling-foods',
                    'admin-views.partials._top-rated-foods',
                    'admin-views.partials._top-deliveryman',
                    'admin-views.partials._top-customer'
                ],
                'admin-views/dashboard-ecommerce' => [
                    'admin-views.partials._top-restaurants',
                    'admin-views.partials._zone-change',
                    'admin-views.partials._popular-restaurants',
                    'admin-views.partials._top-selling-foods',
                    'admin-views.partials._top-rated-foods',
                    'admin-views.partials._top-deliveryman',
                    'admin-views.partials._top-customer'
                ],
                'admin-views/dashboard-pharmacy' => [
                    'admin-views.partials._top-restaurants',
                    'admin-views.partials._zone-change',
                    'admin-views.partials._popular-restaurants',
                    'admin-views.partials._top-selling-foods',
                    'admin-views.partials._top-rated-foods',
                    'admin-views.partials._top-deliveryman',
                    'admin-views.partials._top-customer'
                ],
                'admin-views/dashboard-parcel' => [
                    'admin-views.partials._zone-change',
                    'admin-views.partials._top-deliveryman',
                    'admin-views.partials._top-customer'
                ],

            ];

            foreach ($formattedArray as $index => $item) {
                $bladePath = $item['bladePath'] ?? null;
                if ($bladePath &&  array_key_exists($bladePath, $bladePartials)) {
                    $keywords = $item['keywords'] ?? '';
                    foreach ($bladePartials[$bladePath] as $partialPath) {
                        $keywords = $this->mergeKeywords(existing: $keywords, phrases: $this->collectPhrases($partialPath));
                    }
                    $formattedArray[$index]['keywords'] = trim($keywords);
                }

            }
        } catch (\Exception $exception) {
            info([$exception->getFile(), $exception->getLine(), $exception->getMessage()]);
        }
        return $formattedArray;
    }

    private function manualyAddedBladePath($formattedRoutes): array
    {
        $array = [
            'ride-share::admin.rider-management.rider-vehicle-management.vehicle.list' => ['admin/users/rider/vehicle'],
            'ride-share::admin.rider-management.rider-vehicle-management.vehicle.request-list' => ['admin/users/rider/vehicle/request/list/pending'],
            'admin-views.order.offline_verification_list' => ['admin/order/offline/payment/list/all'],
            'admin-views.order.list' => ['admin/refund/requested', 'admin/order/list/all', 'admin/order/list/scheduled', 'admin/order/list/pending', 'admin/order/list/accepted', 'admin/order/list/processing', 'admin/order/list/item_on_the_way', 'admin/order/list/delivered', 'admin/order/list/canceled', 'admin/order/list/failed', 'admin/order/list/refunded', 'admin/order/list/repeat'],
            'admin-views.zone.index' => ['admin/business-settings/zone'],
            'admin-views.category.index' => ['admin/category/add?position=0'],
            'admin-views.category.sub-index' => ['admin/category/add?position=1'],
            'admin-views.category.bulk-import' => ['admin/category/bulk-import'],
            'admin-views.category.bulk-export' => ['admin/category/bulk-export'],
            'admin-views.product.bulk-export' => ['admin/item/bulk-export'],
            'admin-views.vendor.bulk-export' => ['admin/store/bulk-export'],
            'admin-views.addon.bulk-import' => ['admin/addon/bulk-import'],
            'admin-views.addon.bulk-export' => ['admin/addon/bulk-export'],
            'admin-views.wallet-bonus.index' => ['admin/users/customer/wallet/bonus'],
            'admin-views.vehicle-category.list' => ['admin/delivery-management/vehicle-category'],
            'admin-views.delivery-man.index' => ['admin/users/delivery-man/add'],
            'admin-views.delivery-man.list' => ['admin/users/delivery-man'],
            'admin-views.delivery-man.new' => ['admin/users/delivery-man/new'],
            'admin-views.delivery-man.deny' => ['admin/users/delivery-man/deny'],
            'admin-views.custom-role.index' => ['admin/users/custom-role'],
            'admin-views.custom-role.create' => ['admin/users/custom-role/create'],
            'admin-views.employee.add-new' => ['admin/users/employee/store'],
            'admin-views.campaign.item.list' => ['admin/campaign/item/list'],
            'admin-views.campaign.basic.list' => ['admin/campaign/basic/list'],
            'admin-views.business-settings.settings.order-index' => ['admin/business-settings/business-setup/order'],
            'admin-views.business-settings.settings.business-index' => ['admin/business-settings/business-setup'],
            'admin-views.business-settings.settings.refund-index' => ['admin/business-settings/business-setup/refund-settings'],
            'admin-views.business-settings.settings.vendor-index' => ['admin/business-settings/business-setup/vendor'],
            'admin-views.business-settings.settings.store-index' => ['admin/business-settings/business-setup/store'],
            'admin-views.business-settings.settings.deliveryman-index' => ['admin/business-settings/business-setup/deliveryman'],
            'admin-views.business-settings.settings.customer-index' => ['admin/business-settings/business-setup/customer'],
            'admin-views.business-settings.settings.priority-index' => ['admin/business-settings/business-setup/priority'],
            'admin-views.business-settings.language.index' => ['admin/business-settings/language'],
            'admin-views.business-settings.landing-index' => ['admin/business-settings/business-setup/landing-page'],
            'admin-views.business-settings.settings.automated-message' => ['admin/business-settings/business-setup/automated-message'],
            'admin-views.business-settings.settings.disbursement-index' => ['admin/business-settings/business-setup/disbursement'],
            'admin-views.business-settings.landing-page-settings.admin-fixed-data' => ['admin/business-settings/pages/admin-landing-page-settings/fixed-data'],
            'admin-views.business-settings.landing-page-settings.admin-promotional-section' => ['admin/business-settings/pages/admin-landing-page-settings/promotional-section'],
            'admin-views.business-settings.landing-page-settings.admin-feature-list' => ['admin/business-settings/pages/admin-landing-page-settings/feature-list'],
            'admin-views.business-settings.landing-page-settings.admin-earn-money' => ['admin/business-settings/pages/admin-landing-page-settings/earn-money'],
            'admin-views.business-settings.landing-page-settings.admin-landing-why-choose' => ['admin/business-settings/pages/admin-landing-page-settings/why-choose-us'],
            'admin-views.business-settings.landing-page-settings.admin-landing-available-zone' => ['admin/business-settings/pages/admin-landing-page-settings/available-zone'],
            'admin-views.business-settings.landing-page-settings.admin-landing-download-apps' => ['admin/business-settings/pages/admin-landing-page-settings/download-apps'],
            'admin-views.business-settings.landing-page-settings.admin-landing-contact' => ['admin/business-settings/pages/admin-landing-page-settings/contact-us'],
            'admin-views.business-settings.landing-page-settings.admin-landing-background-color' => ['admin/business-settings/pages/admin-landing-page-settings/background-color'],

            'admin-views.business-settings.landing-page-settings.react-landing-page-header' => ['admin/business-settings/pages/react-landing-page-settings/header'],
            'admin-views.business-settings.landing-page-settings.react-landing-page-trust-section' => ['admin/business-settings/pages/react-landing-page-settings/trust-section'],
            'admin-views.business-settings.landing-page-settings.react-landing-available-zone' => ['admin/business-settings/pages/react-landing-page-settings/available-zone'],
            'admin-views.business-settings.landing-page-settings.react-landing-promotion-banners' => ['admin/business-settings/pages/react-landing-page-settings/promotion-banner'],
            'admin-views.business-settings.landing-page-settings.react-landing-download-apps' => ['admin/business-settings/pages/react-landing-page-settings/download-user-app'],
            'admin-views.business-settings.landing-page-settings.react-landing-page-popular-clients' => ['admin/business-settings/pages/react-landing-page-settings/popular-clients'],
            'admin-views.business-settings.landing-page-settings.react-landing-page-download-seller-app' => ['admin/business-settings/pages/react-landing-page-settings/download-seller-app'],
            'admin-views.business-settings.landing-page-settings.react-landing-page-download-deliveryman-app' => ['admin/business-settings/pages/react-landing-page-settings/download-deliveryman-app'],
            'admin-views.business-settings.landing-page-settings.react-landing-page-banner-section' => ['admin/business-settings/pages/react-landing-page-settings/banner-section'],
            'admin-views.business-settings.landing-page-settings.react-landing-testimonial' => ['admin/business-settings/pages/react-landing-page-settings/testimonials'],
            'admin-views.business-settings.landing-page-settings.react-landing-page-gallery' => ['admin/business-settings/pages/react-landing-page-settings/gallery'],
            'admin-views.business-settings.landing-page-settings.react-landing-page-highlight-section' => ['admin/business-settings/pages/react-landing-page-settings/highlight-section'],
            'admin-views.business-settings.landing-page-settings.react-landing-page-faq' => ['admin/business-settings/pages/react-landing-page-settings/faq'],

            'admin-views.business-settings.landing-page-settings.flutter-fixed-data' => ['admin/business-settings/pages/flutter-landing-page-settings/fixed-data'],
            'admin-views.business-settings.landing-page-settings.flutter-landing-page-special-criteria' => ['admin/business-settings/pages/flutter-landing-page-settings/special-criteria'],
            'admin-views.business-settings.landing-page-settings.flutter-landing-page-available-zone' => ['admin/business-settings/pages/flutter-landing-page-settings/available-zone'],
            'admin-views.business-settings.landing-page-settings.flutter-download-apps' => ['admin/business-settings/pages/flutter-landing-page-settings/download-apps'],
            'admin-views.business-settings.landing-page-settings.flutter-landing-page-join-as' => ['admin/business-settings/pages/flutter-landing-page-settings/join-as'],
            'admin-views.file-manager.index' => ['admin/business-settings/file-manager/index'],
            'admin-views.business-settings.notification_setup' => ['admin/business-settings/notification-setup'],
            'admin-views.business-settings.email-format-setting.admin-email-formats.forgot-pass-format' => ['admin/business-settings/email-setup/admin/forgot-password'],
            'admin-views.coupon.index' => ['admin/coupon'],
            'rental::admin.coupon.list' => ['admin/rental/coupon'],
            'rental::admin.push-notification.list' => ['admin/rental/notification'],
            'admin-views.notification.index' => ['admin/notification'],
            'admin-views.attribute.index' => ['admin/attribute'],
            'admin-views.unit.index' => ['admin/unit'],
            'admin-views.common-condition.index' => ['admin/common-condition'],
            'admin-views.brand.index' => ['admin/brand'],
            'admin-views.store-category.index' => ['admin/store-category/list'],
            'admin-views.pro-customer.list' => ['admin/pro-customer/list'],
            'admin-views.order.distaptch_list' => ['admin/parcel/dispatch/searching_for_deliverymen', 'admin/parcel/dispatch/on_going'],
            'rental::admin.dashboard-rental' => ['admin/rental'],
            'rental::admin.trip.list' => ['admin/rental/trip'],
            'rental::admin.banner.list' => ['admin/rental/banner'],
            'rental::admin.cashback.list' => ['admin/rental/cashback'],
            'rental::admin.category.list' => ['admin/rental/category/list'],
            'rental::admin.brand.list' => ['admin/rental/brand/list'],
            'rental::admin.vehicle.create' => ['admin/rental/provider/vehicle/create'],
            'rental::admin.vehicle.list' => ['admin/rental/provider/vehicle/list'],
            'rental::admin.vehicle.review-list' => ['admin/rental/provider/vehicle/review-list'],
            'rental::admin.vehicle.bulk-import' => ['admin/rental/provider/vehicle/bulk-import'],
            'rental::admin.vehicle.bulk-export' => ['admin/rental/provider/vehicle/bulk-export'],
            'rental::admin.provider.new-request' => ['admin/rental/provider/new-requests'],
            'rental::admin.home-page-setup.vendor-registration' => ['admin/rental/settings/vendors-registration'],
            'rental::admin.provider.create' => ['admin/rental/provider/create'],
            'rental::admin.provider.list' => ['admin/rental/provider/list'],
            'rental::admin.provider.bulk-export' => ['admin/rental/provider/bulk-export'],
            'rental::admin.provider.bulk-import' => ['admin/rental/provider/bulk-import'],
            'rental::admin.home-page-setup.download-app' => ['admin/rental/settings'],
            'ride-share::admin.maps.fleet-map' => ['admin/ride-share/fleet-map/all-driver','admin/ride-share/fleet-map/driver-on-trip','admin/ride-share/fleet-map/driver-idle','admin/ride-share/fleet-map/all-customer'],
            'ride-share::admin.trip-management.index' => ['admin/ride-share/ride/list/all','admin/ride-share/ride/list/pending','admin/ride-share/ride/list/accepted','admin/ride-share/ride/list/ongoing','admin/ride-share/ride/list/completed','admin/ride-share/ride/list/cancelled'],
            'ride-share::admin.safety-alert.index' => ['admin/ride-share/safety-alert/list/customer','admin/ride-share/safety-alert/list/driver'],
            'ride-share::admin.business-management.business-setup.safety-precaution' => ['admin/business-settings/safety-precaution/safety-alert'],
            'ride-share::admin.business-management.business-setup.precautions' => ['admin/business-settings/safety-precaution/precaution'],
            'ride-share::admin.rider-management.rider.list' => ['admin/users/rider'],
            'ride-share::admin.rider-management.rider.index' => ['admin/users/rider/add'],
            'ride-share::admin.rider-management.rider.new' => ['admin/users/rider/new'],
            'ride-share::admin.rider-management.rider.deny' => ['admin/users/rider/deny'],
            'admin-views.report.admin-earning-report' => ['admin/transactions/report/admin-earning-report?tab=all','admin/transactions/report/admin-earning-report?tab=parcel'],
            'rental::admin.report.earning-report.partials.render._earning-transaction-table' => ['admin/transactions/report/admin-earning-report?tab=rental'],
            'rental::provider.report.earning-report.partials.render._earning-transaction-table' => ['admin/transactions/report/store-earning-report?tab=rental'],

            'service::admin.dashboard' => ['admin/service'],
            'service::admin.service.list' => ['admin/service/list'],
            'service::admin.service.index' => ['admin/service/add'],
            'service::admin.service.gallery' => ['admin/service/gallery'],
            'service::admin.service.bulk-import' => ['admin/service/bulk-import'],
            'service::admin.service.bulk-export' => ['admin/service/bulk-export'],
            'service::admin.service.request-list' => ['admin/service/request-list'],
            'service::admin.service.reviews-list' => ['admin/service/reviews'],
            'service::admin.service.service-request-list' => ['admin/service/service-request-list'],
            'service::admin.keyword-search-analytics' => ['admin/service/keyword-search-analytics'],
            'service::admin.customer-search-analytics' => ['admin/service/customer-search-analytics'],
            'service::admin.booking.list' => ['admin/service/booking/list'],
            'service::admin.booking.offline-payment-list' => ['admin/service/booking/offline-payment-list'],
            'service::admin.provider.list' => ['admin/service/provider/list'],
            'service::admin.provider.create' => ['admin/service/provider/create'],
            'service::admin.provider.request-list' => ['admin/service/provider/request-list', 'admin/service/provider/deny-requests'],
            'service::admin.provider.recommended' => ['admin/service/provider/recommended'],
            'service::admin.provider.bulk-import' => ['admin/service/provider/bulk-import'],
            'service::admin.provider.bulk-export' => ['admin/service/provider/bulk-export'],
            'service::admin.campaign.list' => ['admin/service/campaign/list'],
            'service::admin.campaign.create' => ['admin/service/campaign/create'],
            'service::admin.cashback.list' => ['admin/service/cashback'],
            'service::admin.custom-service.list' => ['admin/service/custom-request/list'],
            'service::admin.report.booking-report' => ['admin/service/report/booking-report'],
            'service::admin.report.earning-report.index' => ['admin/service/report/earning-report'],
            'service::admin.report.tax-report.provider-tax-report' => ['admin/service/report/provider-wise-taxes'],


            'admin-views.business-settings.settings.payment-index' => ['admin/business-settings/business-setup/payment'],
            'rental::admin.business-settings.booking' => ['admin/business-settings/business-setup/rental-booking'],
            'admin-views.business-settings.landing-page-settings.react-landing-page-footer' => ['admin/business-settings/pages/react-landing-page-settings/footer'],
            'admin-views.business-settings.landing-page-settings.react-landing-meta-data' => ['admin/business-settings/pages/react-landing-page-settings/meta-data'],
            'admin-views.business-settings.landing-page-settings.react-landing-page-download-rider-app' => ['admin/business-settings/pages/react-landing-page-settings/download-rider-app'],
            'admin-views.business-settings.landing-page-settings.admin-landing-testimonial' => ['admin/business-settings/pages/admin-landing-page-settings/testimonials'],
            'admin-views.business-settings.landing-page-settings.admin-meta-data' => ['admin/business-settings/pages/admin-landing-page-settings/meta-data'],
            'admin-views.business-settings.fcm-index' => ['admin/business-settings/fcm-index'],
            'admin-views.dashboard-grocery' => ['admin'],
            'admin-views.order.parcel-list' => ['admin/parcel/orders/all', 'admin/parcel/orders/pending', 'admin/parcel/orders/accepted', 'admin/parcel/orders/processing', 'admin/parcel/orders/item_on_the_way', 'admin/parcel/orders/delivered', 'admin/parcel/orders/canceled', 'admin/parcel/orders/failed'],
            'admin-views.report.disbursement-report' => ['admin/transactions/report/disbursement-report'],
            'rental::admin.business-settings.email-format-setting.admin-email-formats.provider-registration-format' => ['admin/business-settings/rental-email-setup/admin/provider-registration'],
            'service::admin.business-settings.email-format-setting.admin-email-formats.provider-registration-format' => ['admin/business-settings/service-email-setup/admin/provider-registration'],
        ];

        foreach ($array as $bladePath => $value) {
            foreach ($value as $uri) {
                $formattedRoutes=  $this->genetateRouteJsonFileFormate($formattedRoutes,$bladePath,$this->getRouteName($bladePath), $uri);
            }
        }
        return $formattedRoutes;
    }


    private function genetateRouteJsonFileFormate($formattedRoutes,$bladePath, $routeName, $uri) : array  {
        $bladePaths = is_array($bladePath) ? $bladePath : [null => $bladePath];

        foreach ($bladePaths as $moduleType => $path) {
            if (!$path) continue;

            if (strpos($path, '::') !== false) {
                $moduleName = explode('::', $path)[0];
                if (in_array($moduleName, self::NAMESPACE_MODULE_TYPES, true)) {
                    $moduleType = $moduleName;
                }
            }

            if($moduleType  == ""){
                $containsParcel = (
                    stripos($path, 'parcel') !== false ||
                    stripos($routeName, 'parcel') !== false ||
                    stripos($uri, 'parcel') !== false
                );
                if($containsParcel){
                    $moduleType='parcel';
                }
                $containsRental = (
                    stripos($path, 'rental') !== false ||
                    stripos($routeName, 'rental') !== false ||
                    stripos($uri, 'rental') !== false
                );
                if($containsRental){
                    $moduleType='rental';
                }
                if ($this->termMatches($uri . ' ' . $path, ['rider'])) {
                    $moduleType = 'ride-share';
                }
                if ($this->isPharmacyOnly($path, $routeName, $uri)) {
                    $moduleType = 'pharmacy';
                }
            }

            $keywords = $this->formatKeywords((string) $this->getTextDataFromBladeFile($path));

            if (strlen($keywords) > 3) {
                $formattedRoutes[] = [
                    'routeName'   => $routeName,
                    'URI'         => $uri,
                    'keywords'    => $keywords,
                    'bladePath'   => $path,
                    'moduleType'  => $moduleType  !== "" ? [$moduleType] : [],
                    'isModified'  => false,
                ];
            }
        }
        return $formattedRoutes;
    }

    private function applyNavTitleOverrides(array $routes): array
    {
        $overrides = $this->navTitleOverrides();

        foreach ($routes as &$route) {
            $uri = $route['URI'] ?? null;
            if ($uri !== null && isset($overrides[$uri])) {
                $route['routeName'] = $overrides[$uri];
            }
        }

        return $routes;
    }

    private function navTitleOverrides(): array
    {
        return [
            'admin/service/add'                  => 'Add new',
            'admin/service/list'                 => 'List',
            'admin/service/gallery'              => 'Service Gallery',
            'admin/service/request-list'         => 'New Service Request',
            'admin/service/service-request-list' => 'Customer Service Request',
            'admin/service/reviews'              => 'Review',
            'admin/service/bulk-import'          => 'Bulk import',
            'admin/service/bulk-export'          => 'Bulk export',

            'admin/service/provider/list'         => 'Providers list',
            'admin/service/provider/create'       => 'Add Provider',
            'admin/service/provider/request-list' => 'New Providers',
            'admin/service/provider/recommended'  => 'Recommended Provider',
            'admin/service/provider/bulk-import'  => 'Bulk import',
            'admin/service/provider/bulk-export'  => 'Bulk export',
            'admin' => 'Admin Dashboard',

            'admin/business-settings/business-setup/payment' => 'Payment Setup',
            'admin/business-settings/business-setup/rental-booking' => 'Rental Booking Settings',
            'admin/business-settings/pages/react-landing-page-settings/footer' => 'React Landing Footer',
            'admin/business-settings/pages/react-landing-page-settings/meta-data' => 'React Landing Meta Data',
            'admin/business-settings/pages/react-landing-page-settings/download-rider-app' => 'React Landing Download Rider App',
            'admin/business-settings/pages/admin-landing-page-settings/testimonials' => 'Admin Landing Testimonials',
            'admin/business-settings/pages/admin-landing-page-settings/meta-data' => 'Admin Landing Meta Data',
            'admin/business-settings/rental-email-setup/admin/provider-registration' => 'Rental Provider Registration Email',
            'admin/business-settings/service-email-setup/admin/provider-registration' => 'Service Provider Registration Email',
            'admin/order/list/all' => 'All Orders',
            'admin/order/list/scheduled' => 'Scheduled Orders',
            'admin/order/list/pending' => 'Pending Orders',
            'admin/order/list/accepted' => 'Accepted Orders',
            'admin/order/list/processing' => 'Processing Orders',
            'admin/order/list/item_on_the_way' => 'Orders On The Way',
            'admin/order/list/delivered' => 'Delivered Orders',
            'admin/order/list/canceled' => 'Canceled Orders',
            'admin/order/list/failed' => 'Failed Orders',
            'admin/order/list/refunded' => 'Refunded Orders',
            'admin/order/list/repeat' => 'Repeat Orders',
            'admin/parcel/orders/all' => 'Parcel All Orders',
            'admin/parcel/orders/pending' => 'Parcel Pending Orders',
            'admin/parcel/orders/accepted' => 'Parcel Accepted Orders',
            'admin/parcel/orders/processing' => 'Parcel Processing Orders',
            'admin/parcel/orders/item_on_the_way' => 'Parcel Orders On The Way',
            'admin/parcel/orders/delivered' => 'Parcel Delivered Orders',
            'admin/parcel/orders/canceled' => 'Parcel Canceled Orders',
            'admin/parcel/orders/failed' => 'Parcel Failed Orders',
        ];
    }

    private function getRouteName($actualRouteName){
        $routeNameParts = explode('.', $actualRouteName);
        if (count($routeNameParts) >= 2) {
            $lastPart = $routeNameParts[count($routeNameParts) - 1];
            $secondLastPart = $routeNameParts[count($routeNameParts) - 2];

            if (strtolower($lastPart) === 'index') {
                $lastPart = 'List';
            }

            $lastPartWords = explode(' ', str_replace(['_', '-'], ' ', $lastPart));
            $secondLastPartWords = explode(' ', str_replace(['_', '-'], ' ', $secondLastPart));
            $allWords = array_merge($secondLastPartWords, $lastPartWords);
            $uniqueWords = [];

            foreach ($allWords as $word) {
                $lowerWord = strtolower($word);
                if (empty($uniqueWords) || strtolower(end($uniqueWords)) !== $lowerWord) {
                    $uniqueWords[] = $word;
                }
            }

            if (count($uniqueWords) > 1 && strtolower($uniqueWords[0]) === strtolower(end($uniqueWords))) {
                array_shift($uniqueWords);
            }

            $uniqueWords = array_filter($uniqueWords, function ($word) {
                return strtolower($word) !== 'rental' && !str_contains($word, '::');
            });

            $routeName = ucwords(implode(' ', $uniqueWords));
        } else {
            $routeName = ucwords(str_replace(['.', '_', '-'], ' ', Str::afterLast($actualRouteName, '.')));
        }
        return $routeName;
    }
}
