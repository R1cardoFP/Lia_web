<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;

class PdfDownloadService
{
    public function download($view, array $data, $filename)
    {
        $options = new Options();
        $options->setChroot(realpath(base_path()));
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $dompdf->setPaper('a4', 'portrait');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}
