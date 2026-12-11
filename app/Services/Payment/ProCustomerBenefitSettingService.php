<?php

namespace App\Services\Payment;

use App\CentralLogics\Helpers;
use App\Models\ProCustomerBenefitSetting;
use App\Services\BaseService;
use App\Services\System\DataSettingService;
use Illuminate\Http\Request;
use App\Traits\Payment\ProCustomerSubscriptionTrait;

class ProCustomerBenefitSettingService extends BaseService
{
    use ProCustomerSubscriptionTrait;
    private const DISCOUNT = 'discount';
    private const DELIVERY_FEE = 'delivery_fee';
    private const CENTRAL_MODE = 'central';
    public function normalizedBenefits(array $statusFlags): array
    {
        $discountActive = (int) ($statusFlags['discount_status'] ?? 0) === 1;
        $deliveryActive = (int) ($statusFlags['delivery_fee_status'] ?? 0) === 1;
        $couponActive = (int) ($statusFlags['coupon_status'] ?? 0) === 1;
        $setupMode = $statusFlags['discount_setup_mode'] ?? self::CENTRAL_MODE;

        return [
            'active_type' => match (true) {
                $discountActive => self::DISCOUNT,
                $deliveryActive => self::DELIVERY_FEE,
                $couponActive => 'coupon',
                default => null,
            },
            'discount' => $this->discountBenefit($discountActive, $setupMode),
            'delivery_fee' => $this->deliveryFeeBenefit($deliveryActive),
            'coupon' => ['active' => $couponActive ? 1 : 0],
        ];
    }
    public function getSettings(string $type, ?string $lookupKey = null): array
    {
        return ProCustomerBenefitSetting::getSettings($type, $lookupKey);
    }

    private function discountBenefit(bool $active, string $setupMode): array
    {
        $benefit = ['active' => $active ? 1 : 0, 'setup_mode' => $setupMode];
        $configs = $this->settingsByModule(self::DISCOUNT);

        if ($setupMode === self::CENTRAL_MODE) {
            $benefit['config'] = $this->discountConfig($configs[''] ?? []);

            return $benefit;
        }

        $modules = [];

        foreach ($this->proVisibleDiscountModules() as $moduleType) {
            $modules[$moduleType] = $this->discountConfig($configs[$moduleType] ?? []);
        }

        $benefit['modules'] = $modules;

        return $benefit;
    }
    private function deliveryFeeBenefit(bool $active): array
    {
        $configs = $this->settingsByModule(self::DELIVERY_FEE);
        $modules = [];

        foreach ($this->proVisibleDeliveryFeeModules() as $moduleType) {
            $config = $configs[$moduleType] ?? [];
            $modules[$moduleType] = [
                'offer_type' => $config['offer_type'] ?? 'full_free',
                'min_order_status' => (int) ($config['min_order_status'] ?? 0),
                'min_order_amount' => $this->nullableFloat($config['min_order_amount'] ?? null),
                'charge_discount_percentage' => $this->nullableFloat($config['charge_discount'] ?? null),
            ];
        }

        return ['active' => $active ? 1 : 0, 'modules' => $modules];
    }
    private function discountConfig(array $config): array
    {
        return [
            'percentage' => $this->nullableFloat($config['percentage'] ?? null),
            'max_amount' => $this->nullableFloat($config['max_amount'] ?? null),
            'min_order_status' => (int) ($config['min_order_status'] ?? 0),
            'min_order_amount' => $this->nullableFloat($config['min_order_amount'] ?? null),
        ];
    }
    private function settingsByModule(string $benefitType): array
    {
        $configs = [];

        foreach (ProCustomerBenefitSetting::where('benefit_type', $benefitType)->get(['module_type', 'settings']) as $row) {
            $configs[$row->module_type ?? ''] = $row->settings ?? [];
        }

        return $configs;
    }
    private function nullableFloat(mixed $value): ?float
    {
        return $value !== null && $value !== '' ? (float) $value : null;
    }

    // ================================================================= the admin panel
    //
    // `Admin\ProCustomerController`'s benefits screen (doc section 72).

    /**
     * What the setup screen shows: the three on/off flags plus the saved numbers.
     *
     * **Not** `normalizedBenefits()`: that one answers the API with a structured config keyed by
     * module. This one answers a Blade form, which needs every module's row present (including the
     * ones with nothing saved) so each input has something to bind to, and it needs `central` as a
     * key alongside the modules.
     *
     * The screen refuses to show all three benefits off -- with nothing set, discount is the one
     * presented as selected, which is what the radio group needs.
     */
    public function adminSetup(): array
    {
        $settings = array_merge([
            'discount_status' => 0,
            'delivery_fee_status' => 0,
            'coupon_status' => 0,
            'discount_setup_mode' => self::CENTRAL_MODE,
        ], app(DataSettingService::class)->proBenefitStatusFlags());

        $anyOn = (int) $settings['discount_status']
            + (int) $settings['delivery_fee_status']
            + (int) $settings['coupon_status'];
        if ($anyOn === 0) {
            $settings['discount_status'] = 1;
        }

        $discountRows = ProCustomerBenefitSetting::getAllForBenefit(self::DISCOUNT);
        $deliveryFeeRows = ProCustomerBenefitSetting::getAllForBenefit(self::DELIVERY_FEE);

        $discountConfig = [];
        foreach (ProCustomerBenefitSetting::DISCOUNT_MODULE_TYPES as $mod) {
            $discountConfig[$mod] = $discountRows->get($mod)?->settings ?? [];
        }
        // The null-keyed row is the one "central" mode uses.
        $discountConfig[self::CENTRAL_MODE] = $discountRows->get(null)?->settings ?? [];

        $deliveryFeeConfig = [];
        foreach (ProCustomerBenefitSetting::DELIVERY_FEE_MODULE_TYPES as $mod) {
            $deliveryFeeConfig[$mod] = $deliveryFeeRows->get($mod)?->settings ?? [];
        }

        return [
            'settings' => $settings,
            'discountConfig' => $discountConfig,
            'deliveryFeeConfig' => $deliveryFeeConfig,
            'discountModules' => $this->proAddonEnabledDiscountModules(),
            'deliveryFeeModules' => ProCustomerBenefitSetting::DELIVERY_FEE_MODULE_TYPES,
        ];
    }

    /**
     * The smallest amount the currency can express -- the `min` on every money input, and the same
     * value the rules below use.
     */
    public function adminDecimalStep()
    {
        return Helpers::getDecimalPlaces();
    }

    /**
     * The rules the setup form is checked against, which depend on which benefit is being turned
     * on and, for discount, on whether it is set centrally or per module.
     *
     * Only the fields of the *selected* benefit are required -- the form posts every section, so
     * validating all of them would make the other two block the save.
     */
    public function adminRules(Request $request): array
    {
        $minStep = Helpers::getDecimalPlaces();
        $activeBenefit = $request->input('active_benefit');
        $setupMode = $request->input('discount_setup_mode', self::CENTRAL_MODE);

        $rules = [
            'active_benefit' => 'required|in:discount,coupon,delivery_fee',
            'discount_setup_mode' => 'nullable|in:central,individual',
        ];

        if ($activeBenefit === self::DISCOUNT) {
            if ($setupMode === self::CENTRAL_MODE) {
                $rules['discount_central.percentage'] = "required|numeric|min:{$minStep}|max:100";
                $rules['discount_central.max_amount'] = "required|numeric|min:{$minStep}";
                if ((int) $request->input('discount_central.min_order_status', 0) === 1) {
                    $rules['discount_central.min_order_amount'] = "required|numeric|min:{$minStep}";
                }
            } else {
                foreach ($this->proAddonEnabledDiscountModules() as $mod) {
                    $rules["discount_individual.{$mod}.percentage"] = "required|numeric|min:{$minStep}|max:100";
                    $rules["discount_individual.{$mod}.max_amount"] = "required|numeric|min:{$minStep}";
                    if ((int) $request->input("discount_individual.{$mod}.min_order_status", 0) === 1) {
                        $rules["discount_individual.{$mod}.min_order_amount"] = "required|numeric|min:{$minStep}";
                    }
                }
            }
        }

        if ($activeBenefit === self::DELIVERY_FEE) {
            foreach (ProCustomerBenefitSetting::DELIVERY_FEE_MODULE_TYPES as $mod) {
                // Parcel is always partial, so its discount field is always required.
                $offerType = $mod === 'parcel' ? 'partial_free' : $request->input("delivery_fee.{$mod}.offer_type", 'full_free');
                if ($offerType === 'partial_free') {
                    $rules["delivery_fee.{$mod}.charge_discount"] = "required|numeric|min:{$minStep}|max:100";
                }
                if ((int) $request->input("delivery_fee.{$mod}.min_order_status", 0) === 1) {
                    $rules["delivery_fee.{$mod}.min_order_amount"] = "required|numeric|min:{$minStep}";
                }
            }
        }

        return $rules;
    }

    /**
     * Save the setup form.
     *
     * Exactly one benefit is active, so the three flags are derived from the one radio the form
     * posts. The numbers for the *other* benefits are left where they were, which is why switching
     * benefits back and forth does not lose them.
     */
    public function adminSave(Request $request): void
    {
        $activeBenefit = $request->input('active_benefit');
        $discountStatus = (int) ($activeBenefit === self::DISCOUNT);
        $deliveryStatus = (int) ($activeBenefit === self::DELIVERY_FEE);
        $couponStatus = (int) ($activeBenefit === 'coupon');
        $setupMode = $request->input('discount_setup_mode', self::CENTRAL_MODE);

        $dataSettings = app(DataSettingService::class);

        foreach ([
            'discount_status' => $discountStatus,
            'delivery_fee_status' => $deliveryStatus,
            'coupon_status' => $couponStatus,
            'discount_setup_mode' => $setupMode,
        ] as $key => $value) {
            $dataSettings->saveValue($key, 'pro_customer_benefits', $value);
        }

        if ($discountStatus === 1) {
            if ($setupMode === self::CENTRAL_MODE) {
                ProCustomerBenefitSetting::upsertForModule(
                    self::DISCOUNT, null, $this->adminDiscountRow($request->input('discount_central', []))
                );
            } else {
                $individual = $request->input('discount_individual', []);
                foreach ($this->proAddonEnabledDiscountModules() as $mod) {
                    ProCustomerBenefitSetting::upsertForModule(
                        self::DISCOUNT, $mod, $this->adminDiscountRow($individual[$mod] ?? [])
                    );
                }
            }
        }

        if ($deliveryStatus === 1) {
            $deliveryInput = $request->input('delivery_fee', []);
            foreach (ProCustomerBenefitSetting::DELIVERY_FEE_MODULE_TYPES as $mod) {
                $cfg = $deliveryInput[$mod] ?? [];
                ProCustomerBenefitSetting::upsertForModule(self::DELIVERY_FEE, $mod, [
                    'offer_type' => $mod === 'parcel' ? 'partial_free' : ($cfg['offer_type'] ?? 'full_free'),
                    'min_order_status' => (int) ($cfg['min_order_status'] ?? 0),
                    'min_order_amount' => $this->nullableFloat($cfg['min_order_amount'] ?? null),
                    'charge_discount' => $this->nullableFloat($cfg['charge_discount'] ?? null),
                ]);
            }
        }
    }

    /**
     * A blank input is stored as null, not 0: the difference is "no cap" versus "a cap of zero".
     */
    private function adminDiscountRow(array $cfg): array
    {
        return [
            'percentage' => $this->nullableFloat($cfg['percentage'] ?? null),
            'max_amount' => $this->nullableFloat($cfg['max_amount'] ?? null),
            'min_order_status' => (int) ($cfg['min_order_status'] ?? 0),
            'min_order_amount' => $this->nullableFloat($cfg['min_order_amount'] ?? null),
        ];
    }

    /**
     * The benefit cards shown on a customer's plan screen, as finished sentences.
     *
     * **Not** `normalizedBenefits()`: that returns numbers for the API to render. This returns
     * translated, currency-formatted text, because the Blade view prints it as-is.
     *
     * Each section falls back to a generic line when the configured rows produce nothing, so the
     * card is never empty while the benefit is switched on.
     */
    public function adminBenefitItems(array $statusFlags, array $moduleLabels): array
    {
        $discountOn = (int) ($statusFlags['discount_status'] ?? 0) === 1;
        $deliveryOn = (int) ($statusFlags['delivery_fee_status'] ?? 0) === 1;
        $couponOn = (int) ($statusFlags['coupon_status'] ?? 0) === 1;
        $setupMode = $statusFlags['discount_setup_mode'] ?? self::CENTRAL_MODE;
        $trim = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');
        $items = [];

        if ($discountOn) {
            if ($setupMode === 'individual') {
                $rows = ProCustomerBenefitSetting::getAllForBenefit(self::DISCOUNT);
                $before = count($items);

                foreach ($this->proVisibleDiscountModules() as $mod) {
                    $cfg = $rows->get($mod)?->settings ?? [];
                    $pct = $cfg['percentage'] ?? null;
                    if (! $pct) {
                        continue;
                    }
                    $items[] = [
                        'title' => translate('messages.Up to').' '.$trim($pct).'% '.translate('messages.Off on').' '.($moduleLabels[$mod] ?? ucfirst($mod)),
                        'subtitle' => $this->adminDiscountDetails($cfg) ?: translate('messages.Applied automatically at checkout'),
                    ];
                }

                if (count($items) === $before) {
                    $items[] = [
                        'title' => translate('messages.Discount on every order'),
                        'subtitle' => translate('messages.Discount rates vary by module'),
                    ];
                }
            } else {
                $cfg = ProCustomerBenefitSetting::getSettings(self::DISCOUNT, null);
                $pct = $cfg['percentage'] ?? null;
                $items[] = [
                    'title' => $pct
                        ? translate('messages.Up to').' '.$trim($pct).'% '.translate('messages.Off on all orders')
                        : translate('messages.Discount on every order'),
                    'subtitle' => $this->adminDiscountDetails($cfg) ?: translate('messages.Applied automatically at checkout'),
                ];
            }
        }

        if ($deliveryOn) {
            $rows = ProCustomerBenefitSetting::getAllForBenefit(self::DELIVERY_FEE);
            $before = count($items);

            foreach ($this->proVisibleDeliveryFeeModules() as $mod) {
                $cfg = $rows->get($mod)?->settings ?? [];
                if (empty($cfg)) {
                    continue;
                }
                $offerType = $cfg['offer_type'] ?? 'full_free';
                $minOn = (int) ($cfg['min_order_status'] ?? 0) === 1;
                $minAmt = $cfg['min_order_amount'] ?? null;
                $label = $moduleLabels[$mod] ?? ucfirst($mod);

                if ($offerType === 'partial_free') {
                    $charge = $cfg['charge_discount'] ?? null;
                    if (! $charge) {
                        continue;
                    }
                    $title = translate('messages.Up to').' '.$trim($charge).'% '.translate('messages.Off delivery on').' '.$label;
                } else {
                    $title = translate('messages.Free delivery on').' '.$label;
                }

                $items[] = [
                    'title' => $title,
                    'subtitle' => $minOn && $minAmt
                        ? translate('messages.Minimum order amount').': '.Helpers::format_currency((float) $minAmt)
                        : translate('messages.Reduced delivery fee on every order'),
                ];
            }

            if (count($items) === $before) {
                $items[] = [
                    'title' => translate('Free delivery'),
                    'subtitle' => translate('messages.Reduced delivery fee on every order'),
                ];
            }
        }

        if ($couponOn) {
            $items[] = [
                'title' => translate('messages.Exclusive Coupons'),
                'subtitle' => translate('messages.Pro-only deals and early access'),
            ];
        }

        return $items;
    }

    /**
     * The cap and the floor, as one line, or '' when neither is set.
     */
    private function adminDiscountDetails(array $cfg): string
    {
        $details = [];

        if ($cfg['max_amount'] ?? null) {
            $details[] = translate('messages.Max discount').': '.Helpers::format_currency((float) $cfg['max_amount']);
        }
        if ((int) ($cfg['min_order_status'] ?? 0) === 1 && ($cfg['min_order_amount'] ?? null)) {
            $details[] = translate('messages.Minimum order amount').': '.Helpers::format_currency((float) $cfg['min_order_amount']);
        }

        return implode(' • ', $details);
    }
}
