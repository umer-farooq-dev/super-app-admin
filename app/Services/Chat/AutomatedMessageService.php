<?php

namespace App\Services\Chat;

use App\Models\AutomatedMessage;
use App\Services\BaseService;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Services\System\TranslationService;

class AutomatedMessageService extends BaseService
{
    /** The row plus its raw translation rows — what the admin edit partial renders. */
    public function findWithTranslations(mixed $id): ?AutomatedMessage
    {
        return AutomatedMessage::withoutGlobalScope('translate')->with('translations')->find($id);
    }

    public function find(mixed $id): AutomatedMessage
    {
        return AutomatedMessage::findOrFail($id);
    }

    /**
     * `$data['message']` is the whole posted array and `$data['lang']` its locale labels; the row
     * stores whichever one is labelled `default`, and the rest become translation rows.
     */
    public function create(array $data): AutomatedMessage
    {
        $message = new AutomatedMessage;
        $message->message = $this->defaultValue($data);
        $message->save();

        $this->syncTranslations($data, $message);

        return $message;
    }

    public function update(AutomatedMessage $message, array $data): AutomatedMessage
    {
        $message->message = $this->defaultValue($data);
        $message->save();

        $this->syncTranslations($data, $message);

        return $message;
    }

    public function updateStatus(AutomatedMessage $message, mixed $status): bool
    {
        $message->status = $status;

        return $message->save();
    }

    /** The translation rows go first: nothing else cleans them up. */
    public function delete(AutomatedMessage $message): bool
    {
        $message->translations()->delete();

        return (bool) $message->delete();
    }

    /**
     * `array_search('default', $lang)` kept as it was, including that it answers `false` when no
     * locale is labelled `default` — `$message[false]` then reads index 0, which is what the
     * screens have always done.
     */
    private function defaultValue(array $data): mixed
    {
        return ($data['message'] ?? [])[array_search('default', $data['lang'] ?? [])] ?? null;
    }

    private function syncTranslations(array $data, AutomatedMessage $message): void
    {
        app(TranslationService::class)->addOrUpdate(
            $data, 'message', 'message', 'AutomatedMessage', $message->id, $message->message
        );
    }

    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return AutomatedMessage::where('status', 1)
            ->orderByDesc('id')
            ->select(['id', 'message'])
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getRiderFaqList(array $paginate = []): LengthAwarePaginator
    {
        return AutomatedMessage::rider()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getRiderFaqs(): mixed
    {
        return AutomatedMessage::rider()->active()->get();
    }

    public function findForRider(mixed $questionId): ?AutomatedMessage
    {
        return AutomatedMessage::rider()->active()->where('id', $questionId)->first();
    }

    // ------------------------------------------------------ the rider Q&A screen on the panel

    /**
     * The rider chatting-setup list.
     *
     * The search clause is **grouped**, which the screen's own was not: it read
     * `rider()->where('question', 'LIKE', …)->orWhere('message', 'LIKE', …)`, and `AND` binds
     * tighter than `OR`, so the SQL meant
     * `(question_for = 'rider' AND question LIKE ?) OR (message LIKE ?)` -- a customer row whose
     * answer matched came back on the rider screen. Measured: searching `a` returned 15 rows,
     * 3 of them customer.
     */
    public function getRiderPanelList(?string $search = null): mixed
    {
        return AutomatedMessage::rider()
            ->when($search, fn ($query) => $query->where(fn ($group) => $group
                ->where('question', 'LIKE', "%{$search}%")
                ->orWhere('message', 'LIKE', "%{$search}%")))
            ->get();
    }

    /** A rider Q&A by id, or null -- the screen answers "Q & A not found" rather than a 404. */
    public function findRider(mixed $id): ?AutomatedMessage
    {
        return AutomatedMessage::rider()->find($id);
    }

    /**
     * The rider form posts one `question` and one `answer`, both plain strings -- it has no locale
     * tabs, so this is not `create()`, which expects the translated `message[]` / `lang[]` pair.
     */
    public function createRiderQa(array $data): AutomatedMessage
    {
        return AutomatedMessage::create([
            'question_for' => 'rider',
            'question' => $data['question'] ?? null,
            'message' => $data['answer'] ?? null,
            'status' => 1,
        ]);
    }

    public function updateRiderQa(AutomatedMessage $message, array $data): bool
    {
        return $message->update([
            'question' => $data['question'] ?? null,
            'message' => $data['answer'] ?? null,
        ]);
    }

    /** The admin automated-message list, searched word by word. */
    public function panelListQuery(array $keywords): mixed
    {
        return AutomatedMessage::latest()
            ->when($keywords, function ($query) use ($keywords) {
                foreach ($keywords as $word) {
                    $query->where('message', 'like', "%{$word}%");
                }
            });
    }
}
