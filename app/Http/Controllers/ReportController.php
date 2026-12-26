<?php

namespace App\Http\Controllers;

use App\Http\Requests\Report\ReportFilterRequest;
use App\Services\CashFlowReportService;
use App\Services\SalesReportService;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private SalesReportService $salesReport,
        private CashFlowReportService $cashFlowReport,
    ) {}

    /**
     * Laporan penjualan dan laba kotor untuk admin.
     */
    public function index(ReportFilterRequest $request): View
    {
        [$from, $to] = $request->dateRange();

        return view('reports.index', array_merge($this->salesReport->build($from, $to), [
            'byBranch' => $this->salesReport->byBranch($from, $to),
            'from' => $from,
            'to' => $to,
        ]));
    }

    /**
     * Ekspor rincian item terjual ke CSV.
     */
    public function export(ReportFilterRequest $request): StreamedResponse
    {
        [$from, $to] = $request->dateRange();

        $rows = $this->salesReport->exportRows($from, $to);

        $filename = 'laporan-penjualan-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');

            // BOM agar Excel membaca UTF-8 dengan benar.
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, SalesReportService::EXPORT_HEADERS);

            foreach ($rows as $row) {
                fputcsv($out, $row);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Laporan arus kas: penerimaan tunai/non-tunai, refund, dan arus kas bersih.
     */
    public function cashFlow(ReportFilterRequest $request): View
    {
        [$from, $to] = $request->dateRange();

        return view('reports.cash-flow', array_merge($this->cashFlowReport->build($from, $to), [
            'from' => $from,
            'to' => $to,
        ]));
    }
}
