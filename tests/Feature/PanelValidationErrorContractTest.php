<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Http\Requests\Admin\UnitAddRequest;
use App\Http\Requests\Admin\ZipCodeAddRequest;
use App\Http\Requests\Vendor\Report\DateRangeRequest;
use App\Support\ApiEnvelope;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Locks the panel's validation-error contract, and locks the API envelope OUT of it.
 *
 * Panel forms must keep Laravel's own failure path. The temptation is to "upgrade" a panel
 * request to `App\Http\Requests\BaseRequest` for its rule helpers (phoneRule, imageRule, …) —
 * and it silently breaks inline field errors, because:
 *
 *   - both panel ajax layers send a JSON Accept header
 *     (ajax-framework.js "application/json, text/html"; status-toggle.js "application/json"),
 *     so `expectsJson()` is TRUE for every panel ajax submit;
 *   - `BaseRequest::failedValidation` therefore takes its envelope branch and returns
 *     `errors: [{code, message}]` — a LIST;
 *   - ajax-framework.js `showErrors()` iterates `errors` as a `{field: [messages]}` MAP and uses
 *     the key as the field name. Given a list, `field` is "0", "1", … and its numeric guard
 *     (`/^\d+$/.test(String(field)) ? null : findField(...)`) nulls the input — so the toast
 *     still appears and the inline highlight silently stops.
 *
 * The fix is to change nothing: panel requests extend plain `FormRequest`, and reuse comes from
 * the `App\Rules\*` statics instead of from `BaseRequest`. These tests make that permanent.
 *
 * See Documentation/architecture/panel-refactor-implementation.md §5 D2.
 */
class PanelValidationErrorContractTest extends TestCase
{
    /** Headers ajax-framework.js actually sends. */
    private const AJAX_HEADERS = [
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Ajax-Request' => '1',
        'Accept' => 'application/json, text/html',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(VerifyCsrfToken::class);

        Route::middleware('web')->post('__contract/panel-plain', fn (UnitAddRequest $request) => 'ok');
        Route::middleware('web')->post('__contract/panel-offcanvas', fn (ZipCodeAddRequest $request) => 'ok');
        Route::middleware('web')->post('__contract/api-envelope', fn (DateRangeRequest $request) => 'ok');
    }

    /**
     * The contract ajax-framework.js reads: 422, `errors` keyed by FIELD NAME, plus the
     * `ok`/`type`/`message` keys AjaxActionResponse::normalise() adds.
     */
    public function test_panel_form_request_on_ajax_returns_a_field_keyed_error_map(): void
    {
        $response = $this->postJson('/__contract/panel-plain', [], self::AJAX_HEADERS);

        $response->assertStatus(422);

        $body = $response->json();

        $this->assertIsArray($body['errors'] ?? null, 'panel ajax validation lost its errors key');
        $this->assertArrayHasKey('unit', $body['errors'], sprintf(
            'panel ajax errors must be keyed by field name for showErrors(); got keys: %s',
            implode(',', array_keys($body['errors']))
        ));
        $this->assertFalse(
            array_is_list($body['errors']),
            'panel ajax errors arrived as a LIST — showErrors() cannot place inline field errors from a list'
        );

        $this->assertSame(false, $body['ok'] ?? null, 'AjaxActionResponse::normalise() must mark the failure');
        $this->assertSame('error', $body['type'] ?? null);
        $this->assertNotEmpty($body['message'] ?? null, 'the toast needs a message');
    }

    /** The envelope must never reach a panel route. */
    public function test_panel_form_request_does_not_answer_in_the_api_envelope(): void
    {
        $body = $this->postJson('/__contract/panel-plain', [], self::AJAX_HEADERS)->json();

        $this->assertFalse(
            ApiEnvelope::isEnvelope($body),
            'a panel route answered in the API envelope — see §5 D2, panel requests must extend plain FormRequest'
        );
        $this->assertArrayNotHasKey('identical_code', $body);
        $this->assertArrayNotHasKey('content', $body);
    }

    /**
     * Why the above matters, demonstrated: the same ajax headers against a `BaseRequest` DO
     * produce the envelope. This is correct for api/* and wrong for the panel.
     */
    public function test_a_base_request_would_have_returned_the_envelope_instead(): void
    {
        $body = $this->postJson('/__contract/api-envelope', [], self::AJAX_HEADERS)->json();

        $this->assertArrayHasKey('identical_code', $body, 'BaseRequest no longer emits the envelope — API contract changed');
        $this->assertTrue(
            array_is_list($body['errors']),
            'BaseRequest errors are a {code,message} LIST; that is the shape panel JS cannot place'
        );
        $this->assertSame('unprocessable_entity_422', $body['identical_code']);
    }

    /**
     * `OffcanvasFormRequest` (Area, ZipCode, Weight, Dimension) has TWO paths, and which one runs
     * depends on whether the caller uses the newer ajax framework.
     *
     * Changed by d6fbe9763b "refactor(admin/dimension): use shared ajax forms": when the request
     * carries `AjaxActionResponse::HEADER` (`X-Ajax-Request`), the drawer now defers to Laravel's
     * own path and `AjaxActionResponse` normalises it — the same field-keyed shape every other
     * panel form uses. Only a caller WITHOUT that header still gets the legacy
     * `{errors: [{code, message}]}` list from `Helpers::error_processor()` at HTTP 200.
     *
     * Both are asserted so neither can drift unnoticed. Neither is the API envelope.
     */
    public function test_offcanvas_requests_follow_the_ajax_framework_when_it_is_used(): void
    {
        $body = $this->postJson('/__contract/panel-offcanvas', [], self::AJAX_HEADERS)->json();

        $this->assertFalse(
            array_is_list($body['errors']),
            'with X-Ajax-Request an off-canvas form must use the field-keyed map, like every other panel form'
        );
        $this->assertArrayHasKey('zone_id', $body['errors']);
        $this->assertSame(false, $body['ok'] ?? null);
        $this->assertSame('error', $body['type'] ?? null);
        $this->assertArrayNotHasKey('identical_code', $body);
    }

    /** The legacy drawer dialect, still live for callers that do not send X-Ajax-Request. */
    public function test_offcanvas_requests_keep_the_legacy_dialect_without_the_ajax_header(): void
    {
        $response = $this->postJson('/__contract/panel-offcanvas', [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept' => 'application/json',
        ]);

        $body = $response->json();

        $this->assertTrue(array_is_list($body['errors']), 'the legacy drawer handler reads errors as a list');
        $this->assertArrayHasKey('code', $body['errors'][0]);
        $this->assertArrayHasKey('message', $body['errors'][0]);
        $this->assertArrayNotHasKey('identical_code', $body, 'off-canvas is not the API envelope either');
    }

    /** ApiExceptionRenderer is registered globally; its `api/*` guard is what keeps panels out of it. */
    public function test_api_exception_renderer_ignores_panel_routes(): void
    {
        $request = \Illuminate\Http\Request::create('/admin/anything', 'POST');
        $request->headers->set('Accept', 'application/json');

        $this->assertNull(
            \App\Exceptions\ApiExceptionRenderer::render(new \RuntimeException('boom'), $request),
            'ApiExceptionRenderer must return null off api/*, or every panel ajax error becomes an envelope'
        );
    }
}
