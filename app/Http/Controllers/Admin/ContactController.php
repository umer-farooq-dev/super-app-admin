<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ContactMessageExport;
use App\Http\Controllers\Controller;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\CustomerMessage;
use App\Rules\PhoneNumber;
use App\Services\Customer\ContactService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Contact-form messages (doc section 61).
 *
 * `store()` has **no route anywhere in the repo** — checked across `routes/`, so the public contact
 * form posts somewhere else. It is left in place as a deletion candidate (§14) rather than removed,
 * and its write goes through the service like everything else so this file carries no model import.
 */
class ContactController extends Controller
{
    public function __construct(
        protected ContactService $contactService,
    ) {
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'mobile_number' => PhoneNumber::rules(),
            'subject' => 'required',
            'message' => 'required',
            'email' => 'required|email:rfc,dns',
        ], [
            'mobile_number.required' => 'Mobile Number is Empty!',
            'subject.required' => ' Subject is Empty!',
            'message.required' => 'Message is Empty!',
        ]);

        $this->contactService->create($request->only(['name', 'email', 'mobile_number', 'subject', 'message']));

        return response()->json(['success' => 'Your Message Send Successfully']);
    }

    public function list(Request $request): View
    {
        return view('admin-views.contacts.list', [
            'contacts' => $this->contactService->getAdminList($request['search'], [
                'per_page' => config('default_pagination'),
                'page' => $request->input('page', 1),
            ]),
        ]);
    }

    public function exportList(Request $request)
    {
        $contacts = $this->contactService->getForExport($request['search']);

        $name = $request->type == 'csv' ? 'Contacts.csv' : 'Contacts.xlsx';

        return Excel::download(new ContactMessageExport($contacts, $request['search']), $name);
    }

    public function view($id): View
    {
        return view('admin-views.contacts.view', [
            'contact' => $this->contactService->findOrFail($id),
        ]);
    }

    public function update(Request $request, $id): RedirectResponse
    {
        $this->contactService->saveFeedback($this->contactService->findOrFail($id), $request->feedback);

        Toastr::success('Feedback  Update successfully!');

        return redirect()->route('admin.users.contact.contact-list');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->contactService->delete($this->contactService->findOrFail($request->id));

        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function send_mail(Request $request, $id): RedirectResponse
    {
        $contact = $this->contactService->findOrFail($id);

        if (! config('mail.status')) {
            Toastr::error(translate('messages.Mail is disabled in the configuration'));

            return back();
        }

        try {
            SendMailNotification::to(
                $contact['email'],
                new CustomerMessage($request['mail_body'], $contact->name, $request['subject']),
            );

            $this->contactService->storeReply($id, $request['subject'], $request['mail_body']);
        } catch (\Exception $exception) {
            Toastr::error(translate('Invalied Email Id!'));

            return back();
        }

        Toastr::success('Mail sent successfully!');

        return back();
    }
}
