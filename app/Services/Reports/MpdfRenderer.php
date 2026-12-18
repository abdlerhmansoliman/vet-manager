<?php

declare(strict_types=1);

namespace App\Services\Reports;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class MpdfRenderer
{
    /**
     * Render a Blade view into an mPDF response with full Arabic/RTL support.
     *
     * @param  array<string, mixed>  $data
     */
    public function render(
        string $view,
        array $data,
        string $filename,
        bool $download = false,
        string $paper = 'A4',
        string $orientation = 'portrait',
        bool $showPageNumbers = true
    ): Response {
        $isRtl = app()->getLocale() === 'ar';

        $tempDir = storage_path('app/mpdf');
        if (! File::isDirectory($tempDir)) {
            File::makeDirectory($tempDir, 0755, true);
        }

        $format = strtoupper($paper);
        if (strtolower($orientation) === 'landscape') {
            $format .= '-L';
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $format,
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 14,
            'margin_bottom' => 16,
            'margin_footer' => 8,
            'tempDir' => $tempDir,
            'default_font' => 'dejavusans',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);

        $mpdf->SetDirectionality($isRtl ? 'rtl' : 'ltr');

        if ($showPageNumbers) {
            $mpdf->SetFooter([
                'odd' => [
                    'R' => [
                        'content' => $isRtl ? 'صفحة {PAGENO} من {nbpg}' : 'Page {PAGENO} of {nbpg}',
                        'font-size' => 8,
                        'color' => '#64748b',
                    ],
                    'line' => 0,
                ],
                'even' => [
                    'R' => [
                        'content' => $isRtl ? 'صفحة {PAGENO} من {nbpg}' : 'Page {PAGENO} of {nbpg}',
                        'font-size' => 8,
                        'color' => '#64748b',
                    ],
                    'line' => 0,
                ],
            ]);
        }

        $html = view($view, $data)->render();
        $mpdf->WriteHTML($html);

        $output = $mpdf->Output($filename, Destination::STRING_RETURN);
        $disposition = $download ? 'attachment' : 'inline';

        return response($output, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
        ]);
    }
}
