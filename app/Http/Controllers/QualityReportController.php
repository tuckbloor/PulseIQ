<?php

namespace App\Http\Controllers;

use App\Actions\QualityAuditEvidence;
use App\Actions\QualityReport;
use App\Actions\QualityWorkExport;
use App\Models\QualityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QualityReportController extends Controller
{
    public const MODULES = [
        'documents' => 'Document control',
        'nonconformances' => 'NCR and CAPA',
        'audits' => 'Audits',
        'risks' => 'Risk management',
        'training' => 'People and training',
        'assets' => 'Assets',
        'suppliers' => 'Suppliers',
        'customers' => 'Customers',
    ];

    public function index(Request $request, QualityReport $report): Response
    {
        [$from, $to] = $this->period($request);
        $today = today()->toDateString();

        return Inertia::render('Reports', [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'today' => $today,
            'modules' => self::MODULES,
            'metrics' => $report->metrics($from, $to, $today),
            'trend' => $report->trend($from, $to),
            'workspace' => $report->workspace(),
            'savedReports' => DB::table('saved_quality_reports')->where('user_id', $request->user()->id)->orderBy('name')->get(),
        ]);
    }

    public function records(Request $request, string $module, QualityReport $report): Response
    {
        [$from, $to] = $this->period($request);
        $metric = $this->metric($request, $module);

        return Inertia::render('ReportRecords', [
            'module' => $module,
            'moduleName' => self::MODULES[$module],
            'metric' => $metric,
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'records' => $report->records($module, $metric, $from, $to, today()->toDateString())->paginate(25)->withQueryString(),
        ]);
    }

    public function recordsExport(Request $request, string $module, QualityReport $report): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $metric = $this->metric($request, $module);
        $records = $report->records($module, $metric, $from, $to, today()->toDateString());

        $rows = (function () use ($records, $module, $metric): iterable {
            yield ['Module', 'Measure', 'Item ID', 'Linked record ID', 'Title'];

            foreach ($records->lazyByIdDesc(500, 'record.id', 'row_id') as $row) {
                yield [self::MODULES[$module], $metric, (int) $row->row_id, (int) $row->id, (string) $row->title];
            }
        })();

        return $this->csv("pulseiq-{$module}-records.csv", $rows);
    }

    private function metric(Request $request, string $module): string
    {
        $metric = $request->query('metric');
        abort_unless(is_string($metric) && isset(self::MODULES[$module]), 404);

        return $metric;
    }

    public function evidence(QualityAudit $audit, QualityAuditEvidence $evidence): StreamedResponse
    {
        return $this->csv('pulseiq-'.$audit->reference().'-evidence.csv', $evidence->rows($audit));
    }

    public function summary(Request $request, QualityReport $report): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $today = today()->toDateString();
        $start = $from->toDateString();
        $end = $to->toDateString();
        $rows = (function () use ($report, $from, $to, $today, $start, $end): iterable {
            yield ['Module', 'Measure', 'Count', 'Period starts', 'Period ends', 'Snapshot date'];

            foreach ($report->metrics($from, $to, $today) as $module => $groups) {
                foreach ($groups['activity'] as $label => $value) {
                    yield [self::MODULES[$module], $label, $value, $start, $end, ''];
                }
                foreach ($groups['workload'] as $label => $value) {
                    yield [self::MODULES[$module], $label, $value, '', '', $today];
                }
            }
        })();

        return $this->csv("pulseiq-summary-{$start}-to-{$end}.csv", $rows);
    }

    public function work(QualityWorkExport $export): StreamedResponse
    {
        $today = today()->toDateString();
        $rows = (function () use ($export, $today): iterable {
            yield ['Work type', 'Reference', 'Title', 'Assigned to', 'Due date', 'Status'];
            yield from $export->rows($today);
        })();

        return $this->csv("pulseiq-open-work-{$today}.csv", $rows);
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'from' => ['required_with:to', 'date_format:Y-m-d'],
            'to' => ['required_with:from', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
        ]);
        $from = CarbonImmutable::parse($data['from'] ?? today()->subDays(89)->toDateString());
        $to = CarbonImmutable::parse($data['to'] ?? today()->toDateString());

        if ($to->greaterThan($from->addDays(365))) {
            throw ValidationException::withMessages(['to' => 'Choose a period of up to 366 days.']);
        }

        return [$from, $to];
    }

    /** @param iterable<list<string|int>> $rows */
    private function csv(string $filename, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new \RuntimeException('Unable to open the CSV output stream.');
            }

            try {
                fwrite($output, "\xEF\xBB\xBF");
                foreach ($rows as $row) {
                    $safe = array_map(
                        fn (string|int $field): string|int => is_string($field) && preg_match('/^(?:\s*[=+@-]|[\t\r\n])/u', $field)
                            ? "'".$field
                            : $field,
                        $row,
                    );
                    fputcsv($output, $safe, escape: '');
                }
            } finally {
                fclose($output);
            }
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
