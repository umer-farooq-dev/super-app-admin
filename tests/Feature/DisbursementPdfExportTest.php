<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Disbursement;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The disbursement PDF export must send a PDF and nothing else (D-99, doc section 117).
 *
 * `PdfService::download()` writes the PDF straight to output and returns `void` -- mPDF's 'D'
 * destination ends in `break`, not `exit`. Both export methods used to fall through from the pdf
 * branch into `return Excel::download(...xlsx)` at the end of the method, so the response carried a
 * complete spreadsheet appended to the PDF the browser was already saving.
 *
 * This is a route-level test on purpose. The defect was not in a query or a service, it was in
 * which lines kept running after the PDF had been written, and only an end-to-end request shows it.
 */
class DisbursementPdfExportTest extends TestCase
{
    use DatabaseTransactions;

    private function asAdmin(): void
    {
        $admin = Admin::where('role_id', 1)->first();
        if (! $admin) {
            $this->markTestSkipped('no admin to act as');
        }
        $this->actingAs($admin, 'admin')
            ->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token]);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function exportScreens(): array
    {
        return [
            'store disbursement' => ['store', 'store-disbursement'],
            'delivery man disbursement' => ['delivery_man', 'dm-disbursement'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('exportScreens')]
    public function test_the_pdf_export_writes_a_pdf_and_appends_nothing(string $createdFor, string $segment): void
    {
        $this->asAdmin();

        $id = Disbursement::where('created_for', $createdFor)->value('id');
        if (! $id) {
            $this->markTestSkipped("no {$createdFor} disbursement to export");
        }

        ob_start();
        $response = $this->get("admin/transactions/{$segment}/export/{$id}/pdf");
        $written = (string) ob_get_clean();

        $response->assertNoContent();

        $this->assertSame(
            '',
            (string) $response->getContent(),
            'the pdf export must return an empty body -- anything here is appended to the PDF the browser is saving'
        );

        $this->assertStringStartsWith(
            '%PDF-',
            $written,
            'the pdf export must still write a PDF; only the response body following it was removed'
        );

        $this->assertStringNotContainsString(
            'spreadsheetml',
            (string) $response->headers->get('content-type'),
            'the pdf export must not answer with spreadsheet headers'
        );
    }

    /** The other two formats were untouched by the fix and must keep working. */
    #[\PHPUnit\Framework\Attributes\DataProvider('exportScreens')]
    public function test_the_csv_and_excel_exports_still_download(string $createdFor, string $segment): void
    {
        $this->asAdmin();

        $id = Disbursement::where('created_for', $createdFor)->value('id');
        if (! $id) {
            $this->markTestSkipped("no {$createdFor} disbursement to export");
        }

        foreach (['csv' => 'Disbursement.csv', 'excel' => 'Disbursement.xlsx'] as $type => $filename) {
            $response = $this->get("admin/transactions/{$segment}/export/{$id}/{$type}");

            $response->assertOk();
            $this->assertStringContainsString(
                $filename,
                (string) $response->headers->get('content-disposition'),
                "the {$type} export must still download {$filename}"
            );
        }
    }
}
