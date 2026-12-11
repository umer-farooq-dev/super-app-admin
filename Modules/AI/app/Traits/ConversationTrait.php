<?php

namespace Modules\AI\app\Traits;

use App\CentralLogics\Helpers;
use App\Support\Storage\FileStorage;

trait ConversationTrait
{
    /**
     * Each of these fields is one choice on the form, but the AI sometimes answers with a list (a
     * medicine suiting "Fever" and "Pain"), and trim() on an array threw, failing the whole general
     * setup. A list becomes its first entry the form knows, else its first entry.
     */
    public static function singleGeneralSetupChoices(array $data, array $resources): array
    {
        $singleChoices = ['category_name' => 'categories', 'sub_category_name' => 'sub_categories', 'units' => 'units', 'common_conditions' => 'common_conditions', 'brand' => 'brands', 'store_category_name' => 'store_categories'];
        foreach ($singleChoices as $field => $resourceKey) {
            if (isset($data[$field]) && is_array($data[$field])) {
                $names = array_values(array_filter($data[$field], 'is_string'));
                $known = array_values(array_filter($names, fn ($name) => isset($resources[$resourceKey][strtolower(trim($name))])));
                $data[$field] = $known[0] ?? $names[0] ?? null;
            }
        }

        return $data;
    }

    public static function productGeneralSetconvertNamesToIds(array $data, array $resources): array
    {
        $data = self::singleGeneralSetupChoices($data, $resources);

        if (isset($data['category_name'])) {
            $categoryName = strtolower(trim($data['category_name']));
            if (isset($resources['categories'][$categoryName])) {
                $data['category_id'] = $resources['categories'][$categoryName];
            } else {
                $errors[] = "Invalid category name: {$data['category_name']}";
            }
        }

        if (isset($data['sub_category_name'])) {
            $subCategoryName = strtolower(trim($data['sub_category_name']));
            if (isset($resources['sub_categories'][$subCategoryName])) {
                $data['sub_category_id'] = $resources['sub_categories'][$subCategoryName];
            }
        }
        if (isset($data['units'])) {
            $unitName = strtolower(trim($data['units']));
            if (isset($resources['units'][$unitName])) {
                $data['unit_id'] = $resources['units'][$unitName];
            }
        }
        if (isset($data['common_conditions'])) {
            $common_conditions = strtolower(trim($data['common_conditions']));
            if (isset($resources['common_conditions'][$common_conditions])) {
                $data['condition_id'] = $resources['common_conditions'][$common_conditions];
            }
        }
        if (isset($data['store_category_name'])) {
            $storeCategoryName = strtolower(trim($data['store_category_name']));
            if (isset($resources['store_categories'][$storeCategoryName])) {
                $data['store_category_id'] = $resources['store_categories'][$storeCategoryName];
            }
        }
        if (isset($data['tax_names']) && is_array($data['tax_names'])) {
            $data['tax_ids'] = collect($data['tax_names'])
                ->filter(fn ($name) => is_string($name))
                ->map(fn ($name) => $resources['taxes'][strtolower(trim($name))] ?? null)
                ->filter()
                ->unique()
                ->values()
                ->all();
        }
        if (isset($data['brand'])) {
            $brand = strtolower(trim($data['brand']));
            if (isset($resources['brands'][$brand])) {
                $data['brand_id'] = $resources['brands'][$brand];
            }
        }

        if (isset($data['addon']) && is_array($data['addon'])) {
            $addonsMapped = [];
            $addonsIds = [];
            foreach ($data['addon'] as $addon) {
                if (! is_string($addon)) {
                    continue;
                }
                $key = strtolower(trim($addon));
                if (isset($resources['addon'][$key])) {
                    $addonsMapped[$key] = $resources['addon'][$key];
                    $addonsIds[] = $resources['addon'][$key];
                }
            }
            $data['addonsNames'] =  isset($data['addon']) && is_array($data['addon']) ? $data['addon'] : [];
            $data['addon'] = $addonsMapped;
            $data['addonsIds'] =  $addonsIds;
        }



        if (!empty($errors)) {
            return [
                'success' => false,
                'error' => implode(', ', $errors),
                'invalid_fields' => $errors
            ];
        }

        return [
            'success' => true,
            'data' => $data
        ];
    }

    private function formatAIGenerationValidationErrors(array $errors): array
    {
        $messages = [];

        foreach ($errors as $field => $message) {
            $messages[] = $message;
        }

        return [
            'message' => 'AI failed to generate: ' . implode(' ', $messages)
        ];
    }

    private function inputValidationErrors(array $errors): array
    {
        $messages = [];

        foreach ($errors as $fieldMessages) {
            if (is_array($fieldMessages)) {
                $messages = array_merge($messages, $fieldMessages);
            } else {
                $messages[] = $fieldMessages;
            }
        }

        return [
            'message' =>  implode(' ', $messages)
        ];
    }

    // Protected, not private: the panel form requests call it from their withValidator(), and a
    // private trait method is private to the parent request that uses the trait.
    protected function descriptionEmptyValidation(string|array|null $description, $validator)
    {
        if(!$description){
            $validator->after(function ($validator) {
                $validator->errors()->add('description', translate('Product description is required') . '!');
            });
        }
        if (is_array($description)) {
            $first = reset($description);
            $rawDescription = is_string($first) ? $first : '';
        } else {
            $rawDescription = is_string($description) ? $description : '';
        }
        $cleanedDescription = trim(preg_replace('/\s+/', ' ', strip_tags($rawDescription)));

        if (empty($cleanedDescription)) {
            $validator->after(function ($validator) {
                $validator->errors()->add('description', translate('Product description is required') . '!');
            });
        }
    }

    private function cleanAIHtmlOutput(string $aiOutput): string
    {
        $aiOutput = preg_replace('/^```(?:html)?\s*/i', '', $aiOutput);
        $aiOutput = preg_replace('/\s*```$/', '', $aiOutput);
        return trim($aiOutput);
    }

    public static function ai_product_image_full_path($image_name)
    {
        return Helpers::get_full_url('product/ai_product_image', $image_name, FileStorage::getDisk());
    }

    /**
     * The uploaded image as a base64 data URL, which the AI service reads straight from the request.
     * A link to the stored file only works when the AI service can download it from this server, so
     * it failed on a local machine, a private network or private storage ("Failed to download image").
     */
    public static function ai_image_data_url(\Illuminate\Http\UploadedFile $image): string
    {
        return 'data:' . ($image->getMimeType() ?: 'image/jpeg') . ';base64,' . base64_encode((string) file_get_contents($image->getRealPath()));
    }
}
