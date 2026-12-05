<?php

namespace App\Actions;

use App\Models\Nonconformance;
use App\Models\QualityAudit;

class QualityAuditEvidence
{
    /** @return iterable<list<string|int>> */
    public function rows(QualityAudit $audit): iterable
    {
        $checks = $audit->checks()->orderBy('id')->get();
        $findings = Nonconformance::query()->whereKey($checks->pluck('nonconformance_id')->filter()->unique())
            ->with(['actions' => fn ($query) => $query->orderBy('id'), 'activities' => fn ($query) => $query->orderBy('id')])
            ->get()->keyBy('id');

        yield ['Type', 'Reference', 'Item', 'Status or outcome', 'Person', 'Date', 'Evidence or details'];
        yield ['Audit', $audit->reference(), $audit->title, $audit->closed_at ? 'Closed' : 'Open', $audit->auditor_name ?? '', $audit->scheduled_on, $audit->scope];

        foreach ($checks as $check) {
            yield ['Checklist', $audit->reference(), $check->question, $check->outcome ?? 'Unanswered', $check->answered_by_name ?? '', $check->answered_at?->toDateTimeString() ?? '', $check->evidence ?? ''];

            $finding = $findings->get($check->nonconformance_id);
            if ($finding === null) {
                continue;
            }

            $reference = $finding->reference();
            yield ['NCR', $reference, $finding->title, $finding->status, $finding->reporter_name ?? '', (string) $finding->occurred_on,
                implode("\n", array_filter([$finding->description, $finding->containment, $finding->root_cause]))];

            foreach ($finding->actions as $action) {
                yield ['CAPA action', $reference, $action->title, $action->completed_at ? 'Complete' : 'Open', $action->assignee_name, (string) ($action->completed_at ?? $action->due_on), $action->evidence ?? $action->instructions];
            }

            foreach ($finding->activities as $activity) {
                yield ['NCR history', $reference, $activity->event, '', $activity->actor_name ?? '', $activity->created_at->toDateTimeString(), $activity->details ?? ''];
            }
        }

        if ($audit->closed_at !== null) {
            yield ['Audit closure', $audit->reference(), $audit->title, 'Closed', $audit->closed_by_name ?? '', $audit->closed_at->toDateTimeString(), ''];
        }
    }
}
