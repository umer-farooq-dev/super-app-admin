<?php

namespace Modules\Classifieds\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Services\System\BusinessSettingService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Classifieds\Entities\ClassifiedAttribute;
use Modules\Classifieds\Entities\ClassifiedCategory;
use Modules\Classifieds\Entities\ClassifiedListing;

class ClassifiedsAdminController extends Controller
{
    public function index(Request $request)
    {
        $categories = ClassifiedCategory::with('attributes')->orderBy('sort_order')->get();
        $approvalFilter = $request->query('approval_status');

        $listings = ClassifiedListing::with(['category', 'user'])
            ->when($approvalFilter, fn ($q) => $q->where('approval_status', $approvalFilter))
            ->latest()
            ->paginate(20);

        $autoApprove = (int) (Helpers::get_business_settings('superapp_c2c_auto_approve') ?? 0);

        return view('classifieds::admin.index', compact('categories', 'listings', 'approvalFilter', 'autoApprove'));
    }

    public function toggleAutoApprove(Request $request)
    {
        app(BusinessSettingService::class)->saveValue(
            'superapp_c2c_auto_approve',
            $request->has('superapp_c2c_auto_approve') ? 1 : 0
        );
        Toastr::success(translate('messages.Classifieds moderation setting updated'));

        return back();
    }

    public function storeCategory(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:120',
            'vertical_type' => 'required|in:classifieds,cars,housing',
            'voice_prompt_key' => 'nullable|string|max:120',
            'sort_order' => 'nullable|integer|min:0',
            'icon' => 'nullable|image|max:2048',
        ]);

        $slug = Str::slug($request->name);
        if (ClassifiedCategory::where('slug', $slug)->exists()) {
            $slug .= '-' . time();
        }

        $icon = null;
        if ($request->hasFile('icon')) {
            $ext = $request->file('icon')->getClientOriginalExtension() ?: 'png';
            $icon = Helpers::upload('classifieds/categories/', $ext, $request->file('icon'));
        }

        ClassifiedCategory::create([
            'name' => $request->name,
            'slug' => $slug,
            'vertical_type' => $request->vertical_type,
            'icon' => $icon,
            'voice_prompt_key' => $request->voice_prompt_key,
            'sort_order' => (int) ($request->sort_order ?? 0),
            'status' => true,
        ]);

        Toastr::success(translate('messages.Category created'));

        return back();
    }

    public function storeAttribute(Request $request)
    {
        $request->validate([
            'classified_category_id' => 'required|exists:classified_categories,id',
            'name' => 'required|string|max:120',
            'field_type' => 'required|in:text,number,select,boolean',
            'options_csv' => 'nullable|string|max:1000',
            'is_required' => 'nullable|boolean',
        ]);

        $fieldKey = Str::snake($request->name);
        $options = $request->field_type === 'select' && $request->options_csv
            ? array_values(array_filter(array_map('trim', explode(',', $request->options_csv))))
            : null;

        ClassifiedAttribute::updateOrCreate(
            [
                'classified_category_id' => $request->classified_category_id,
                'field_key' => $fieldKey,
            ],
            [
                'name' => $request->name,
                'field_type' => $request->field_type,
                'options_json' => $options,
                'is_required' => $request->boolean('is_required'),
                'status' => true,
            ]
        );

        Toastr::success(translate('messages.Attribute saved'));

        return back();
    }

    public function updateApproval($id, $decision)
    {
        abort_unless(in_array($decision, ['approved', 'rejected', 'pending'], true), 404);
        $listing = ClassifiedListing::findOrFail($id);
        $listing->update(['approval_status' => $decision]);
        Toastr::success(translate('messages.Listing status updated'));

        return back();
    }

    public function destroyListing($id)
    {
        ClassifiedListing::findOrFail($id)->delete();
        Toastr::success(translate('messages.Listing deleted'));

        return back();
    }
}
