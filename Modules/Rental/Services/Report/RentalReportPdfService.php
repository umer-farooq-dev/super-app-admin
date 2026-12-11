<?php

namespace Modules\Rental\Services\Report;

use App\CentralLogics\Helpers;
use App\Models\BusinessSetting;
use App\Services\BaseService;
use App\Services\System\BusinessSettingService;
use Illuminate\Support\Facades\View;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Entities\TripTransaction;

/**
 * The two PDFs the rental reports hand out: a trip transaction statement and a trip invoice.
 *
 * `Helpers::gen_mpdf()` writes the document straight to the response, so these return nothing --
 * the controller's own return value is what it had before.
 */
class RentalReportPdfService extends BaseService
{
    /** A statement for one trip transaction. */
    public function statement(mixed $transactionId): void
    {
        $company_phone = Helpers::get_business_settings('phone', false);
        $company_email = Helpers::get_business_settings('email_address', false);
        $company_name = Helpers::get_business_settings('business_name', false);
        $company_web_logo = Helpers::get_full_url(
            'business',
            Helpers::get_business_settings('logo', false),
            app(BusinessSettingService::class)->findStorageDisk('logo')
        );
        $footer_text = Helpers::get_business_settings('footer_text', false);

        $trip_transaction = TripTransaction::with('trip', 'trip.trip_details', 'trip.customer', 'trip.provider', 'trip.proDiscount')
            ->where('id', $transactionId)
            ->first();

        $mpdf_view = View::make(
            'rental::admin.report.trip-transaction-statement',
            compact('trip_transaction', 'company_phone', 'company_name', 'company_email', 'company_web_logo', 'footer_text')
        );

        Helpers::gen_mpdf($mpdf_view, 'trip_trans_statement', $trip_transaction->id);
    }

    /** An invoice for one trip. The id arrives base64-encoded in the URL. */
    public function tripInvoice(mixed $encodedTripId): void
    {
        $id = base64_decode($encodedTripId);
        $trip = Trips::with('proDiscount')->findOrFail($id);
        $BusinessData = Helpers::get_business_settings_many(['footer_text', 'email_address']);
        $logo = BusinessSetting::where('key', 'logo')->first();

        $mpdf_view = View::make('email-templates.pdf-rental.trip-invoice', compact('trip', 'BusinessData', 'logo'));

        Helpers::gen_mpdf(view: $mpdf_view, file_prefix: 'TripInvoice', file_postfix: $id);
    }

    /**
     * The three payment-method totals the provider summary prints.
     *
     * The rows arrive in a fixed order (cash, digital, wallet) from the grouped query; a missing
     * row is a zero, and an empty result is a plain 0 rather than a formatted one -- which is what
     * the screen did when it built these three by hand.
     */
    public function paymentTotals(mixed $rows): array
    {
        $keys = ['cash_payments', 'digital_payments', 'wallet_payments'];
        $out = [];

        foreach ($keys as $index => $key) {
            $out[$key] = count($rows) > 0
                ? Helpers::format_currency(isset($rows[$index]) ? $rows[$index]->total_trip_amount : 0)
                : 0;
        }

        return $out;
    }
}
