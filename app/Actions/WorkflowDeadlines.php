<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class WorkflowDeadlines
{
    public function __construct(private WorkflowSettings $settings) {}

    /** @return array{reminders: list<object>, escalations: list<object>} */
    public function forUser(User $user): array
    {
        $settings = $this->settings->values();
        $today = today();

        return [
            'reminders' => $this->upTo($today->addDays((int) $settings['reminder_days'])->toDateString(), $user),
            'escalations' => $user->quality_role === 'manager'
                ? $this->upTo($today->subDays((int) $settings['escalation_days'])->toDateString())
                : [],
        ];
    }

    /** @return list<object> */
    private function upTo(string $cutoff, ?User $user = null): array
    {
        $queries = [
            [DB::table('document_revisions as work')
                ->join('controlled_documents as parent', 'parent.id', '=', 'work.controlled_document_id')
                ->where('work.status', 'in_review'), 'document', 'Document review', 'parent.id', 'parent.title', 'work.review_due_on', 'work.reviewer_id'],
            [DB::table('document_distributions as work')
                ->join('document_revisions as revision', 'revision.id', '=', 'work.document_revision_id')
                ->join('controlled_documents as parent', 'parent.id', '=', 'revision.controlled_document_id')
                ->where('revision.status', 'published')->whereNull('work.acknowledged_at'), 'document', 'Document acknowledgment', 'parent.id', 'parent.title', 'work.due_on', 'work.recipient_id'],
            [DB::table('capa_actions as work')->join('nonconformances as parent', 'parent.id', '=', 'work.nonconformance_id')
                ->where('parent.status', 'action_plan')->whereNull('work.completed_at'), 'nonconformance', 'CAPA action', 'parent.id', 'work.title', 'work.due_on', 'work.assignee_id'],
            [DB::table('nonconformances as work')->where('work.status', 'verification'), 'nonconformance', 'Effectiveness check', 'work.id', 'work.title', 'work.verification_due_on', 'work.verifier_id'],
        ];

        $items = array_map(
            function (array $item) use ($cutoff, $user): Builder {
                [$query, $kind, $label, $id, $title, $due, $assignee] = $item;

                return $query->leftJoin('users as assignee', 'assignee.id', '=', $assignee)
                    ->where($due, '<=', $cutoff)
                    ->when($user !== null, fn (Builder $query) => $query->where($assignee, $user?->id))
                    ->when($user !== null && in_array($label, ['Document review', 'Effectiveness check'], true),
                        fn (Builder $query) => $query->whereIn('assignee.quality_role', ['manager', 'reviewer']))
                    ->select('work.id as work_id', "$id as id", "$title as title", "$due as due_on", 'assignee.name as assignee')
                    ->selectRaw('? as kind, ? as label', [$kind, $label]);
            },
            $queries,
        );

        $first = array_shift($items);

        foreach ($items as $item) {
            $first->unionAll($item);
        }

        return array_values($first->orderBy('due_on')->orderBy('label')->orderBy('work_id')->limit(8)->get()->all());
    }
}
