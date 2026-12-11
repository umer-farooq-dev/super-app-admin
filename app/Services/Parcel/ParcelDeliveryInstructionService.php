<?php

namespace App\Services\Parcel;

use App\Models\ParcelDeliveryInstruction;
use App\Services\BaseService;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Models\Translation;

class ParcelDeliveryInstructionService extends BaseService
{
    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return ParcelDeliveryInstruction::where('status', 1)
            ->paginate($this->pageSize($paginate), ['id', 'instruction', 'status'], 'page', $this->pageNumber($paginate));
    }

    /** Delivery instructions, searched. */
    public function listInstructions($search)
    {
        return ParcelDeliveryInstruction::when($search, function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    foreach (explode(' ', $search) as $key) {
                        $query->orWhere('instruction', 'like', '%'.$key.'%');
                    }
                });
            })
            ->orderBy('id', 'desc')
            ->paginate(config('default_pagination'))
            ->withQueryString();
    }

    /** Delivery instructions for the export, with translations. */
    public function instructionsForExport($ids)
    {
        return ParcelDeliveryInstruction::withoutGlobalScope('translate')
            ->with('translations')
            ->whereIn('id', $ids)
            ->get();
    }

    /** Writes the prepared translation rows. */
    public function insertTranslations($data)
    {
        return Translation::insert($data);
    }

    /** One delivery instruction, or a 404. */
    public function findInstructionOrFail($id)
    {
        return ParcelDeliveryInstruction::findOrFail($id);
    }

    /** Saves one translated field of an instruction. */
    public function saveInstructionTranslation($instructionId, $locale, $value)
    {
        return Translation::updateOrInsert(
                        [
                            'translationable_type' => 'App\Models\ParcelDeliveryInstruction',
                            'translationable_id' => $instructionId,
                            'locale' => $locale,
                            'key' => 'instruction'
                        ],
                        ['value' => $value]
                    );
    }
}
