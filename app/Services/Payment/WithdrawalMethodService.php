<?php

namespace App\Services\Payment;

use App\Models\WithdrawalMethod;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class WithdrawalMethodService extends BaseService
{
    /** The admin catalogue, with how many requests and payees each method carries. */
    public function getAdminList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $search = $filters['search'] ?? null;

        return WithdrawalMethod::when($search !== null, fn ($query) => $query
            ->where(function ($group) use ($search) {
                foreach (explode(' ', (string) $search) as $term) {
                    $group->where('method_name', 'LIKE', '%'.$term.'%');
                }
            }))
            ->withCount([
                'withdrawRequests as requests_count' => fn ($query) => $query->where('type', '!=', 'disbursement'),
                'disbursementMethod as payees_count',
            ])
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * Method counts by state for the summary strip. One grouped query rather than a count() per
     * tile; it describes every method, so it ignores the search box -- the count badge on the
     * table is what tracks that.
     */
    public function adminSummary(): array
    {
        $byStatus = WithdrawalMethod::selectRaw('is_active, COUNT(*) as methods')
            ->groupBy('is_active')
            ->pluck('methods', 'is_active');

        return [
            'total' => (int) $byStatus->sum(),
            'active' => (int) ($byStatus[1] ?? 0),
            'inactive' => (int) ($byStatus[0] ?? 0),
            'default' => WithdrawalMethod::where('is_default', 1)->value('method_name'),
        ];
    }

    /**
     * The admin form's `method_fields` payload: one entry per posted field row.
     *
     * `is_required` arrives as a sparse checkbox array, so a row is required only when its own
     * index is present -- which is why this reads `isset($data['is_required'][$key])` rather than
     * counting the array.
     */
    public function fieldsFromForm(array $data): array
    {
        $fields = [];

        foreach ($data['field_name'] ?? [] as $key => $name) {
            $fields[] = [
                'input_type' => ($data['field_type'] ?? [])[$key] ?? null,
                'input_name' => strtolower(str_replace(' ', '_', $name)),
                'placeholder' => ($data['placeholder_text'] ?? [])[$key] ?? null,
                'is_required' => isset($data['is_required'][$key]) ? 1 : 0,
            ];
        }

        return $fields;
    }

    /**
     * Save a method by name, and decide whether it becomes the default.
     *
     * The very first method is forced default -- `$count == 0` -- so the panel is never left with
     * a catalogue and no default. Kept exactly, including the original's loose
     * `(... || $count == 0) == '1'` spelling, which reduces to the same thing.
     */
    public function createOrUpdateByName(array $data): WithdrawalMethod
    {
        $wantsDefault = ! empty($data['is_default']);
        $count = WithdrawalMethod::count();

        $method = WithdrawalMethod::updateOrCreate(
            ['method_name' => $data['method_name'] ?? null],
            [
                'method_fields' => $this->fieldsFromForm($data),
                'is_default' => ($wantsDefault || $count == 0) ? 1 : 0,
            ]
        );

        if (($data['is_default'] ?? null) == '1') {
            WithdrawalMethod::where('id', '!=', $method->id)->update(['is_default' => 0]);
        }

        return $method;
    }

    public function updateFromForm(WithdrawalMethod $method, array $data): WithdrawalMethod
    {
        $method->method_name = $data['method_name'] ?? null;
        $method->method_fields = $this->fieldsFromForm($data);
        $method->is_default = ($data['is_default'] ?? null) == '1' ? 1 : 0;
        $method->save();

        if (($data['is_default'] ?? null) == '1') {
            WithdrawalMethod::where('id', '!=', $method->id)->update(['is_default' => 0]);
        }

        return $method;
    }

    /** Null and 0 both mean inactive here, which is why this is not a plain `! $is_active`. */
    public function toggleActive(WithdrawalMethod $method): bool
    {
        $method->is_active = ($method->is_active == 0 || $method->is_active === null) ? 1 : 0;

        return $method->save();
    }

    /**
     * Make one method the default.
     *
     * Answers false when it already was, and then changes nothing -- see doc section 50.1 for what
     * this used to do instead.
     */
    public function makeDefault(WithdrawalMethod $method): bool
    {
        if ($method->is_default == 1) {
            return false;
        }

        WithdrawalMethod::where('id', '!=', $method->id)->update(['is_default' => 0]);
        WithdrawalMethod::where('id', $method->id)->update(['is_default' => 1]);

        return true;
    }

    public function delete(mixed $id): int
    {
        return WithdrawalMethod::where('id', $id)->delete();
    }

    public function find(mixed $id): ?WithdrawalMethod
    {
        return WithdrawalMethod::find($id);
    }

    /** One active method, for the panel's method picker. */
    public function findActive(mixed $id): ?WithdrawalMethod
    {
        return WithdrawalMethod::ofStatus(1)->where('id', $id)->first();
    }

    public function getActiveList(array $paginate = []): LengthAwarePaginator
    {
        return WithdrawalMethod::where('is_active', 1)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * Every active method, unpaginated — the vendor wallet-method picker renders them all in a
     * select, so paginating would silently hide any beyond the first page.
     */
    public function getActiveAll(): Collection
    {
        return WithdrawalMethod::where('is_active', 1)->get();
    }
}
