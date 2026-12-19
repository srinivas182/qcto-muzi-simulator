<?php

declare(strict_types=1);

namespace App\Documents;

use Dompdf\Dompdf;
use Dompdf\Options;

/** SF-3a: renders a Blade view to an A4 PDF with no remote loading (images are embedded data URIs). */
final class PdfDocument
{
    /** @param array<string, mixed> $data */
    public static function render(string $view, array $data, string $paper = 'A4', string $orientation = 'portrait'): string
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view($view, $data)->render());
        $pdf->setPaper($paper, $orientation);
        $pdf->render();

        return (string) $pdf->output();
    }
}
