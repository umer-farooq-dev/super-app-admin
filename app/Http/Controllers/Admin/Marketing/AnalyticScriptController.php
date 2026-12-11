<?php

namespace App\Http\Controllers\Admin\Marketing;

use App\Http\Controllers\Controller;
use App\Library\AjaxResponse;
use App\Services\System\AnalyticScriptCheckService;
use Illuminate\Http\Request;
use Brian2694\Toastr\Facades\Toastr;
use App\Services\System\AnalyticScriptService;

class AnalyticScriptController extends Controller
{
    public function analyticSetup()
    {
        $analytics =  app(AnalyticScriptService::class)->listForSetup();
        $analyticsData = [];
        foreach ($analytics as $analytic) {
            $analyticsData[$analytic['type']] = $analytic;
        }
        $analyticsTools= app(AnalyticScriptService::class)->toolCatalog();
        return view('admin-views.business-settings.analytics.index', compact('analyticsData','analyticsTools'));
    }
    public function analyticUpdate(Request $request)
    {
         $analyticScriptsTypes = ['meta_pixel', 'linkedin_insight', 'tiktok_tag', 'snapchat_tag', 'twitter_tag', 'pinterest_tag', 'google_tag_manager', 'google_analytics'];
        if (!in_array($request->type, $analyticScriptsTypes)) {
            Toastr::error(translate('Update failed'));
            return back();
        }
        $script = app(AnalyticScriptService::class)->firstOrNewByType($request->type);
        $script->name =str_replace(' ', '_', ucwords(str_replace('_', ' ', $request['type'])));
        $script->type = $request->type;
        $script->script_id = $request->script_id;
        $script->save();
        Toastr::success(translate($request->type) . translate('Updated successfully'));
        return back();
    }

    public function analyticTest()
    {
        return view('admin-views.business-settings.analytics.test', [
            'analyticsTools' => app(AnalyticScriptService::class)->toolCatalog(),
            'is_demo' => getEnvMode() == 'demo',
        ]);
    }

    public function analyticTestRun()
    {
        if (getEnvMode() == 'demo') {
            return AjaxResponse::fail(translate('messages.Update option is disable for demo'));
        }

        $results = app(AnalyticScriptCheckService::class)->run();
        $states = collect($results)->pluck('state');

        if ($states->every(fn ($state) => $state === 'not_set')) {
            return AjaxResponse::fail(translate('No marketing tool ID is saved yet.'));
        }

        return AjaxResponse::success($states->contains('fail') ? null : translate('Every saved marketing tool ID looks right.'))
            ->fragment('#analytics-test-results', view('admin-views.business-settings.analytics.partials._test-results', [
                'analyticsTools' => app(AnalyticScriptService::class)->toolCatalog(),
                'results' => $results,
            ]));
    }

    public function analyticStatus(Request $request){
        $script = app(AnalyticScriptService::class)->findByType($request->type);
        if(!$script || !$script->script_id ){
            Toastr::error(translate('Please ensure you have filled in the' . translate($request->type) . '_script_ID.'));
            return back();
        }
        $script->is_active = !$script->is_active;
        $script->save();
        Toastr::success(translate(ucwords(str_replace('_', ' ', $request->type))) .' '. translate('messages.Turned') . ' '.($script->is_active ? translate('on') : translate('off')) .' '. translate('successfully'));
        return back();
    }

}
