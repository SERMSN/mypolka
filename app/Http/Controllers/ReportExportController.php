<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportExportRequest;
use App\Services\Cabinet\CabinetReportService;
use App\Support\Export\XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    public function export(ReportExportRequest $request, CabinetReportService $reports): StreamedResponse
    {
        $seller = $request->user()->ensureSeller();
        $type = $request->reportType();
        $format = $request->fileFormat();
        $export = $reports->exportRows($seller, $type, $request->period(), $request->marketplace());
        $reports->recordExport($seller, $type);
        $baseName = $type->value.'-'.now()->format('Y-m-d');

        if ($format === 'xlsx') {
            $content = XlsxWriter::fromRows($export['header'], $export['rows'], $type->sheetName());

            return response()->streamDownload(
                static function () use ($content): void {
                    echo $content;
                },
                $baseName.'.xlsx',
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            );
        }

        return response()->streamDownload(function () use ($export): void {
            $handle = fopen('php://output', 'wb');

            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $export['header'], ';', '"', '');

            foreach ($export['rows'] as $row) {
                fputcsv($handle, $row, ';', '"', '');
            }

            fclose($handle);
        }, $baseName.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
