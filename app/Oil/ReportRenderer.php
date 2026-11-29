<?php

namespace App\Oil;

use App\Models\OilSample;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;

/**
 * Turns an approved reading into the oil analysis report: an HTML document
 * (also shown in the browser) rendered to PDF with mPDF, on the company
 * letterhead set under Oil settings. The PDF is kept in private storage.
 */
final class ReportRenderer
{
    public const LETTERHEAD_KEY = 'oil_report_letterhead';

    public const FOOTER_KEY = 'oil_report_footer';

    public function __construct(private readonly TrendService $trends = new TrendService) {}

    public function html(OilSample $sample, bool $forPdf = false): string
    {
        $sample->loadMissing(['values', 'point.asset.plant.site.customer', 'approver', 'creator']);
        $previous = $sample->previous();

        return view('oil.report_document', [
            'sample' => $sample,
            'point' => $sample->point,
            'asset' => $sample->point->asset,
            'plant' => $sample->point->asset->plant,
            'site' => $sample->point->asset->plant->site,
            'customer' => $sample->point->asset->plant->site->customer,
            'previous' => $previous,
            'changes' => $this->trends->compare($sample, $previous),
            'letterhead' => $this->letterheadDataUri(),
            'company' => (string) SystemSetting::valueFor('company_name', config('app.name')),
            'footer' => (string) SystemSetting::valueFor(self::FOOTER_KEY, ''),
            'forPdf' => $forPdf,
        ])->render();
    }

    /** Renders the PDF, stores it privately and returns its storage path. */
    public function storePdf(OilSample $sample): string
    {
        $path = 'oil-reports/'.$sample->sample_date->format('Y').'/'.$sample->report_no.'.pdf';
        Storage::put($path, $this->pdf($sample));

        return $path;
    }

    public function pdf(OilSample $sample): string
    {
        $html = $this->html($sample, true);
        if (! class_exists(Mpdf::class)) {
            throw new \RuntimeException('The PDF library (mPDF) is missing from this release.');
        }

        $tmp = storage_path('app/mpdf-tmp');
        is_dir($tmp) || @mkdir($tmp, 0775, true);
        // Large embedded images can exceed PCRE's default backtrack limit.
        @ini_set('pcre.backtrack_limit', '5000000');

        $mpdf = new Mpdf([
            'tempDir' => $tmp,
            'format' => 'A4',
            'margin_left' => 14, 'margin_right' => 14, 'margin_top' => 14, 'margin_bottom' => 18,
            'default_font' => 'dejavusans',
        ]);
        $mpdf->SetTitle('Oil analysis report '.$sample->report_no);
        $mpdf->SetAuthor((string) SystemSetting::valueFor('company_name', config('app.name')));
        $mpdf->SetHTMLFooter('<div style="font-size:8pt;color:#667085;text-align:center">Report '.e($sample->report_no).' · Page {PAGENO} of {nbpg}</div>');
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', 'S');
    }

    private function letterheadDataUri(): ?string
    {
        $path = SystemSetting::valueFor(self::LETTERHEAD_KEY);
        if (! $path || ! Storage::exists($path)) {
            return null;
        }

        return 'data:'.(Storage::mimeType($path) ?: 'image/png').';base64,'.base64_encode(Storage::get($path));
    }
}
