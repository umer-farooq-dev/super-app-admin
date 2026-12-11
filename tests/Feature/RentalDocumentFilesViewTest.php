<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Modules\Rental\Entities\RentalCustomerDocument;
use Tests\TestCase;

/** AP-016: document files get a download link; a file missing from storage shows a placeholder. */
class RentalDocumentFilesViewTest extends TestCase
{
    public function test_files_have_download_links_and_missing_files_show_a_placeholder(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put(RentalCustomerDocument::IMAGE_DIR.'/front.webp', 'x');

        $document = new RentalCustomerDocument([
            'storage' => 'public',
            'images' => [['name' => 'front.webp', 'type' => 'image'], ['name' => 'gone.pdf', 'type' => 'pdf']],
        ]);

        $html = view('rental::shared._customer-document-files', ['document' => $document])->render();

        $this->assertStringContainsString('download="front.webp"', $html);
        $this->assertStringContainsString('File not available', $html);
        $this->assertStringNotContainsString('gone.pdf', $html);
    }
}
