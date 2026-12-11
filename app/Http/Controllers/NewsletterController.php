<?php
namespace App\Http\Controllers;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use App\Services\Marketing\NewsletterService;
class NewsletterController extends Controller
{
    public function newsLetterSubscribe(Request $request)
    {
        $emailCount = app(NewsletterService::class)->countByEmail($request->email);
        if ($emailCount) {
            Toastr::warning(translate('messages.Subscription exist'));
            return back();
        } else {
            app(NewsletterService::class)->createFromInput($request->all());
            Toastr::success(translate('Subscription successful'));
            return back();
        }
    }
}
