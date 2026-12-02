<?php

declare(strict_types=1);

namespace App\Services\Reports;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class DomPdfRenderer
{
    /**
     * Render a Blade view into a hardened A4 PDF HTTP response.
     *
     * @param  array<string, mixed>  $data
     */
    public function render(
        string $view,
        array $data,
        string $filename,
        bool $download = false,
        string $paper = 'a4',
        string $orientation = 'portrait',
        bool $showPageNumbers = true
    ): Response {
        Pdf::setOption([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'isFontSubsettingEnabled' => true,
        ]);

        $pdf = Pdf::loadView($view, $data);
        $pdf->setPaper($paper, $orientation);

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();

        if ($showPageNumbers) {
            $dompdf->getCanvas()->page_text(
                480,
                810,
                'Page {PAGE_NUM} of {PAGE_COUNT}',
                null,
                8,
                [0.44, 0.5, 0.59]
            );
        }

        $disposition = $download ? 'attachment' : 'inline';

        return response((string) $dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
