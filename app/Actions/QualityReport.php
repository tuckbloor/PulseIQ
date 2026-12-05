<?php

namespace App\Actions;

use App\Models\QualityAsset;
use App\Models\TrainingRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

class QualityReport
{
    /**
     * @return array<string, array{activity: array<string, int>, workload: array<string, int>}>
     */
    public function metrics(CarbonImmutable $from, CarbonImmutable $to, string $today): array
    {
        $metrics = [];

        foreach ($this->queries($from, $to, $today) as $module => $groups) {
            $metrics[$module] = [
                'activity' => array_map(fn (Query $query): int => $query->count(), $groups['activity']),
                'workload' => array_map(fn (Query $query): int => $query->count(), $groups['workload']),
            ];
        }

        return $metrics;
    }

    public function records(string $module, string $metric, CarbonImmutable $from, CarbonImmutable $to, string $today): Query
    {
        $groups = $this->queries($from, $to, $today)[$module] ?? [];
        $query = $groups['activity'][$metric] ?? $groups['workload'][$metric] ?? abort(404);
        $sourceTable = $query->from;
        if (! is_string($sourceTable)) {
            throw new \LogicException('Report queries must select from a named table.');
        }
        $table = explode(' ', $sourceTable)[0];
        $source = $table === 'document_distributions' ? 'assignment' : $table;
        $query = DB::query()->fromSub($query->select("$source.*"), 'record');

        [$id, $title] = match ($table) {
            'document_revisions', 'document_distributions' => ['report_document.id', 'report_document.title'],
            'capa_actions' => ['record.nonconformance_id', 'record.title'],
            'risk_mitigations' => ['record.quality_risk_id', 'record.title'],
            'asset_services' => ['report_asset.id', 'report_asset.name'],
            'supplier_assessments', 'supplier_incidents' => ['report_supplier.id', 'report_supplier.name'],
            'quality_assets', 'quality_suppliers' => ['record.id', 'record.name'],
            default => ['record.id', 'record.title'],
        };

        match ($table) {
            'document_revisions' => $query->join('controlled_documents as report_document', 'report_document.id', '=', 'record.controlled_document_id'),
            'document_distributions' => $query
                ->join('document_revisions as report_revision', 'report_revision.id', '=', 'record.document_revision_id')
                ->join('controlled_documents as report_document', 'report_document.id', '=', 'report_revision.controlled_document_id'),
            'asset_services' => $query->join('quality_assets as report_asset', 'report_asset.id', '=', 'record.quality_asset_id'),
            'supplier_assessments', 'supplier_incidents' => $query->join('quality_suppliers as report_supplier', 'report_supplier.id', '=', 'record.quality_supplier_id'),
            default => null,
        };

        return $query->select('record.id as row_id', "$id as id", "$title as title")
            ->when($table === 'customer_feedback', fn (Query $query) => $query->addSelect('record.quality_customer_id as customer_id'))
            ->orderByDesc('record.id');
    }

    /** @return array<string, array{activity: array<string, Query>, workload: array<string, Query>}> */
    private function queries(CarbonImmutable $from, CarbonImmutable $to, string $today): array
    {
        $during = fn (string $table, string $column): Query => $this->between($table, $column, $from, $to);

        return [
            'documents' => [
                'activity' => [
                    'Revisions published' => $during('document_revisions', 'published_at'),
                    'Copies acknowledged' => $during('document_distributions as assignment', 'assignment.acknowledged_at'),
                ],
                'workload' => [
                    'Reviews overdue' => DB::table('document_revisions')->where('status', 'in_review')->where('review_due_on', '<', $today),
                    'Acknowledgments overdue' => DB::table('document_distributions as assignment')
                        ->join('document_revisions as revision', 'revision.id', '=', 'assignment.document_revision_id')
                        ->where('revision.status', 'published')->whereNull('assignment.acknowledged_at')->where('assignment.due_on', '<', $today),
                ],
            ],
            'nonconformances' => [
                'activity' => [
                    'NCRs reported' => $during('nonconformances', 'created_at'),
                    'NCRs closed' => $during('nonconformances', 'closed_at'),
                    'CAPA actions completed' => $during('capa_actions', 'completed_at'),
                ],
                'workload' => [
                    'Open NCRs' => DB::table('nonconformances')->whereNull('closed_at'),
                    'CAPA actions overdue' => DB::table('capa_actions')->whereNull('completed_at')->where('due_on', '<', $today),
                    'Effectiveness checks overdue' => DB::table('nonconformances')->where('status', 'verification')->where('verification_due_on', '<', $today),
                ],
            ],
            'audits' => [
                'activity' => [
                    'Audits scheduled for period' => $this->between('quality_audits', 'scheduled_on', $from, $to, dateOnly: true),
                    'Audits closed' => $during('quality_audits', 'closed_at'),
                ],
                'workload' => [
                    'Open audits overdue' => DB::table('quality_audits')->whereNull('closed_at')->where('scheduled_on', '<', $today),
                ],
            ],
            'risks' => [
                'activity' => [
                    'Risks logged' => $during('quality_risks', 'created_at'),
                    'Risks closed' => $during('quality_risks', 'closed_at'),
                ],
                'workload' => [
                    'Open risks' => DB::table('quality_risks')->whereNull('closed_at'),
                    'Risk reviews overdue' => DB::table('quality_risks')->whereNull('closed_at')->where('review_due_on', '<', $today),
                    'Mitigations overdue' => DB::table('risk_mitigations')->whereNull('completed_at')->where('due_on', '<', $today),
                ],
            ],
            'training' => [
                'activity' => [
                    'Training and qualifications assigned' => $during('training_records', 'created_at'),
                    'Completions verified' => DB::table('training_records')->where('status', 'verified')
                        ->whereBetween('reviewed_at', [$from->startOfDay(), $to->endOfDay()]),
                ],
                'workload' => [
                    'Assignments overdue' => TrainingRecord::query()->where('status', 'assigned')->where('due_on', '<', $today)
                        ->whereDoesntHave('revision', fn (Builder $query) => $query->where('status', 'superseded'))->toBase(),
                    'Expired or superseded records' => TrainingRecord::query()->where(fn (Builder $query) => $query
                        ->where(fn (Builder $verified) => $verified->where('status', 'verified')->where('expires_on', '<', $today))
                        ->orWhereHas('revision', fn (Builder $revision) => $revision->where('status', 'superseded')))->toBase(),
                ],
            ],
            'assets' => [
                'activity' => [
                    'Services completed' => $during('asset_services', 'completed_at'),
                    'Failed service results' => DB::table('asset_services')->where('outcome', 'failed')
                        ->whereBetween('completed_at', [$from->startOfDay(), $to->endOfDay()]),
                ],
                'workload' => [
                    'Equipment on hold' => QualityAsset::query()->where(fn (Builder $query) => $query
                        ->whereHas('latestCalibration', fn (Builder $result) => $result->where('outcome', 'failed'))
                        ->orWhereHas('latestInspection', fn (Builder $result) => $result->where('outcome', 'failed'))
                        ->orWhereHas('latestMaintenance', fn (Builder $result) => $result->where('outcome', 'failed')))->toBase(),
                    'Services overdue' => DB::table('asset_services')->whereNull('completed_at')->where('due_on', '<', $today),
                ],
            ],
            'suppliers' => [
                'activity' => [
                    'Supplier assessments recorded' => $during('supplier_assessments', 'created_at'),
                    'Supplier defects reported' => $during('supplier_incidents', 'created_at'),
                ],
                'workload' => [
                    'Approved suppliers' => DB::table('quality_suppliers')->where('status', 'approved'),
                    'Supplier reviews overdue' => DB::table('quality_suppliers')->where('next_review_on', '<', $today),
                ],
            ],
            'customers' => [
                'activity' => [
                    'Complaints received' => DB::table('customer_feedback')->where('type', 'complaint')
                        ->whereBetween('received_on', [$from->toDateString(), $to->toDateString()]),
                    'Complaints closed' => DB::table('customer_feedback')->where('type', 'complaint')
                        ->whereBetween('closed_at', [$from->startOfDay(), $to->endOfDay()]),
                ],
                'workload' => [
                    'Open complaints' => DB::table('customer_feedback')->where('type', 'complaint')->whereNull('closed_at'),
                    'Customer responses overdue' => DB::table('customer_feedback')->whereNull('responded_on')
                        ->whereNull('closed_at')->where('due_on', '<', $today),
                ],
            ],
        ];
    }

    /** @return list<array{month: string, reported: int, closed: int}> */
    public function trend(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $months = [];

        for ($month = $from->startOfMonth(); $month->lte($to); $month = $month->addMonth()) {
            $start = $month->lt($from) ? $from : $month;
            $end = $month->endOfMonth()->lt($to) ? $month->endOfMonth() : $to;
            $months[] = [
                'month' => $month->toDateString(),
                'reported' => $this->between('nonconformances', 'created_at', $start, $end)->count(),
                'closed' => $this->between('nonconformances', 'closed_at', $start, $end)->count(),
            ];
        }

        return $months;
    }

    /** @return array{members: int, administrators: int, reviewers: int, unassigned: int} */
    public function workspace(): array
    {
        return [
            'members' => User::query()->whereIn('quality_role', User::QUALITY_ROLES)->count(),
            'administrators' => User::query()->where('quality_role', 'manager')->count(),
            'reviewers' => User::query()->where('quality_role', 'reviewer')->count(),
            'unassigned' => User::query()->whereNull('quality_role')->count(),
        ];
    }

    private function between(string $table, string $column, CarbonImmutable $from, CarbonImmutable $to, bool $dateOnly = false): Query
    {
        if ($dateOnly) {
            return DB::table($table)->whereBetween($column, [$from->toDateString(), $to->toDateString()]);
        }

        return DB::table($table)->whereBetween($column, [$from->startOfDay(), $to->endOfDay()]);
    }
}
