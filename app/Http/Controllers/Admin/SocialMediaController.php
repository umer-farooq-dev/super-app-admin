<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SocialMedia;
use App\Services\System\SocialMediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The social-media links on the business-settings pages (Phase 4 slice 3, doc section 45).
 *
 * The `SocialMedia` import is a **type hint only** — `edit()` keeps its signature for the reason
 * below — and the ratchet is about `Model::` static calls, not type hints.
 *
 * Four behaviours here look like bugs and are reproduced exactly, each pinned by a probe case
 * (section 45.1). Do not "fix" them in passing:
 *
 *  - `edit()` always answers `[]`, for every id. Its route parameter is `{social_medium}` while the
 *    signature says `$socialMedia`, so Laravel never binds the row and resolves an empty model from
 *    the container instead. `show()` is the method that actually returns a row.
 *  - `destroy()` does nothing at all and answers 200 with an empty body.
 *  - `store()` swallows the database error behind `{"error":1}` — that is what a missing `name`
 *    returns, not a validation message.
 *  - `fetch()` answers an empty 200 when the request is not ajax.
 */
class SocialMediaController extends Controller
{
    public function __construct(
        protected SocialMediaService $socialMediaService,
    ) {
    }

    public function index(): View
    {
        return view('admin-views.business-settings.social-media');
    }

    /** Routed and empty since before this refactor. */
    public function create(): void
    {
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $this->socialMediaService->upsertByName($request->only(['name', 'link']));

            return response()->json(['success' => 1]);
        } catch (\Exception) {
            return response()->json(['error' => 1]);
        }
    }

    public function show(mixed $socialMedia): JsonResponse
    {
        return response()->json($this->socialMediaService->find($socialMedia));
    }

    /** Answers an empty model whatever is asked for — see the class docblock. */
    public function edit(SocialMedia $socialMedia): JsonResponse
    {
        return response()->json($socialMedia);
    }

    public function update(Request $request, mixed $socialMedia): JsonResponse
    {
        $row = $this->socialMediaService->find($socialMedia);

        // Guarded as of section 49: a missing id used to answer 500. The refusal is the legacy list
        // dialect at 404, the same shape D-5 settled on for the other settings screens (§5 D2).
        if (! $row) {
            return response()->json(['errors' => [['code' => 'social_media', 'message' => translate('No data found')]]], 404);
        }

        $this->socialMediaService->update($row, $request->only(['name', 'link']));

        return response()->json();
    }

    /** Routed and empty since before this refactor. */
    public function destroy(SocialMedia $socialMedia): void
    {
    }

    public function fetch(Request $request): ?JsonResponse
    {
        if ($request->ajax()) {
            return response()->json($this->socialMediaService->getAllNewestFirst());
        }

        return null;
    }

    public function social_media_status_update(Request $request): JsonResponse
    {
        $this->socialMediaService->updateStatus($request['id'], $request['status']);

        return response()->json(['success' => 1], 200);
    }
}
