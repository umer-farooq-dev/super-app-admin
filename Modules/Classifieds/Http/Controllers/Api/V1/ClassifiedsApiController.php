<?php

namespace Modules\Classifieds\Http\Controllers\Api\V1;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Api\BaseApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Classifieds\Entities\ClassifiedCategory;
use Modules\Classifieds\Entities\ClassifiedListing;

class ClassifiedsApiController extends BaseApiController
{
    public function categories(Request $request): JsonResponse
    {
        $vertical = $request->query('vertical_type');

        $categories = ClassifiedCategory::with(['attributes' => fn ($q) => $q->where('status', true)])
            ->where('status', true)
            ->when($vertical, fn ($q) => $q->where('vertical_type', $vertical))
            ->orderBy('sort_order')
            ->get();

        return $this->responseFormatter(config('response.default_200'), [
            'categories' => $categories,
        ]);
    }

    public function listings(Request $request): JsonResponse
    {
        $listings = ClassifiedListing::with(['category:id,name,slug,vertical_type', 'user:id,f_name,l_name,phone,image'])
            ->where('approval_status', 'approved')
            ->where('status', 'active')
            ->when($request->query('category_id'), fn ($q, $catId) => $q->where('classified_category_id', $catId))
            ->when($request->query('vertical_type'), fn ($q, $v) => $q->whereHas('category', fn ($c) => $c->where('vertical_type', $v)))
            ->when($request->query('zone_id'), fn ($q, $z) => $q->where('zone_id', $z))
            ->when($request->query('min_price'), fn ($q, $min) => $q->where('price', '>=', (float) $min))
            ->when($request->query('max_price'), fn ($q, $max) => $q->where('price', '<=', (float) $max))
            ->when($request->query('is_negotiable') !== null, fn ($q) => $q->where('is_negotiable', (bool) $request->query('is_negotiable')))
            ->when($request->query('search'), fn ($q, $s) => $q->where(function ($sub) use ($s) {
                $sub->where('title', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%");
            }))
            ->orderByDesc('is_boosted')
            ->latest()
            ->paginate((int) $request->query('limit', 20));

        return $this->responseFormatter(config('response.default_200'), [
            'total_size' => $listings->total(),
            'limit' => $listings->perPage(),
            'offset' => $listings->currentPage(),
            'listings' => $listings->items(),
        ]);
    }

    public function show($id): JsonResponse
    {
        $listing = ClassifiedListing::with(['category.attributes', 'user:id,f_name,l_name,phone,image'])
            ->findOrFail($id);

        $listing->increment('views_count');

        return $this->responseFormatter(config('response.default_200'), [
            'listing' => $listing,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'classified_category_id' => 'required|exists:classified_categories,id',
            'title' => 'required|string|max:191',
            'description' => 'nullable|string|max:2000',
            'price' => 'required|numeric|min:0',
            'is_negotiable' => 'nullable|boolean',
            'condition' => 'nullable|in:new,used,refurbished',
            'zone_id' => 'nullable|integer',
            'latitude' => 'nullable|string|max:40',
            'longitude' => 'nullable|string|max:40',
            'address_text' => 'nullable|string|max:255',
            'attributes' => 'nullable',
            'voice_note' => 'nullable|file|mimes:mp3,ogg,wav,m4a,aac|max:10240',
            'video_file' => 'nullable|file|mimes:mp4,mov,webm|max:51200',
            'images.*' => 'nullable|image|max:5120',
        ]);

        $voiceNote = null;
        if ($request->hasFile('voice_note')) {
            $ext = $request->file('voice_note')->getClientOriginalExtension() ?: 'm4a';
            $voiceNote = Helpers::upload('classifieds/voice/', $ext, $request->file('voice_note'));
        }

        $videoFile = null;
        if ($request->hasFile('video_file')) {
            $ext = $request->file('video_file')->getClientOriginalExtension() ?: 'mp4';
            $videoFile = Helpers::upload('classifieds/videos/', $ext, $request->file('video_file'));
        }

        $images = [];
        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $img) {
                $ext = $img->getClientOriginalExtension() ?: 'jpg';
                $images[] = Helpers::upload('classifieds/images/', $ext, $img);
            }
        }

        $attributes = $request->input('attributes');
        if (is_string($attributes)) {
            $attributes = json_decode($attributes, true) ?: [];
        }

        $autoApprove = (int) (Helpers::get_business_settings('superapp_c2c_auto_approve') ?? 0) === 1;

        $listing = ClassifiedListing::create([
            'user_id' => $request->user()->id,
            'classified_category_id' => $request->classified_category_id,
            'zone_id' => $request->zone_id,
            'title' => $request->title,
            'description' => $request->description,
            'price' => $request->price,
            'is_negotiable' => $request->boolean('is_negotiable', true),
            'condition' => $request->input('condition', 'used'),
            'voice_note' => $voiceNote,
            'video_file' => $videoFile,
            'images_json' => $images,
            'attributes_json' => is_array($attributes) ? $attributes : [],
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'address_text' => $request->address_text,
            'approval_status' => $autoApprove ? 'approved' : 'pending',
            'status' => 'active',
        ]);

        return $this->responseFormatter(config('response.default_200'), [
            'listing' => $listing->load('category'),
        ]);
    }

    public function myListings(Request $request): JsonResponse
    {
        $listings = ClassifiedListing::with('category:id,name,slug,vertical_type')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate((int) $request->query('limit', 20));

        return $this->responseFormatter(config('response.default_200'), [
            'total_size' => $listings->total(),
            'listings' => $listings->items(),
        ]);
    }

    public function markSold(Request $request, $id): JsonResponse
    {
        $listing = ClassifiedListing::where('user_id', $request->user()->id)->findOrFail($id);
        $listing->update(['status' => 'sold']);

        return $this->responseFormatter(config('response.default_200'), ['listing' => $listing]);
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $listing = ClassifiedListing::where('user_id', $request->user()->id)->findOrFail($id);
        $listing->delete();

        return $this->responseFormatter(config('response.default_200'), ['deleted' => true]);
    }
}
