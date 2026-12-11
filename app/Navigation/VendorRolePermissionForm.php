<?php

namespace App\Navigation;

/**
 * Which permissions the role form offers, and how they are grouped.
 *
 * A role belongs to the VENDOR and is used across all their stores (multi-store plan, decision
 * #25), so the form is built from what the vendor's stores can do between them -- not from
 * whichever store the panel happens to be on, and not from a grocery-shaped default at the
 * Business level where there is no store at all (QA Vendor-44/45). `VendorNav::applicable()` is
 * that union; everything here reads it.
 */
class VendorRolePermissionForm
{
    public function __construct(
        private readonly bool $runsService,
        private readonly bool $runsRental,
        private readonly bool $runsCoreStore,
    ) {}

    public static function forVendor(): self
    {
        $types = VendorNav::vendorScope()['module_types'];

        return new self(
            in_array('service', $types, true),
            in_array('rental', $types, true),
            // A store of any other kind -- the groups are not exclusive any more: a vendor with a
            // grocery store and a service provider gets both.
            (bool) array_diff($types, ['service', 'rental']),
        );
    }

    public function groups(): array
    {
        return $this->prune($this->definition());
    }

    /** Every permission key the form actually offers this vendor — what a POST may contain. */
    public function offeredKeys(): array
    {
        $keys = [];
        foreach ($this->groups() as $group) {
            foreach ($group['cards'] as $card) {
                $keys = array_merge($keys, array_keys($card['items']));
            }
        }

        return array_values(array_unique($keys));
    }

    public function total(): int
    {
        return array_sum(array_map(
            fn (array $group) => array_sum(array_map(fn (array $card) => count($card['items']), $group['cards'])),
            $this->groups()
        ));
    }

    public function labels(): array
    {
        $labels = [];
        foreach ($this->definition() as $group) {
            foreach ($group['cards'] as $card) {
                foreach ($card['items'] as $key => $labelKey) {
                    $labels[$key] = translate($labelKey);
                }
            }
        }

        return $labels;
    }

    private function definition(): array
    {
        return [
            [
                'key' => 'general',
                'label' => translate('messages.General'),
                'icon' => 'tio-dashboard-outlined',
                'cards' => [
                    [
                        'key' => 'overview',
                        'label' => translate('Overview'),
                        'items' => [
                            'dashboard' => 'messages.Dashboard',
                            'profile' => 'messages.Profile',
                        ],
                    ],
                ],
            ],
            [
                'key' => 'store',
                'label' => translate('Store management'),
                'icon' => 'tio-shop-outlined',
                'show' => $this->runsCoreStore,
                'cards' => [
                    [
                        'key' => 'sales',
                        'label' => translate('Sales'),
                        'items' => VendorNav::formPermissions('sales'),
                    ],
                    [
                        'key' => 'catalog',
                        'label' => translate('Catalog'),
                        'items' => VendorNav::formPermissions('catalog'),
                    ],
                ],
            ],
            [
                'key' => 'service',
                'label' => translate('Service management'),
                'icon' => 'tio-tools',
                'show' => $this->runsService,
                'cards' => [
                    [
                        'key' => 'operations',
                        'label' => translate('Operations'),
                        'items' => $this->grantable([
                            'service_booking' => 'messages.Bookings',
                            'service_request' => 'messages.Service requests',
                            'custom_request' => 'messages.Custom_Requests',
                            'serviceman' => 'messages.Serviceman',
                        ]),
                    ],
                    [
                        'key' => 'catalog',
                        'label' => translate('Catalog'),
                        'items' => $this->grantable([
                            'service_management' => 'messages.Services',
                            'category' => 'messages.Categories',
                        ]),
                    ],
                    [
                        'key' => 'reports',
                        'label' => translate('Report section'),
                        'items' => $this->grantable([
                            'report' => 'messages.Reports',
                            'vat_report' => 'messages.VAT report',
                            'expense_report' => 'messages.Expense report',
                            'disbursement_report' => 'messages.Disbursement report',
                        ]),
                    ],
                ],
            ],
            [
                'key' => 'rental',
                'label' => translate('Rental management'),
                'icon' => 'tio-car',
                'show' => $this->runsRental,
                'cards' => [
                    [
                        'key' => 'operations',
                        'label' => translate('Operations'),
                        'items' => $this->grantable([
                            'trip' => 'messages.Trip',
                            'vehicle' => 'messages.Vehicle',
                            'driver' => 'messages.Driver',
                        ]),
                    ],
                    [
                        'key' => 'marketing',
                        'label' => translate('Marketing'),
                        'items' => $this->grantable(['marketing' => 'messages.Marketing']),
                    ],
                ],
            ],
            [
                'key' => 'marketing',
                'label' => translate('Marketing'),
                'icon' => 'tio-bookmark-outlined',
                'cards' => [
                    [
                        'key' => 'promotions',
                        'label' => translate('Promotions'),
                        'items' => VendorNav::formPermissions('marketing')
                            + $this->grantable(['reels' => 'messages.Reels']),
                    ],
                ],
            ],
            [
                'key' => 'team',
                'label' => translate('Team'),
                'icon' => 'tio-user-big-outlined',
                'cards' => [
                    [
                        'key' => 'deliveryman',
                        'label' => translate('Deliveryman'),
                        // No `show` of its own any more: `deliveryman_management` is applicable
                        // only when one of the vendor's stores runs its own delivery, so an empty
                        // card is pruned. Store::runsOwnDelivery() answers it, which also excludes
                        // the module types that have no deliveries at all.
                        'items' => VendorNav::formPermissions('deliveryman'),
                    ],
                    [
                        'key' => 'employee',
                        'label' => translate('Employee section'),
                        'items' => VendorNav::formPermissions('employee'),
                    ],
                ],
            ],
            [
                'key' => 'finance',
                'label' => translate('messages.Finance'),
                'icon' => 'tio-wallet-outlined',
                'cards' => [
                    [
                        'key' => 'wallet',
                        'label' => translate('Wallet'),
                        'items' => VendorNav::formPermissions('wallet'),
                    ],
                    [
                        'key' => 'reports',
                        'label' => translate('Report section'),
                        // No `show` guard against the Service group's own Report card: prune()
                        // already drops a key a previous card claimed. Hiding the whole card when
                        // the vendor ran a service provider took `report_section` and
                        // `store_earning_report` with it -- they are offered nowhere else, so a
                        // grocery+service vendor could not grant their own store's earning report.
                        'items' => $this->grantable(['report' => 'messages.Reports'])
                            + VendorNav::formPermissions('reports'),
                    ],
                ],
            ],
            [
                'key' => 'business',
                'label' => translate('Settings'),
                'icon' => 'tio-settings-outlined',
                'cards' => [
                    [
                        'key' => 'business',
                        'label' => translate('Business section'),
                        // `custom_website` goes through grantable() like everything else now that
                        // it is a registry unit (QA Vendor-59). It used to read
                        // check_website_builder_status(), which answers for the OPEN store, so a
                        // vendor standing on a store whose module cannot run a website lost the
                        // box even when another of their stores could.
                        'items' => VendorNav::formPermissions('business')
                            + $this->grantable(['custom_website' => 'messages.Custom website']),
                    ],
                    [
                        'key' => 'engagement',
                        'label' => translate('Customer engagement'),
                        'items' => VendorNav::formPermissions('engagement'),
                    ],
                ],
            ],
        ];
    }

    /** Drop the keys this vendor's stores could never use (VendorNav::applicable). */
    private function grantable(array $items): array
    {
        return array_filter($items, fn ($key) => VendorNav::applicable($key), ARRAY_FILTER_USE_KEY);
    }

    private function prune(array $groups): array
    {
        $visible = [];
        $seen = [];
        foreach ($groups as $group) {
            if (! ($group['show'] ?? true)) {
                continue;
            }
            $cards = [];
            foreach ($group['cards'] as $card) {
                if (! ($card['show'] ?? true)) {
                    continue;
                }
                // The groups are no longer mutually exclusive: a vendor running a grocery store
                // and a service provider shows both, and a few keys (`category`, the reports) sit
                // in a card of each. Offered once, by the first card that claims it, so no box is
                // drawn twice and the "x / N selected" counter still adds up.
                $card['items'] = array_diff_key($card['items'], $seen);
                if (empty($card['items'])) {
                    continue;
                }
                $seen += $card['items'];
                $cards[] = $card;
            }
            if ($cards === []) {
                continue;
            }
            $group['cards'] = $cards;
            $visible[] = $group;
        }

        return $visible;
    }
}
