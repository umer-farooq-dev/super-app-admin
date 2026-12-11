<?php

namespace App\Services\System;

use Illuminate\Contracts\View\View;
use Mpdf\Mpdf;

class PdfService
{
    public function download(View $view, string $filePrefix, mixed $filePostfix): void
    {
        $mpdf = new Mpdf([
            'tempDir' => storage_path('tmp'),
            'default_font' => 'Inter',
            'mode' => 'utf-8',
            'format' => [190, 250],
        ]);

        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont = true;

        $html = str_replace(
            [asset('storage/app/public'), asset('public')],
            [storage_path('app/public'), public_path()],
            $view->render()
        );

        $mpdf->WriteHTML($html);
        $mpdf->Output($filePrefix.$filePostfix.'.pdf', 'D');
    }
}
