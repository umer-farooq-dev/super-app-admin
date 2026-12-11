<?php

namespace App\Services\Customer;

use App\Models\Contact;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Contact-form messages on the admin customer screens (doc section 61).
 *
 * The list screen and its export spelled the same filter twice, byte for byte (422 characters,
 * diffed before sharing -- the §57.3 trap was a pair that differed by one line). One query method
 * now serves both; the only difference is paginate vs get, which is the callers'.
 */
class ContactService extends BaseService
{
    /** Newest first, narrowed by any of the posted words across name, subject and email. */
    private function query(?string $search): Builder
    {
        $key = explode(' ', $search ?? '');

        return Contact::latest()
            ->when($search, function ($query) use ($key) {
                $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('name', 'like', "%{$value}%")
                            ->orWhere('subject', 'like', "%{$value}%")
                            ->orWhere('email', 'like', "%{$value}%");
                    }
                });
            });
    }

    public function getAdminList(?string $search, array $paginate = []): LengthAwarePaginator
    {
        return $this->query($search)->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /** The export takes every match, not a page. */
    public function getForExport(?string $search): Collection
    {
        return $this->query($search)->get();
    }

    /** Serves the public contact form. See the note on `ContactController::store()`. */
    public function create(array $data): Contact
    {
        $contact = new Contact;
        $contact->name = $data['name'] ?? null;
        $contact->email = $data['email'] ?? null;
        $contact->mobile_number = $data['mobile_number'] ?? null;
        $contact->subject = $data['subject'] ?? null;
        $contact->message = $data['message'] ?? null;
        $contact->save();

        return $contact;
    }

    public function findOrFail(mixed $id): Contact
    {
        return Contact::findOrFail($id);
    }

    /** Recording the admin's feedback also marks the message seen. */
    public function saveFeedback(Contact $contact, ?string $feedback): bool
    {
        $contact->feedback = $feedback;
        $contact->seen = 1;

        return $contact->update();
    }

    /** The reply is stored as the subject and body that were actually sent. */
    public function storeReply(mixed $id, ?string $subject, ?string $body): void
    {
        Contact::where(['id' => $id])->update([
            'reply' => json_encode(['subject' => $subject, 'body' => $body]),
            'seen' => 1,
        ]);
    }

    public function delete(Contact $contact): bool
    {
        return (bool) $contact->delete();
    }
}
