<?php

namespace App\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class QualityWorkExport
{
    /** @return iterable<array{string, string, string, string, string, string}> */
    public function rows(string $today): iterable
    {
        yield from $this->work(
            DB::table('document_revisions as work')
                ->join('controlled_documents as document', 'document.id', '=', 'work.controlled_document_id')
                ->leftJoin('users as reviewer', 'reviewer.id', '=', 'work.reviewer_id')
                ->where('work.status', 'in_review')->whereNotNull('work.review_due_on')
                ->select('work.id as row_id', 'document.code as reference', 'document.title as title', 'reviewer.name as owner', 'work.review_due_on as due_on'),
            'Document review', $today,
        );

        yield from $this->work(
            DB::table('document_distributions as work')
                ->join('document_revisions as revision', 'revision.id', '=', 'work.document_revision_id')
                ->join('controlled_documents as document', 'document.id', '=', 'revision.controlled_document_id')
                ->where('revision.status', 'published')->whereNull('work.acknowledged_at')
                ->select('work.id as row_id', 'document.code as reference', 'document.title as title', 'work.recipient_name as owner', 'work.due_on'),
            'Document acknowledgment', $today,
        );

        yield from $this->work(
            DB::table('capa_actions as work')->whereNull('work.completed_at')
                ->select('work.id as row_id', 'work.nonconformance_id as reference', 'work.title', 'work.assignee_name as owner', 'work.due_on'),
            'CAPA action', $today, 'NCR',
        );

        yield from $this->work(
            DB::table('nonconformances as work')->leftJoin('users as verifier', 'verifier.id', '=', 'work.verifier_id')
                ->where('work.status', 'verification')->whereNotNull('work.verification_due_on')
                ->select('work.id as row_id', 'work.id as reference', 'work.title', 'verifier.name as owner', 'work.verification_due_on as due_on'),
            'Effectiveness check', $today, 'NCR',
        );

        yield from $this->work(
            DB::table('quality_audits as work')->whereNull('work.closed_at')
                ->select('work.id as row_id', 'work.id as reference', 'work.title', 'work.auditor_name as owner', 'work.scheduled_on as due_on'),
            'Audit', $today, 'AUD',
        );

        yield from $this->work(
            DB::table('quality_risks as work')->whereNull('work.closed_at')
                ->select('work.id as row_id', 'work.id as reference', 'work.title', 'work.owner_name as owner', 'work.review_due_on as due_on'),
            'Risk review', $today, 'RSK',
        );

        yield from $this->work(
            DB::table('risk_mitigations as work')->whereNull('work.completed_at')
                ->select('work.id as row_id', 'work.quality_risk_id as reference', 'work.title', 'work.assignee_name as owner', 'work.due_on'),
            'Risk mitigation', $today, 'RSK',
        );

        yield from $this->work(
            DB::table('training_records as work')
                ->leftJoin('document_revisions as revision', 'revision.id', '=', 'work.document_revision_id')
                ->where('work.status', 'assigned')
                ->where(fn (Builder $query) => $query->whereNull('work.document_revision_id')->orWhere('revision.status', 'published'))
                ->select('work.id as row_id', 'work.id as reference', 'work.title', 'work.learner_name as owner', 'work.due_on'),
            'Training or qualification', $today,
        );

        yield from $this->work(
            DB::table('asset_services as work')->join('quality_assets as asset', 'asset.id', '=', 'work.quality_asset_id')
                ->whereNull('work.completed_at')
                ->select('work.id as row_id', 'asset.tag as reference', 'asset.name as title', 'work.assignee_name as owner', 'work.due_on'),
            'Equipment service', $today,
        );

        yield from $this->work(
            DB::table('quality_suppliers as work')->whereNotNull('work.next_review_on')
                ->select('work.id as row_id', 'work.code as reference', 'work.name as title', 'work.next_review_on as due_on'),
            'Supplier review', $today,
        );

        yield from $this->work(
            DB::table('customer_feedback as work')->whereNull('work.closed_at')->whereNull('work.responded_on')->whereNotNull('work.due_on')
                ->select('work.id as row_id', 'work.id as reference', 'work.title', 'work.due_on'),
            'Customer response', $today, 'CUS',
        );
    }

    /** @return iterable<array{string, string, string, string, string, string}> */
    private function work(Builder $query, string $type, string $today, ?string $prefix = null): iterable
    {
        foreach ($query->lazyById(500, 'work.id', 'row_id') as $row) {
            yield [
                $type,
                $prefix === null ? (string) $row->reference : sprintf('%s-%04d', $prefix, $row->reference),
                (string) $row->title,
                (string) ($row->owner ?? ''),
                (string) $row->due_on,
                match (true) {
                    $row->due_on < $today => 'Overdue',
                    $row->due_on === $today => 'Due today',
                    default => 'Upcoming',
                },
            ];
        }
    }
}
