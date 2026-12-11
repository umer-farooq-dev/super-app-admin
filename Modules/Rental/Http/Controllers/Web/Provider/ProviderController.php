<?php

namespace Modules\Rental\Http\Controllers\Web\Provider;

use App\Models\EmployeeRole;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Entities\VehicleBrand;
use Modules\Rental\Entities\VehicleCategory;
use Modules\Rental\Entities\VehicleReview;
use Modules\Rental\Exports\VehicleBrandExport;
use Modules\Rental\Exports\VehicleCategoryExport;
use Modules\Rental\Http\Requests\Admin\RentalProviderOptionsRequest;
use Modules\Rental\Services\RentalProviderSettingsService;
use Modules\Rental\Http\Requests\Vendor\Store\ProviderSetupRequest;
use App\Services\Store\StoreService;
use App\Services\Vendor\EmployeeRoleService;
use App\Support\Vendor\StoreContext;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProviderController extends Controller
{
    private VehicleCategory $category;
    private VehicleBrand $brand;
    private VehicleReview $vehicleReview;
    private EmployeeRole $employeeRole;

    public function __construct(VehicleCategory $category, VehicleBrand $brand, VehicleReview $vehicleReview, EmployeeRole $employeeRole)
    {
        $this->category = $category;
        $this->brand = $brand;
        $this->vehicleReview = $vehicleReview;
        $this->employeeRole = $employeeRole;
    }

    /**
     * Provider Setup (Figma 28792:15994) saves in one form: general setup, both rental flows, the
     * central duration & distance limits and the meta data.
     */
    public function updateSetup(ProviderSetupRequest $request): RedirectResponse
    {
        $store = StoreContext::requireStore();

        $store->schedule_order = $request->boolean('schedule_order');
        $store->gst = json_encode(['status' => $request->boolean('gst_status') ? 1 : null, 'code' => $request->input('gst')]);
        $store->pickup_zone_id = json_encode(array_map('intval', (array) $request->input('pickup_zones', [])));
        $store->delivery_time = $request->input('minimum_delivery_time').'-'.$request->input('maximum_delivery_time').' '.$request->input('delivery_time_type');
        $store->save();

        $settings = app(RentalProviderSettingsService::class);
        $settings->save($store, $request->rentalOptions());
        $settings->saveTripLimits($store, (array) $request->input('trip_limits', []));

        app(StoreService::class)->updateMetaData($store, $request->all() + [
            'meta_image_file' => $request->file('meta_image'),
            'all' => $request->all(),
        ]);

        Toastr::success(translate('messages.successfully_updated'));

        return back();
    }

    /** The provider's own driver-driven / self-driven switches, for the store selected in the panel. */
    public function updateRentalOptions(RentalProviderOptionsRequest $request): RedirectResponse
    {
        $store = StoreContext::requireStore();

        app(RentalProviderSettingsService::class)->save($store, $request->settings());
        Toastr::success(translate('messages.successfully_updated'));

        return back();
    }

    /**
     * @param Request $request
     * @return View|Application|Factory
     */
    public function categoryList(Request $request): View|Application|Factory
    {
        $categories = $this->category
            ->withStorage()
            ->when($request->filled('search'), function ($query) use ($request) {
                $keys = explode(' ', $request->input('search'));
                $query->where(function ($subQuery) use ($keys) {
                    foreach ($keys as $key) {
                        $subQuery->where('name', 'LIKE', '%' . $key . '%');
                    }
                });
            })
            ->ofStatus(1)
            ->latest()
            ->paginate(config('default_pagination'));

        return view('rental::provider.category.list', compact('categories'));
    }

    /**
     * @param Request $request
     * @return BinaryFileResponse
     */
    public function categoryExport(Request $request): BinaryFileResponse
    {
        $categories = $this->category
            ->when($request->filled('search'), function ($query) use ($request) {
                $keys = explode(' ', $request->input('search'));
                $query->where(function ($subQuery) use ($keys) {
                    foreach ($keys as $key) {
                        $subQuery->where('name', 'LIKE', '%' . $key . '%');
                    }
                });
            })
            ->ofStatus(1)
            ->latest()->get();

        $data = [
            'data' => $categories,
            'search' => $request['search'] ?? null,
        ];

        if ($request['type'] == 'csv') {
            return Excel::download(new VehicleCategoryExport($data), 'Categories.csv');
        }
        return Excel::download(new VehicleCategoryExport($data), 'Categories.xlsx');
    }

    /**
     * @param Request $request
     * @return View|Application|Factory
     */
    public function brandList(Request $request): View|Application|Factory
    {
        $brands = $this->brand
            ->withStorage()
            ->when($request->filled('search'), function ($query) use ($request) {
                $keys = explode(' ', $request->input('search'));
                $query->where(function ($subQuery) use ($keys) {
                    foreach ($keys as $key) {
                        $subQuery->where('name', 'LIKE', '%' . $key . '%');
                    }
                });
            })
            ->ofStatus(1)
            ->latest()
            ->paginate(config('default_pagination'));

        return view('rental::provider.brand.list', compact('brands'));
    }

    /**
     * @param Request $request
     * @return BinaryFileResponse
     */
    public function brandExport(Request $request): BinaryFileResponse
    {
        $brands = $this->brand
            ->when($request->filled('search'), function ($query) use ($request) {
                $keys = explode(' ', $request->input('search'));
                $query->where(function ($subQuery) use ($keys) {
                    foreach ($keys as $key) {
                        $subQuery->where('name', 'LIKE', '%' . $key . '%');
                    }
                });
            })
            ->ofStatus(1)
            ->latest()->get();

        $data = [
            'data' => $brands,
            'search' => $request['search'] ?? null,
        ];

        if ($request['type'] == 'csv') {
            return Excel::download(new VehicleBrandExport($data), 'Brands.csv');
        }
        return Excel::download(new VehicleBrandExport($data), 'Brands.xlsx');
    }

    /**
     * @param Request $request
     * @return Renderable
     */
    public function reviews(Request $request): Renderable
    {
        $providerId = StoreContext::id();
        $reviews = $this->vehicleReview
            ->with(['vehicle.storage', 'customer.storage'])
            ->where('provider_id', $providerId)
            ->when($request->has('search'), function ($query) use ($request) {
                $keys = explode(' ', $request['search'] ?? '');
                foreach ($keys as $key) {
                    $query->where(function ($query) use ($key) {
                        $query->orWhere('comment', 'LIKE', '%' . $key . '%')
                            ->orWhere('reply', 'LIKE', '%' . $key . '%')
                            ->orWhereHas('customer', function ($customerQuery) use ($key) {
                                $customerQuery->where('f_name', 'LIKE', '%' . $key . '%')
                                    ->orWhere('l_name', 'LIKE', '%' . $key . '%')
                                    ->orWhere('phone', 'LIKE', '%' . $key . '%');
                            })
                            ->orWhereHas('vehicle', function ($vehicleQuery) use ($key) {
                                $vehicleQuery->where('name', 'LIKE', '%' . $key . '%');
                            });
                    });
                }
            })
            ->latest()->paginate(config('default_pagination'));
        return view('rental::provider.review.list', compact('reviews'));
    }

    /**
     * @param Request $request
     * @param $id
     * @return RedirectResponse
     */
    public function reviewReply(Request $request, $id): \Illuminate\Http\RedirectResponse
    {
        $request->validate([
            'reply' => 'required|max:65000',
        ]);

        $review = $this->vehicleReview->where('provider_id', StoreContext::id())->findOrFail($id);
        $review->reply = $request->reply;
        $review->replied_at = now();
        $review->save();

        Toastr::success(translate('messages.Review reply updated'));
        return back();
    }

    /**
     * @param Request $request
     * @return Factory|View|Application
     */
    public function role(Request $request):Factory|View|Application
    {
        $key = explode(' ', $request['search'] ?? '');
        $roles = $this->employeeRole->where('store_id',StoreContext::id())->orderBy('name')
            ->when( $request['search'] , function($query) use($key){
                $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('name', 'like', "%{$value}%");
                    }
                });
            }
            )
            ->paginate(config('default_pagination'));

        return view('rental::provider.employee.list', compact('roles'));
    }

    /**
     * @param $id
     * @return View|Application|Factory
     */
    public function update($id): View|Application|Factory
    {
        // Roles belong to the vendor, not one store (same lookup as the core role edit): a role
        // the vendor does not own is a 404, not a null handed to the view.
        $role = app(EmployeeRoleService::class)->findForVendorOrFail($id, StoreContext::vendorId());

        return view('rental::provider.employee.edit',compact('role'));
    }
}
