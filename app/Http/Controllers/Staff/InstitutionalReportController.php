<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogService;
use App\Services\InstitutionalReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class InstitutionalReportController extends Controller
{
    public function __construct(
        private readonly InstitutionalReportService $reportService,
        private readonly ActivityLogService $activityLogService
    ) {
    }

    public function exportPdf(Request $request, string $reportType)
    {
        abort_unless(InstitutionalReportService::isValidReportType($reportType), 404);

        $user = $request->user();
        $filters = $this->reportService->parseFilters($request, $user);
        $report = $this->reportService->buildReport($reportType, $user, $filters);

        $this->logExport($reportType, 'pdf', $report['meta']['title'], $filters);

        $pdf = Pdf::loadView('pdf.reports.institutional', ['report' => $report])
            ->setPaper('a4', 'portrait')
            ->setOption(['isRemoteEnabled' => false]);

        $filename = $this->buildFilename($reportType, $filters['academic_year'], 'pdf');

        return $pdf->stream($filename);
    }

    public function exportCsv(Request $request, string $reportType)
    {
        abort_unless(InstitutionalReportService::isValidReportType($reportType), 404);

        $user = $request->user();
        $filters = $this->reportService->parseFilters($request, $user);
        $report = $this->reportService->buildReport($reportType, $user, $filters);
        $csvRows = $this->reportService->toCsvRows($report);

        $this->logExport($reportType, 'csv', $report['meta']['title'], $filters);

        $filename = $this->buildFilename($reportType, $filters['academic_year'], 'csv');

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename={$filename}",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = static function () use ($csvRows): void {
            $file = fopen('php://output', 'w');
            foreach ($csvRows as $row) {
                fputcsv($file, $row);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    private function buildFilename(string $reportType, ?string $academicYear, string $extension): string
    {
        $prefix = InstitutionalReportService::reportCatalog()[$reportType]['filename_prefix'];
        $aySlug = $academicYear ? preg_replace('/[^A-Za-z0-9_-]/', '-', $academicYear) : 'all-years';

        return "{$prefix}-{$aySlug}.{$extension}";
    }

    private function logExport(string $reportType, string $format, string $title, array $filters): void
    {
        $ayText = $filters['academic_year'] ? " for A.Y. {$filters['academic_year']}" : ' (All Academic Years)';

        $this->activityLogService->log(
            action: 'report.institutional_exported',
            module: 'Reports',
            description: "Exported {$title} (" . strtoupper($format) . "){$ayText}.",
            newValues: array_filter([
                'report_type' => $reportType,
                'format' => $format,
                'academic_year' => $filters['academic_year'],
                'year_level' => $filters['year_level'],
                'department_id' => $filters['department_id'],
                'program_id' => $filters['program_id'],
                'section' => $filters['section'],
                'date_from' => $filters['date_from'],
                'date_to' => $filters['date_to'],
            ], fn ($v) => $v !== null && $v !== ''),
        );
    }
}
