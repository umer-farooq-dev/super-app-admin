<?php

namespace Tests\Feature;

use Tests\Concerns\ScansControllers;
use Tests\TestCase;

/**
 * Ratchet on panel-controller coupling.
 *
 * The panel refactor moves queries into services, validation into FormRequests and display
 * helpers out of controllers. Each of the three imports below is a marker for work still to do:
 *
 *   - `Illuminate\Support\Facades\Validator`  → validation still inline (contract rule 2)
 *   - `App\Models\*` / `Modules\*\{Models,Entities}` → controller still queries (rule 1)
 *   - `App\CentralLogics\*`                    → display/business helper in a controller (rule 6)
 *
 * This test does NOT demand they all disappear at once. It freezes today's offenders and fails
 * only when a NEW one appears, so the count can only go down. When a phase cleans a controller,
 * delete its line from the list here in the same commit — the test prints the ones that have gone
 * clean to make that easy.
 *
 * Baseline frozen 2026-10-07: 32 Validator, 167 Models, 142 CentralLogics, 72 DB facade.
 * Phase 1: Models 167 -> 165 (CategoryController, ReviewController), DB 72 -> 71.
 * Phase 2 b1: Models 165 -> 163, CentralLogics 142, DB 71 -> 70 (LanguageController, ProfileController).
 * Phase 2 b2: Models 163 -> 160, DB 70 -> 69 (WalletMethod, Campaign, Banner).
 *   D12 moves so far: Banner -> Vendor/Promotion/, Restaurant -> Vendor/Store/,
 *   VendorTaxReport -> Vendor/Report/;
 *   each one's CentralLogics label moved with the file.
 *   Vendor/System/SystemController is dead code (0 routes) but KEPT pending the owner's call, so it
 *   still appears on all three lists.
 * Merge of multi-store (4.3), 2026-10-08: its three new panel controllers predate this ratchet
 *   and are listed as debt to convert, not as exemptions (Validator 28 -> 31, Models 147 -> 150,
 *   CentralLogics 145 -> 149 including OfflinePaymentMethodController, missed by its own commit).
 * Phase 2b (the multi-store merge folders), 2026-10-20: Models 126 -> 124. Vendor/Business/
 *   {Setting,Store}Controller delegate their six remaining queries to VendorSettingsService,
 *   StoreService, OrderService, ZoneService and ModuleService; four of the six merged controllers
 *   move to BaseController (the other two have no listing, so D1 keeps them on Controller).
 * Phase 2 close-out (date/time), 2026-10-20: CentralLogics 137 -> 129. The locale-aware date and
 *   time formatting moved out of Helpers into App\Services\System\DateTimeFormatService, with the
 *   three Helpers methods left as thin delegates so the ~537 call sites that still use them (mostly
 *   blades) keep one implementation. Eight vendor controllers inject the service.
 * Phase 2 close-out (helpers that were already services), 2026-10-20: CentralLogics 142 -> 137.
 *   Every Helpers call in a vendor controller that was already a one-line delegate to a service
 *   now calls that service: CurrencyService, BusinessSettingService, SystemTaxSetupService,
 *   ZoneService, StoreService and Payment\SettingService. Five files went clean; the rest keep the
 *   import for the date/time family (8 files, see doc §23) or a genuine one-off (11 files).
 * Phase 2 close-out (store identity), 2026-10-20: 115 Helpers::get_store_{data,id}/get_vendor_id
 *   calls across 24 vendor controllers moved to StoreContext::{store,id,vendorId}().
 *   CentralLogics 146 -> 142. The remaining vendor entries keep Helpers for other reasons
 *   (format_currency, upload, error_processor and friends), which is a separate job.
 * Phase 2 tail (promotion), 2026-10-20: Bundle, HappyHour and BogoOffer on both panels moved onto
 *   BaseController + StoreContext and delegated to the promotion services the store app's API
 *   already calls. Models 139 -> 126, CentralLogics 149 -> 146, DB 63 -> 61.
 *   13 of that Models drop is a measurement fix, not a move: the sweep counted `Model::CONSTANT`
 *   and `Model::class` as queries, and naming a status constant is not reaching for the builder.
 * See Documentation/architecture/panel-refactor-implementation.md §7 Phase 0 and §9.

     * LOST IN THE 2026-10-28 DIRECTORY DELETION, so these three pairs are back at their
     * pre-refactor state and are on the lists again until they are redone:
     *   - RideShare/Admin/Rider/ProvideRiderEarningController + ProvideDMEarningService's actor half
     *   - RideShare/Admin/Business/RiderChattingSetupController + AutomatedMessageService's rider half
     *   - RideShare/Admin/Rider/RiderLevelController + DriverLevelService's admin half
     * The probes that verified them survive in the scratchpad (TmpP5tProbeTest, TmpP5uProbeTest).
 */
class PanelControllerContractTest extends TestCase
{
    use ScansControllers;

    /** Controllers that still import the Validator facade. Shrink only. */
    private function allowedValidator(): array
    {
        return [
        
       
        // Multi-store (4.3): written before this ratchet existed, merged in on 2026-10-08.
        // Found by broadening the scan on 2026-10-25 (doc section 58): these were never scanned,
        // so no sweep had ever seen them. Pre-existing, not refactored -- listed so the next
        // offence in them fails.
        ];
    }

    /** Controllers that still import a Model/Entity directly. Shrink only. */
    private function allowedModels(): array
    {
        // 28 -> 25 in section 144 (ZoneController, StoreDisbursementController, CommonConditionController), then 25 -> 0 in
        // section 145: every remaining panel controller's static model calls moved into services, each proven identical by AST.
        // Nothing is allow-listed any more: a static model call in a panel controller is new work, not legacy to ratchet.
        return [];
    }

    /** Controllers that still import a CentralLogics helper. Shrink only. */
    private function allowedHelpers(): array
    {
        return [
        
        
        
         
        
                  
         
         
        
        
        
                               
       
                               
        
        // Multi-store (4.3): written before this ratchet existed, merged in on 2026-10-08.
         // Already importing Helpers on version_4.3 (5d4a585148) without an entry here.
        // Merged 2026-10-19/20 with the pharmacy and fleet-map features. Both uses are reads of a
        // constant or a permission, not business logic a service could own:
        //   MedicineFormController  -> Helpers::get_language_name(), a lookup in the LANGUAGE_NAMES
        //                              constant. No service owns that constant and inventing one
        //                              for an array read would be a file for its own sake (R2).
        //   FleetMapViewController  -> Helpers::ride_share_module_id() and module_permission_check(),
        //                              the module id and the actor's permission. Every panel
        //                              controller reads permissions this way.
        // Found by broadening the scan on 2026-10-25 (doc section 58): never scanned before, so
        // no sweep had seen them. Pre-existing, not refactored -- listed so the next offence fails.
        // Arrived with the version_4.3 merge on 2026-10-25 (doc section 59) -- the pharmacy branch
        // and prescription requests. Pre-existing on arrival, not refactored here.
        ];
    }

    public function test_no_panel_controller_newly_inlines_validation(): void
    {
        $this->assertNoNewOffenders(
            'Validator facade',
            '/^use\s+Illuminate\\\\Support\\\\Facades\\\\Validator\s*;/m',
            $this->allowedValidator(),
            'move the rules into a FormRequest (plain FormRequest — see §5 D2)'
        );
    }

    public function test_no_panel_controller_newly_queries_a_model(): void
    {
        $this->assertNoNewOffenders(
            'model query',
            $this->scanModelQueries(),
            $this->allowedModels(),
            'move the query into the owning service in app/Services/{Domain}/ — reuse it, do not create an actor twin'
        );
    }

    /**
     * Controllers that make a **static call on a model**, e.g. `Item::where(...)`.
     *
     * This used to flag the mere `use App\Models\…` import, which made it fire on the one model
     * reference the target architecture positively requires: a type hint. `public function
     * update(Store $store)` is route-model binding and `private function formData(?Item $item)` is
     * a parameter type — neither is a query, and rewriting them to satisfy an import check would
     * make the code worse. 13 of the 156 files the old pattern flagged were type hints only.
     *
     * Static-call detection is also strictly sharper in the other direction: it still catches a
     * query written against an aliased import (`use App\Models\Item as ItemModel;`).
     */
    private function scanModelQueries(): array
    {
        return $this->scanWith($this->modelStaticCallMatcher());
    }

    /** Controllers that reach a model, facade or helper by its full name inline. Shrink only. */
    private function allowedInlineFullName(): array
    {
        // 11 -> 0 in section 147: the SystemTaxSetup/Taxable blocks, two StoreCategory reads, three one-line finds/counts and the reel
        // option lists moved into services, each proven identical by AST. Nothing is allow-listed any more.
        return [];
    }

    /**
     * The markers above read `use` lines, so a controller that writes `\App\Models\Zone::where(...)` inline looked clean.
     * This closes that gap (found 2026-11-14, doc section 147): the files below were already doing it.
     */
    public function test_no_panel_controller_newly_reaches_a_model_or_helper_by_full_name(): void
    {
        $this->assertNoNewOffenders(
            'inline full-name call',
            $this->scanWith($this->inlineFullNameMatcher()),
            $this->allowedInlineFullName(),
            'move the call into a service and import nothing in the controller'
        );
    }

    public function test_no_panel_controller_newly_calls_a_central_logic_helper(): void
    {
        $this->assertNoNewOffenders(
            'CentralLogics import',
            '/^use\s+App\\\\CentralLogics\\\\/m',
            $this->allowedHelpers(),
            'resolve the value in the service/controller and pass it to the view finished'
        );
    }

    /**
     * Route model binding is fine, but a panel controller must not reach for the query builder.
     * Nothing is allow-listed here: `DB::` in a controller is new work, not legacy to ratchet.
     */
    public function test_panel_controllers_do_not_import_the_db_facade_beyond_the_baseline(): void
    {
        $found = $this->scan('/^use\s+Illuminate\\\\Support\\\\Facades\\\\DB\s*;/m');

        // Baseline was 72 (24 Admin + 15 Vendor + 33 module web) on 2026-10-07.
        // 71 after Phase 1 removed the DB::raw from Vendor/Item/CategoryController.
        // 66 after Phase 2 moved Vendor/DashboardController's order counts to OrderService.
        // 63 after Vendor/ConversationController moved its queries to the chat services.
        // 64 after Vendor/WalletController moved its queries to the payment services.
        // 65 after Vendor/DeliveryManController's queries moved to DeliveryManService.
        // 61 after Phase 2's promotion tail: Vendor/Promotion/{HappyHour,BogoOffer}Controller
        // both delegate every write to the vendor promotion services.
        // 60 after Phase 3 finished the POS split and Vendor/POSController went away.
        // 59 after Phase 4's Admin/ProvideDMEarningController moved its transaction to the service.
        // 58 after Admin/VendorTaxReportController's raw tax queries moved to OrderService.
        // 57 after Admin/SMSModuleController's addon_settings write moved to SettingService.
        // 56 after Admin/SmartBannerController's transaction moved into SmartBannerService.
        // 55 after Vendor/OrderController's dead update_shipping went (doc section 58.3) -- it was
        // the file's only DB:: use.
        // 54 after the version_4.3 merges; 53 after Admin/DatabaseSettingController's SHOW TABLES;
        // 52 after Admin/AdminTaxReportController's raw SQL moved to AdminTaxReportService;
        // 51 after Admin/DashboardController's moved to AdminDashboardService;
        // 50 after Admin/ProCustomerController's FAQ reordering moved to ProCustomerFaqService;
        // 49 after RideShare's admin earning report moved to its own service;
        // 48 after Service's admin performance reports moved to their own service;
        // 47 after Service's admin booking tax report moved to its own service;
        // 46 after Rental's admin trip tax report moved to its own service;
        // 44 after the two provider-wise tax reports (Rental + Service) moved to theirs;
        // 43 after Rental's admin dashboard moved to AdminDashboardService
        // and delete loop moved into DatabaseMaintenanceService (section 61);
        // 41 after the Rental coupon pair moved to Rental's own CouponService (section 84);
        // 40 after the provider's own tax report moved into ProviderTaxReportService (section 85);
        // 38 after the Rental banner pair moved to Rental's own BannerService (section 86);
        // 37 after the two module cashback screens moved onto the core CashBackService (section 88);
        // 35 after the Rental taxonomy pair moved into VehicleTaxonomyTrait (section 89);
        // 34 after the two provider screens moved to their services (section 91);
        // 33 after the Rental notification screen moved to its own service (section 92);
        // 31 after the two RideShare money screens moved to their services (section 94);
        // 30 after the provider tax report moved onto ServiceReportService (section 100);
        // 29 after the service catalogue's bulk import moved into ServiceManagementTrait (101);
        // 31 again after the 2026-10-28 deletion put two RideShare rider screens back;
        // 29 after ProvideRiderEarningController was redone onto RiderEarningService (section 58);
        // 27 after the ride coupon chart and the two rider payout transactions moved into their
        //    services (section 64);
        // 26 after the Service booking-transaction report moved onto ServiceReportService (66).
        // 25 after the provider bulk importer moved into ProviderListTrait (section 78) -- it was
        //    Service/Admin/ProviderController's only DB:: use.
        // 23 after the two Rental trip controllers' status and payment-status state machines moved
        //    into TripService::panelUpdateStatus/panelUpdatePaymentStatus (section 81).
        // 21 after the two Rental vehicle controllers' bulk import and the admin form's identity
        //    transaction moved into VehicleService (section 82).
        // 20 after Rental's admin provider importer moved into ProviderBulkService (section 83) --
        //    it was that controller's only DB:: use.
        // 19 after Rental's admin ReportController's 23 DB::raw() select expressions became
        //    selectRaw()/groupByRaw() -- the same SQL without the facade (section 84).
        // 18 after core Admin/VendorController's store bulk sheet moved into
        //    App\Services\Store\StoreBulkImportService (section 85) -- its only DB:: use.
        // 17 after the Service module's admin custom-request status change moved into
        //    CustomServiceBiddingService::panelAdminSetStatus (section 88).
        // 16 after the Service module's two unrouted admin category controllers moved onto
        //    ServiceCategoryService (section 89) -- refactored, not deleted, on the owner's call.
        // 15 after core Admin/BusinessSettingsController's ride-share notification write moved
        //    into NotificationMessageService::saveRideShareMessages (section 95) -- it held that
        //    controller's only three DB:: calls, so the import went with it.
        // 13 after AdminEarningReportController and CustomerController lost an import they never used (section 136).
        // 11 after ConversationController's DB::raw became `new Expression` (the same object) and DatabaseBackupController's
        //    one admins read moved to AdminService::existsById (section 136).
        // 10 after HappyHourController's enrolment transaction moved to HappyHourAdminService::enrollStores (section 136).
        // 8 after the two disbursement controllers' status changes and the store batch generation moved into DisbursementBatchService
        //    (section 137).
        // 6 after the Addon and Category bulk imports' begin/commit/rollBack moved into AddonRepository and CategoryRepository (section 138).
        // 5 after ReportController's 22 DB::raw() became `new Expression` and its two order_details subqueries moved to ItemOrderAggregateService (section 139).
        // 4 after ItemController's bulk-import transactions moved into ItemBulkService and its six detail-table statements into ItemService (section 140).
        // 3 after POSController's DB::raw became `new Expression` and a DB::rollBack() with no transaction open was dropped (section 141).
        // 2 after BogoOfferController's three enrolment transactions moved into BogoOfferAdminService (section 142).
        // 1 after AccountTransactionController's collect-cash transaction moved into AccountTransactionService::recordCollection (section 143).
        // 0 after the dead Vendor/System/SystemController's one DB::table() read moved into OrderService (section 145).
        $this->assertLessThanOrEqual(
            0,
            count($found),
            "DB facade imports in panel controllers grew past the baseline of 0:\n".implode("\n", $found)
        );

        echo sprintf("\n%-22s %3d importers (baseline 0)\n", 'DB facade', count($found));
    }

    private function assertNoNewOffenders(string $what, string|array $patternOrHits, array $allowed, string $fix): void
    {
        $found = is_array($patternOrHits) ? $patternOrHits : $this->scan($patternOrHits);

        $new = array_values(array_diff($found, $allowed));
        $cleaned = array_values(array_diff($allowed, $found));

        echo sprintf(
            "\n%-22s %3d offenders (baseline %d)%s\n",
            $what,
            count($found),
            count($allowed),
            $cleaned === [] ? '' : sprintf('  — %d now clean, prune from the list: %s', count($cleaned), implode(', ', $cleaned))
        );

        $this->assertSame([], $new, sprintf(
            "New %s in a panel controller — %s.\nIf this is a pre-existing file the baseline missed, say so in the §10 progress log before adding it.\n  %s",
            $what,
            $fix,
            implode("\n  ", $new)
        ));
    }

    /** @return list<string> repo-relative-ish labels, matching the allow-list format */
    private function scan(string $pattern): array
    {
        return $this->scanWith(fn (string $source): bool => (bool) preg_match($pattern, $source));
    }

    /** @param callable(string):bool $matches */
    private function scanWith(callable $matches): array
    {
        $roots = $this->panelControllerRoots();

        $hits = [];

        foreach ($roots as $root) {
            $path = base_path($root);

            if (! is_dir($path)) {
                continue;
            }

            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                if ($matches((string) file_get_contents($file->getPathname()))) {
                    $hits[] = $this->label(str_replace(base_path().'/', '', $file->getPathname()));
                }
            }
        }

        sort($hits);

        return $hits;
    }

    private function label(string $path): string
    {
        $path = str_replace('app/Http/Controllers/', '', $path);

        return (string) preg_replace('#^Modules/([A-Za-z]+)/Http/Controllers/Web/#', '$1/', $path);
    }
}
