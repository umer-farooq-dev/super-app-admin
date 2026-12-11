<?php

namespace App\Services\System;

use App\CentralLogics\Helpers;
use App\Models\ProCustomerFaq;
use App\Services\BaseService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ProCustomerFaqService extends BaseService
{
    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return ProCustomerFaq::where('status', 1)
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($group) use ($search) {
                    $group->where('question', 'like', "%{$search}%")
                        ->orWhere('answer', 'like', "%{$search}%");
                });
            })
            ->orderBy('priority')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    // ================================================================= the admin panel
    //
    // The additional-setup screen's FAQ list (doc section 72).
    //
    // `priority` is a dense 1..n ordering with no gaps, so every insert, move and delete shifts the
    // other rows. All three run in a transaction with `lockForUpdate()` on the row being changed,
    // because two admins reordering at once would otherwise leave duplicate priorities.

    /**
     * The admin FAQ list.
     *
     * **Not** `getList()`: that one shows the storefront only active FAQs and searches the stored
     * question and answer. This one lists every FAQ including the switched-off ones, keeps the
     * untranslated values so the edit modal can fill one input per locale, and searches the
     * translation rows as well -- an admin looking for an Arabic FAQ searches in Arabic.
     *
     * A search drops the priority ordering, because relevance order comes from the search scope.
     */
    public function adminList(?string $search): LengthAwarePaginator
    {
        return ProCustomerFaq::withoutGlobalScope('translate')
            ->with('translations')
            ->when($search, fn ($q) => $q->search($search, ['translations' => 'value'], ['question', 'answer']))
            ->when(! $search, fn ($q) => $q->orderBy('priority'))
            ->paginate(config('default_pagination'))
            ->withQueryString();
    }

    public function adminCount(): int
    {
        return ProCustomerFaq::count();
    }

    /**
     * One FAQ for the edit modal, with its translations grouped by locale.
     */
    public function adminFindForEdit(mixed $id): array
    {
        $faq = ProCustomerFaq::withoutGlobalScope('translate')->with('translations')->findOrFail($id);

        $translations = [];
        foreach ($faq->translations as $t) {
            $translations[$t->locale][$t->key] = $t->value;
        }

        return [
            'id' => $faq->id,
            'question' => $faq->getRawOriginal('question'),
            'answer' => $faq->getRawOriginal('answer'),
            'priority' => $faq->priority,
            'status' => $faq->status,
            'translations' => $translations,
        ];
    }

    /**
     * Check the posted FAQ, including the rule the field rules cannot express: a locale must supply
     * either both the question and the answer, or neither. Half a translation renders a FAQ with a
     * question and no answer.
     */
    public function adminValidate(Request $request): void
    {
        $validator = Validator::make($request->all(), [
            'question' => 'required|array',
            'question.0' => 'required|string|max:150',
            'question.*' => 'nullable|string|max:150',
            'answer' => 'required|array',
            'answer.0' => 'required|string|max:500',
            'answer.*' => 'nullable|string|max:500',
            'priority' => 'required|integer|min:1',
        ], [
            'question.0.required' => translate('messages.Default question is required'),
            'answer.0.required' => translate('messages.Default answer is required'),
            'question.*.max' => translate('messages.Question is too long.').' '.translate('messages.Character limit').': 150',
            'answer.*.max' => translate('messages.Answer is too long.').' '.translate('messages.Character limit').': 500',
        ]);

        $validator->after(function ($validator) use ($request) {
            $langs = $request->input('lang', ['default']);
            $questions = $request->input('question', []);
            $answers = $request->input('answer', []);

            foreach ($langs as $index => $lang) {
                if ($lang === 'default') {
                    continue;
                }

                $hasQuestion = trim((string) ($questions[$index] ?? '')) !== '';
                $hasAnswer = trim((string) ($answers[$index] ?? '')) !== '';

                // Both filled or both blank is fine; one of each is the error.
                if ($hasQuestion === $hasAnswer) {
                    continue;
                }

                $langName = Helpers::get_language_name($lang).' ('.strtoupper($lang).')';

                if (! $hasQuestion) {
                    $validator->errors()->add('question.'.$index, translate('messages.Question is required for').' '.$langName);
                }
                if (! $hasAnswer) {
                    $validator->errors()->add('answer.'.$index, translate('messages.Answer is required for').' '.$langName);
                }
            }
        });

        $validator->validate();
    }

    /**
     * Insert a FAQ at the asked-for position, pushing everything from there down.
     *
     * A position past the end is clamped to one past the last row, so there is never a gap.
     */
    public function adminCreate(Request $request): void
    {
        $defaultIndex = array_search('default', $request->lang ?? ['default']);

        DB::transaction(function () use ($request, $defaultIndex) {
            $count = ProCustomerFaq::count();
            $newPriority = (int) $request->priority;
            if ($newPriority > $count + 1) {
                $newPriority = $count + 1;
            }

            ProCustomerFaq::where('priority', '>=', $newPriority)->increment('priority');

            $faq = new ProCustomerFaq();
            $faq->question = $request->question[$defaultIndex] ?? $request->question[0];
            $faq->answer = $request->answer[$defaultIndex] ?? $request->answer[0];
            $faq->priority = $newPriority;
            $faq->status = 1;
            $faq->save();

            $this->adminSaveTranslations($request, $faq);
        });
    }

    /**
     * Change a FAQ, moving it in the order if the position changed.
     *
     * Moving up shifts the block between the two positions down by one and vice versa, so the
     * ordering stays dense. A position past the end is clamped to the last row -- not one past it,
     * unlike an insert.
     */
    public function adminUpdate(mixed $id, Request $request): void
    {
        $defaultIndex = array_search('default', $request->lang ?? ['default']);

        DB::transaction(function () use ($request, $id, $defaultIndex) {
            $faq = ProCustomerFaq::lockForUpdate()->findOrFail($id);
            $count = ProCustomerFaq::count();
            $oldPriority = (int) $faq->priority;
            $newPriority = (int) $request->priority;
            if ($newPriority > $count) {
                $newPriority = $count;
            }

            if ($newPriority < $oldPriority) {
                ProCustomerFaq::whereBetween('priority', [$newPriority, $oldPriority - 1])->where('id', '!=', $faq->id)->increment('priority');
            } elseif ($newPriority > $oldPriority) {
                ProCustomerFaq::whereBetween('priority', [$oldPriority + 1, $newPriority])->where('id', '!=', $faq->id)->decrement('priority');
            }

            $faq->question = $request->question[$defaultIndex] ?? $request->question[0];
            $faq->answer = $request->answer[$defaultIndex] ?? $request->answer[0];
            $faq->priority = $newPriority;
            $faq->save();

            $this->adminSaveTranslations($request, $faq);
        });
    }

    /**
     * The question and the answer are separate translation keys, each written from the raw stored
     * value so the default locale's row is the one just saved.
     */
    private function adminSaveTranslations(Request $request, ProCustomerFaq $faq): void
    {
        foreach ([
            'pro_faq_question' => 'question',
            'pro_faq_answer' => 'answer',
        ] as $keyData => $field) {
            Helpers::add_or_update_translations(
                request: $request,
                key_data: $keyData,
                name_field: $field,
                model_name: 'ProCustomerFaq',
                data_id: $faq->id,
                data_value: $faq->getRawOriginal($field),
            );
        }
    }

    public function adminSetStatus(mixed $id, mixed $status): void
    {
        $faq = ProCustomerFaq::findOrFail($id);
        $faq->status = (int) $status;
        $faq->save();
    }

    /**
     * Remove a FAQ and close the gap it leaves.
     */
    public function adminDelete(mixed $id): void
    {
        DB::transaction(function () use ($id) {
            $faq = ProCustomerFaq::lockForUpdate()->findOrFail($id);
            $deletedPriority = (int) $faq->priority;
            $faq->translations()->delete();
            $faq->delete();
            ProCustomerFaq::where('priority', '>', $deletedPriority)->decrement('priority');
        });
    }
}
