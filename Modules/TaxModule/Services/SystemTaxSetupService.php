<?php

namespace Modules\TaxModule\Services;

use App\Services\BaseService;
use Modules\TaxModule\Entities\SystemTaxSetup;
use Modules\TaxModule\Entities\Tax;
use Modules\TaxModule\Entities\Taxable;

class SystemTaxSetupService extends BaseService
{
    public function findProductWiseDefault(): mixed
    {
        $setup = $this->findDefault();

        return $setup?->tax_type === 'product_wise' ? $setup : null;
    }

    public function findDefault(): ?SystemTaxSetup
    {
        return SystemTaxSetup::where('is_active', 1)->where('is_default', 1)->first();
    }

    public function findActiveByTaxPayer(string $taxPayer): ?SystemTaxSetup
    {
        return SystemTaxSetup::where('tax_payer', $taxPayer)->where('is_active', 1)->first();
    }

    public function findActiveByTaxPayerWithData(string $taxPayer, ?string $countryCode = null): ?SystemTaxSetup
    {
        return SystemTaxSetup::with('additionalData')
            ->when($countryCode, fn ($query) => $query->where('country_code', $countryCode))
            ->where('tax_payer', $taxPayer)
            ->where('is_active', 1)
            ->first();
    }


    public function getTaxSystemType(bool $getTaxVatList = true, string $taxPayer = 'vendor'): array
    {
        if (! addon_published_status('TaxModule')) {
            return ['productWiseTax' => false, 'categoryWiseTax' => false, 'taxVats' => []];
        }

        $systemTaxVat = SystemTaxSetup::where('is_active', 1)
            ->where('tax_payer', $taxPayer)->where('is_default', 1)->first();

        if (! $systemTaxVat || $systemTaxVat?->is_included == 1) {
            return ['productWiseTax' => false, 'categoryWiseTax' => false, 'taxVats' => []];
        }

        return [
            'productWiseTax' => $systemTaxVat?->tax_type == 'product_wise',
            'categoryWiseTax' => $systemTaxVat?->tax_type == 'category_wise',
            'taxVats' => $getTaxVatList
                ? Tax::where('is_active', 1)->where('is_default', 1)->get(['id', 'name', 'tax_rate'])
                : [],
        ];
    }

    /** The active system tax setup for service providers, or null. */
    public function serviceProviderTaxSetup()
    {
        return SystemTaxSetup::where('is_active', 1)
            ->where('tax_payer', 'service_provider')
            ->first();
    }

    /** Ids of the active default taxes, as strings. */
    public function defaultTaxIdStrings()
    {
        return Tax::where('is_active', 1)
            ->where('is_default', 1)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->values()
            ->toArray();
    }

    /** Ties a taxable record (item, add-on, category...) to one tax of a setup. */
    public function addTaxable($type, $id, $setupId, $taxId)
    {
        return \Modules\TaxModule\Entities\Taxable::create(
                                    [
                                        'taxable_type' => $type,
                                        'taxable_id' => $id,
                                        'system_tax_setup_id' => $setupId
                                        ,'tax_id' => $taxId
                                    ],
                                );
    }

    /** The active default system tax setup, or null. */
    public function defaultSetup()
    {
        return \Modules\TaxModule\Entities\SystemTaxSetup::where('is_active', 1)->where('is_default', 1)->first();
    }

    /** Moves the taxes of a pending (temp) product onto the approved item. */
    public function repointTaxables($tempId, $itemId)
    {
        return \Modules\TaxModule\Entities\Taxable::where('taxable_type', 'App\Models\TempProduct')->where('taxable_id', $tempId)
                    ->update(['taxable_type' => 'App\Models\Item', 'taxable_id' => $itemId]);
    }
}
