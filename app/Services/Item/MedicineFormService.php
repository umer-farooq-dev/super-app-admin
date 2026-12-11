<?php

namespace App\Services\Item;

use App\CentralLogics\Helpers;
use App\Models\MedicineForm;
use App\Models\PharmacyItemDetails;
use App\Services\BaseService;
use App\Services\System\TranslationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

class MedicineFormService extends BaseService
{
    public const SUGGESTIONS = ['Tablet', 'Syrup', 'Injection', 'Ointment'];

    public function create(array $data): MedicineForm
    {
        return DB::transaction(function () use ($data) {
            $medicineForm = MedicineForm::create([
                'name' => $data['name'],
                'status' => $data['status'] ?? true,
            ]);

            $this->saveTranslations($medicineForm, $data);

            return $medicineForm;
        });
    }

    public function update(mixed $id, array $data): ?MedicineForm
    {
        return DB::transaction(function () use ($id, $data) {
            $medicineForm = MedicineForm::find($id);

            if (! $medicineForm) {
                return null;
            }

            $medicineForm->update(['name' => $data['name']]);

            $this->saveTranslations($medicineForm, $data);

            return $medicineForm;
        });
    }

    public function updateStatus(mixed $id, mixed $status): bool
    {
        $medicineForm = MedicineForm::find($id);

        if (! $medicineForm) {
            return false;
        }

        return $medicineForm->update(['status' => (bool) $status]);
    }

    public function delete(mixed $id): bool
    {
        return DB::transaction(function () use ($id) {
            $medicineForm = MedicineForm::find($id);

            if (! $medicineForm) {
                return false;
            }

            PharmacyItemDetails::where('medicine_form_id', $medicineForm->id)->update(['medicine_form_id' => null]);

            return (bool) $medicineForm->delete();
        });
    }

    public function find(mixed $id, array $with = []): ?MedicineForm
    {
        return MedicineForm::withAllTranslations()->with($with)->find($id);
    }

    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->buildQuery($filters)
            ->latest('id')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getListData(array $filters = []): Collection
    {
        return $this->buildQuery($filters)->latest('id')->get();
    }

    public function getActiveList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return MedicineForm::translateOnly(['name'])
            ->active()
            ->search($filters['search'] ?? null, ['translations' => 'value'])
            ->orderBy('name')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getActiveOptions(): Collection
    {
        return MedicineForm::active()->orderBy('name')->get(['id', 'name']);
    }

    public function getUsageStats(array $medicineFormIds): array
    {
        $stats = array_fill_keys($medicineFormIds, ['medicines' => 0, 'stores' => 0]);

        if (empty($medicineFormIds)) {
            return $stats;
        }

        $totals = DB::table('pharmacy_item_details')
            ->join('items', 'items.id', '=', 'pharmacy_item_details.item_id')
            ->leftJoin('pharmacy_store_items', 'pharmacy_store_items.item_id', '=', 'items.id')
            ->whereNull('items.store_id')
            ->whereIn('pharmacy_item_details.medicine_form_id', $medicineFormIds)
            ->select(
                'pharmacy_item_details.medicine_form_id',
                DB::raw('COUNT(DISTINCT items.id) AS medicines_total'),
                DB::raw('COUNT(DISTINCT pharmacy_store_items.store_id) AS stores_total'),
            )
            ->groupBy('pharmacy_item_details.medicine_form_id')
            ->get();

        foreach ($totals as $total) {
            $stats[$total->medicine_form_id] = [
                'medicines' => (int) $total->medicines_total,
                'stores' => (int) $total->stores_total,
            ];
        }

        return $stats;
    }

    public function getTranslationMap(?MedicineForm $medicineForm): array
    {
        return collect($medicineForm?->translations ?? [])
            ->groupBy('locale')
            ->map(fn ($rows) => $rows->pluck('value', 'key')->all())
            ->all();
    }

    public function getTranslatedLocales(array $medicineFormIds): array
    {
        if (empty($medicineFormIds)) {
            return [];
        }

        return DB::table('translations')
            ->where('translationable_type', MedicineForm::class)
            ->whereIn('translationable_id', $medicineFormIds)
            ->where('key', 'name')
            ->whereNotNull('value')
            ->where('value', '<>', '')
            ->orderBy('locale')
            ->get(['translationable_id', 'locale'])
            ->groupBy('translationable_id')
            ->map(fn ($rows) => $rows->pluck('locale')->unique()->values()->all())
            ->all();
    }

    public function getExportRows(array $filters = []): SupportCollection
    {
        $medicineForms = $this->getListData($filters);
        $usageStats = $this->getUsageStats($medicineForms->pluck('id')->all());

        return $medicineForms->values()->map(fn (MedicineForm $medicineForm, int $index) => [
            translate('messages.SL') => $index + 1,
            translate('Medicine Form') => $medicineForm->name,
            translate('Used In Medicine') => $usageStats[$medicineForm->id]['medicines'],
            translate('messages.Stores') => $usageStats[$medicineForm->id]['stores'],
            translate('messages.Created At') => Helpers::date_format($medicineForm->created_at),
            translate('Last Modified') => Helpers::date_format($medicineForm->updated_at),
            translate('messages.Status') => $medicineForm->status ? translate('messages.Active') : translate('messages.Inactive'),
        ]);
    }

    private function saveTranslations(MedicineForm $medicineForm, array $data): void
    {
        app(TranslationService::class)->addOrUpdate(
            request: ['lang' => $data['lang'] ?? [], 'name' => $data['translations'] ?? []],
            keyData: 'name',
            nameField: 'name',
            modelName: MedicineForm::class,
            dataId: $medicineForm->id,
            dataValue: $medicineForm->getRawOriginal('name'),
            modelClass: true,
        );
    }

    private function buildQuery(array $filters): Builder
    {
        return MedicineForm::query()
            ->search($filters['search'] ?? null, ['translations' => 'value']);
    }
}
