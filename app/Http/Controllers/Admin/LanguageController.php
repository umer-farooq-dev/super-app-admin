<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LanguageAddRequest;
use App\Services\System\LanguageService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use App\Services\System\BusinessSettingService;

/**
 * The admin Language screens (doc section 70).
 *
 * `LanguageService` holds the two stores these screens keep in step -- the `system_language`
 * business setting and the `resources/lang/{code}/messages.php` files -- and every path that
 * touches the filesystem. What is left here is reading the query string, choosing a response
 * shape, and the session switch when the admin changes their own locale.
 *
 * The write endpoints answer JSON `{message}` with a real status code (422 on a refusal), not the
 * panel's usual redirect-with-toastr, because the translate screen saves rows over fetch(). Doc
 * section 5 D2: that is this screen's dialect and it stays.
 */
class LanguageController extends Controller
{
    public function __construct(
        protected LanguageService $languageService,
    ) {
    }

    public function index()
    {
        $languages = $this->languageService->listForIndex();

        $default = null;
        foreach ($languages as $language) {
            if ($language['default']) {
                $default = $language;
                break;
            }
        }

        return view('admin-views.business-settings.language.index', [
            'languages' => $languages,
            'summary' => [
                'total' => count($languages),
                'active' => count(array_filter($languages, fn ($language) => $language['status'])),
                'inactive' => count(array_filter($languages, fn ($language) => ! $language['status'])),
                'default' => $default,
            ],
        ]);
    }

    public function store(LanguageAddRequest $request)
    {
        $result = $this->languageService->add($request->code, $request->direction);

        $result['ok'] ? Toastr::success($result['message']) : Toastr::error($result['message']);

        return back();
    }

    public function update_status(Request $request)
    {
        $request->validate(['code' => 'required|string']);

        // The default locale cannot be switched off. `{error: 403}` at HTTP 200 is what the
        // screen's JS reads; it is not the panel's usual shape and it is not changed here.
        if (! $this->languageService->toggleStatus($request['code'])['ok']) {
            return response()->json(['error' => 403]);
        }
    }

    public function update_default_status(Request $request)
    {
        $request->validate(['code' => 'required|string']);

        if (! $this->languageService->makeDefault($request['code'])['ok']) {
            Toastr::warning(translate('messages.You can not change the default status of this language'));

            return back();
        }

        $this->switchSessionLocale($request['code']);
        Toastr::success('Default Language Changed!');

        return back();
    }

    public function update(Request $request)
    {
        $this->languageService->rename($request['old_code'], $request['code'], $request['direction']);

        Toastr::success('Language updated!');

        return back();
    }

    public function translate(Request $request, $lang)
    {
        // Same guard the write endpoints use: {lang} is concatenated into a
        // filesystem path, so an unconfigured code must never reach include().
        $path = $this->languageService->filePath($lang);
        if (! $path) {
            Toastr::error(translate('messages.Invalid language selected'));

            return redirect()->route('admin.business-settings.language.index');
        }

        // The file holds only the keys it has been worked on with, and English gains new ones
        // continuously. A key with no row here cannot be listed, searched for or saved, so top the
        // file up first -- see LanguageService::syncWithMaster().
        $this->languageService->syncWithMaster($path, $lang);

        $searchTerm = trim((string) $request->query('search', ''));
        $status = in_array($request->query('status'), ['translated', 'pending'], true)
            ? $request->query('status')
            : 'all';

        $default_limit = (int) config('default_pagination', 25) ?: 25;
        $limit = (int) $request->query('limit', $default_limit);
        if (! in_array($limit, LanguageService::PER_PAGE_OPTIONS, true)) {
            $limit = $default_limit;
        }

        $filtered = $this->languageService->translateRows($path, $lang, $status, $searchTerm);
        $result_count = count($filtered['rows']);

        $full_data = $this->convertArrayToCollection($lang, $filtered['rows'], $limit);
        $full_data->through(fn ($value, $key) => $this->languageService->presentRow($lang, $key, $value));

        return view('admin-views.business-settings.language.translate', [
            'lang' => $lang,
            'full_data' => $full_data,
            'stats' => $filtered['stats'],
            'status' => $status,
            'searchTerm' => $searchTerm,
            'limit' => $limit,
            'direction' => $this->languageService->direction($lang),
            'result_count' => $result_count,
        ]);
    }

    public function convertArrayToCollection($lang, $items, $perPage = null, $page = null, $options = [])
    {
        $page = $page ?: (Paginator::resolveCurrentPage() ?: 1);
        $items = $items instanceof Collection ? $items : Collection::make($items);
        $options = [
            'path' => route('admin.business-settings.language.translate', [$lang]),
            'pageName' => 'page',
        ];

        return new LengthAwarePaginator($items->forPage($page, $perPage), $items->count(), $perPage, $page, $options);
    }

    public function translate_key_remove(Request $request, $lang): JsonResponse
    {
        return $this->onLanguageFile($lang, fn ($path) => $this->languageService->removeKey($path, $this->requestedKey($request)));
    }

    public function translate_submit(Request $request, $lang): JsonResponse
    {
        return $this->onLanguageFile($lang, fn ($path) => $this->languageService->saveKey(
            $path, $lang, $this->requestedKey($request), $request->post('value')
        ));
    }

    public function translate_bulk_submit(Request $request, $lang): JsonResponse
    {
        // Payload arrives as JSON, not form-encoded: keys are free-form English phrases and some
        // contain characters form encoding mangles.
        return $this->onLanguageFile($lang, fn ($path) => $this->languageService->saveKeys(
            $path, $lang, $request->json('translations')
        ));
    }

    public function auto_translate(Request $request, $lang): JsonResponse
    {
        return $this->onLanguageFile($lang, fn ($path) => $this->languageService->autoTranslateKey(
            $path, $lang, $this->requestedKey($request)
        ));
    }

    /**
     * The four JSON endpoints all start the same way: refuse an unconfigured locale, then hand the
     * resolved path to the service, which answers `{code, body}`.
     */
    private function onLanguageFile($lang, callable $work): JsonResponse
    {
        $path = $this->languageService->filePath($lang);

        if (! $path) {
            return response()->json(['message' => 'Invalid language'], 422);
        }

        $result = $work($path);

        return response()->json($result['body'], $result['code']);
    }

    /**
     * Reads the posted key from the body only, and never as an array:
     * "key[]=x" made the old (string) cast raise an Array to string
     * conversion error instead of the 422 the caller expects.
     */
    private function requestedKey(Request $request): string
    {
        $key = $request->post('key');

        return is_scalar($key) ? (string) $key : '';
    }

    public function auto_translate_all(Request $request, $lang): JsonResponse
    {
        try {
            // {lang} reaches the filesystem here too, including the
            // new-messages.php scratch file this endpoint writes.
            $path = $this->languageService->filePath($lang);
            if (! $path) {
                return response()->json(['message' => 'Invalid language', 'data' => 'error'], 422);
            }

            if ($lang === 'en') {
                return response()->json([
                    'message' => translate('All data is translated'), 'data' => 'success',
                ]);
            }

            return response()->json($this->languageService->autoTranslateBatch(
                $path, $lang, max((int) $request->query('translating_count'), 1)
            ));
        } catch (\Exception $exception) {
            return response()->json([
                'message' => $exception->getMessage(), 'data' => 'error',
            ]);
        }
    }

    public function delete($lang)
    {
        if (! $this->languageService->remove($lang)['ok']) {
            Toastr::error(translate('messages.Default language cannot be deleted'));

            return back();
        }

        Toastr::success('Removed Successfully!');

        return back();
    }

    public function lang($local)
    {
        $this->switchSessionLocale($local);

        return redirect()->back();
    }

    /**
     * Point this admin's session at a locale, and reload the translation cache so the next page
     * renders in it.
     */
    private function switchSessionLocale(string $locale): void
    {
        $direction = $this->languageService->sessionDirection($locale);

        session()->forget('language_settings');
        app(BusinessSettingService::class)->findSystemLanguage('language_settings');
        session()->put('local', $locale);
        session()->put('site_direction', $direction);
    }
}
