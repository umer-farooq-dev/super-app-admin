<?php

namespace App\Services\Payment;

use App\Models\OfflinePaymentMethod;
use App\Services\BaseService;
use Illuminate\Pagination\LengthAwarePaginator;

class OfflinePaymentMethodService extends BaseService
{
    /** The admin list: status tab, name search, newest first, query string preserved. */
    public function getAdminList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $status = $filters['status'] ?? null;
        $search = $filters['search'] ?? null;

        return OfflinePaymentMethod::when($status === 'active', fn ($query) => $query->where('status', 1))
            ->when($status === 'inactive', fn ($query) => $query->where('status', 0))
            ->when($search, fn ($query) => $query->where('method_name', 'like', "%{$search}%"))
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate))
            ->withQueryString();
    }

    /** All / active / inactive for the status strip — one grouped query, not three counts. */
    public function adminStatusCounts(): array
    {
        $totals = OfflinePaymentMethod::selectRaw('COUNT(*) as total, COALESCE(SUM(status = 1), 0) as active')->first();

        return [
            'all' => (int) $totals->total,
            'active' => (int) $totals->active,
            'inactive' => (int) $totals->total - (int) $totals->active,
        ];
    }

    /**
     * `insert()` and not `create()`, so no model events fire and `updated_at` stays null — the
     * original wrote `created_at` by hand for the same reason. Kept.
     */
    public function createFromForm(array $data): bool
    {
        return OfflinePaymentMethod::insert([
            'method_name' => $data['method_name'] ?? null,
            'method_fields' => json_encode($data['method_fields'] ?? []),
            'method_informations' => json_encode($data['method_informations'] ?? []),
            'status' => 1,
            'created_at' => now(),
        ]);
    }

    /**
     * The update **also rewrites `created_at`**, which is what the original did. It is almost
     * certainly a copy-paste of the insert, but changing it would start preserving a timestamp the
     * screen has always moved, so it stays (doc section 46.1).
     */
    public function updateFromForm(mixed $id, array $data): int
    {
        return OfflinePaymentMethod::where('id', $id)->update([
            'method_name' => $data['method_name'] ?? null,
            'method_fields' => json_encode($data['method_fields'] ?? []),
            'method_informations' => json_encode($data['method_informations'] ?? []),
            'created_at' => now(),
        ]);
    }

    public function delete(mixed $id): int
    {
        return OfflinePaymentMethod::where('id', $id)->delete();
    }

    public function toggleStatus(mixed $method): bool
    {
        return $method->update(['status' => $method->status == 1 ? 0 : 1]);
    }

    /**
     * The admin's `method_fields` / `method_informations` payloads, built the way the **add** form
     * has always built them: every character that is not a letter or a digit becomes `_`, and
     * apostrophes are then dropped.
     *
     * The **edit** form normalises differently -- `editFieldsFromForm()` below -- so saving a method
     * and then editing it can produce different field keys from the same typed label. That
     * asymmetry is HEAD's and is recorded in doc section 46.1, not smoothed over here.
     */
    public function addFieldsFromForm(array $data): array
    {
        return [
            'method_fields' => $this->mapFields(
                $data['input_name'] ?? [], $data['input_data'] ?? [],
                fn ($label) => strtolower(str_replace("'", '', preg_replace('/[^a-zA-Z0-9\']/', '_', $label)))
            ),
            'method_informations' => $this->mapInformations(
                $data,
                fn ($label) => strtolower(str_replace("'", '', preg_replace('/[^a-zA-Z0-9\']/', '_', $label)))
            ),
        ];
    }

    /** As the **edit** form has always built them: spaces to underscores, nothing else. */
    public function editFieldsFromForm(array $data): array
    {
        $normalise = fn ($label) => strtolower(str_replace(' ', '_', $label));

        return [
            'method_fields' => $this->mapFields($data['input_name'] ?? [], $data['input_data'] ?? [], $normalise),
            'method_informations' => $this->mapInformations($data, $normalise),
        ];
    }

    private function mapFields(array $names, array $values, callable $normalise): array
    {
        $fields = [];

        foreach ($names as $key => $label) {
            $fields[] = [
                'input_name' => $normalise($label),
                'input_data' => $values[$key] ?? null,
            ];
        }

        return $fields;
    }

    private function mapInformations(array $data, callable $normalise): array
    {
        $informations = [];

        foreach ($data['customer_input'] ?? [] as $key => $label) {
            $informations[] = [
                'customer_input' => $normalise($label),
                'customer_placeholder' => ($data['customer_placeholder'] ?? [])[$key] ?? null,
                'is_required' => isset($data['is_required'][$key]) ? 1 : 0,
            ];
        }

        return $informations;
    }

    public function findByIdOnly(mixed $id): mixed
    {
        return OfflinePaymentMethod::where('id', $id)->first();
    }

    public function findActive(mixed $id): mixed
    {
        return OfflinePaymentMethod::where(['id' => $id, 'status' => 1])->first();
    }

    public function find(mixed $id): mixed
    {
        return OfflinePaymentMethod::find($id);
    }

    public function getActiveList(
        array $paginate = []
    ): LengthAwarePaginator {
        return OfflinePaymentMethod::where('status', 1)
            ->select('id', 'method_name', 'method_fields', 'method_informations')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }
}
