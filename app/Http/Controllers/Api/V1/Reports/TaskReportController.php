<?php

namespace App\Http\Controllers\Api\V1\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Reports\TaskReportRequest;
use App\Services\Report\TaskReportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaskReportController extends Controller
{
    public function __construct(
        protected TaskReportService $reports,
    ) {}

    /**
     * Show task results for each project, team or person.
     */
    public function index(TaskReportRequest $request): JsonResponse
    {
        return ApiResponse::success(
            data: $this->reports->report($request->user(), $request->validated()),
            message: 'Report retrieved successfully.'
        );
    }

    /**
     * Download the same results as a CSV file.
     */
    public function export(TaskReportRequest $request): StreamedResponse
    {
        $filters = $request->validated();
        $report = $this->reports->report($request->user(), $filters);

        return response()->streamDownload(function () use ($filters, $report): void {
            $file = fopen('php://output', 'w');
            // The byte order mark lets Excel recognise names with accents or Arabic letters.
            fwrite($file, "\u{FEFF}");
            fputcsv($file, [Str::ucfirst($filters['group']), 'Total tasks', 'Done', 'Open', 'Overdue', 'Cancelled', 'Completed %'], escape: '');
            foreach ([...$report['rows'], $report['totals']] as $row) {
                fputcsv($file, [
                    $this->plainText($row['name']), $row['total'], $row['done'], $row['open'], $row['overdue'], $row['cancelled'], $row['completion'],
                ], escape: '');
            }
            fclose($file);
        }, "tasks-by-{$filters['group']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Stop spreadsheet programs from running a name as a formula.
     */
    private function plainText(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
