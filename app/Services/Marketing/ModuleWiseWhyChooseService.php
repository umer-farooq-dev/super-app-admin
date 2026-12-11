<?php

namespace App\Services\Marketing;

use App\Models\ModuleWiseWhyChoose;
use App\Services\BaseService;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Services\System\TranslationService;

class ModuleWiseWhyChooseService extends BaseService
{
    private const LIST_COLUMNS = ['id', 'title', 'short_description', 'image'];

    /** Every row for a module, with its storage disks — the admin list. */
    public function getAdminList(mixed $moduleId): mixed
    {
        return ModuleWiseWhyChoose::withStorage()->where('module_id', $moduleId)->get();
    }

    public function findWithTranslations(mixed $id): ?ModuleWiseWhyChoose
    {
        return ModuleWiseWhyChoose::withoutGlobalScope('translate')
            ->withStorage()
            ->with('translations')
            ->find($id);
    }

    public function findWithStorage(mixed $id): ?ModuleWiseWhyChoose
    {
        return ModuleWiseWhyChoose::withStorage()->find($id);
    }

    public function findOrFail(mixed $id): ModuleWiseWhyChoose
    {
        return ModuleWiseWhyChoose::findOrFail($id);
    }

    public function create(mixed $moduleId, array $data, mixed $image): ModuleWiseWhyChoose
    {
        $banner = new ModuleWiseWhyChoose;
        $banner->title = $this->defaultValue($data, 'title');
        $banner->short_description = $this->defaultValue($data, 'short_description');
        $banner->image = $image;
        $banner->module_id = $moduleId;
        $banner->save();

        $this->syncTranslations($data, $banner);

        return $banner;
    }

    public function update(ModuleWiseWhyChoose $banner, array $data, mixed $image): ModuleWiseWhyChoose
    {
        $banner->title = $this->defaultValue($data, 'title');
        $banner->short_description = $this->defaultValue($data, 'short_description');
        $banner->image = $image;
        $banner->save();

        $this->syncTranslations($data, $banner);

        return $banner;
    }

    public function updateStatus(ModuleWiseWhyChoose $banner, mixed $status): bool
    {
        $banner->status = $status;

        return $banner->save();
    }

    public function delete(ModuleWiseWhyChoose $banner): bool
    {
        return (bool) $banner->delete();
    }

    /** Is the `default`-labelled title blank? The screen refuses the save when it is. */
    public function defaultTitleIsBlank(array $data): bool
    {
        return $this->defaultValue($data, 'title') == '';
    }

    private function defaultValue(array $data, string $field): mixed
    {
        return ($data[$field] ?? [])[array_search('default', $data['lang'] ?? [])] ?? null;
    }

    /** Both fields are translatable and both were synced on every save. */
    private function syncTranslations(array $data, ModuleWiseWhyChoose $banner): void
    {
        $translations = app(TranslationService::class);

        $translations->addOrUpdate($data, 'title', 'title', 'ModuleWiseWhyChoose', $banner->id, $banner->title);
        $translations->addOrUpdate($data, 'short_description', 'short_description', 'ModuleWiseWhyChoose', $banner->id, $banner->short_description);
    }

    public function getList(
        array $filters = [],
        array $paginate = []
    ): LengthAwarePaginator {
        return ModuleWiseWhyChoose::translateOnly(['title', 'short_description'])
            ->with(['storage' => fn ($query) => $query->select(STORAGE_RELATION_COLUMNS)])
            ->active()
            ->where('module_id', $filters['module_id'] ?? null)
            ->select(self::LIST_COLUMNS)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }
}
