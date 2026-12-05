<?php

use App\Models\AssetService;
use App\Models\CustomerFeedback;
use App\Models\DocumentDistribution;
use App\Models\DocumentRevision;
use App\Models\Nonconformance;
use App\Models\QualityAudit;
use App\Models\QualityRisk;
use App\Models\SupplierAssessment;
use App\Models\TrainingRecord;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('separates period activity from current workload and includes every module', function () {
    $this->travelTo(now()->setDate(2026, 4, 18)->setTime(12, 0));
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $reviewer = User::factory()->create(['quality_role' => 'reviewer']);
    User::factory()->create();

    $period = ['from' => '2026-04-10', 'to' => '2026-04-15'];
    $inside = now()->setDate(2026, 4, 15);
    $before = now()->setDate(2026, 4, 9);
    $current = DocumentRevision::factory()->create(['status' => 'published', 'published_at' => $inside]);
    $superseded = DocumentRevision::factory()->create(['status' => 'superseded', 'published_at' => $before]);
    DocumentDistribution::factory()->create(['document_revision_id' => $current->id, 'due_on' => '2026-04-17']);
    DocumentDistribution::factory()->create(['document_revision_id' => $superseded->id, 'due_on' => '2026-04-17']);
    Nonconformance::factory()->create(['created_at' => $inside]);
    Nonconformance::factory()->create(['created_at' => $before, 'status' => 'closed', 'closed_at' => $inside]);
    QualityAudit::factory()->create(['scheduled_on' => '2026-04-15', 'auditor_id' => $reviewer->id]);
    QualityRisk::factory()->create(['created_at' => $inside, 'review_due_on' => '2026-04-18']);
    TrainingRecord::factory()->create(['created_at' => $inside, 'status' => 'verified', 'reviewed_at' => $inside, 'expires_on' => '2026-04-17']);
    TrainingRecord::factory()->create(['due_on' => '2026-04-17', 'document_revision_id' => $superseded->id]);
    AssetService::factory()->create(['completed_at' => $inside, 'outcome' => 'failed']);
    SupplierAssessment::factory()->create(['created_at' => $inside, 'assessor_id' => $admin->id]);
    CustomerFeedback::factory()->create(['received_on' => '2026-04-12', 'due_on' => '2026-04-17', 'reported_by' => $admin->id]);

    $this->actingAs($admin)->get(route('reports.index', $period))->assertInertia(fn (Assert $page) => $page
        ->component('Reports')->has('modules', 8)
        ->where('period.from', $period['from'])->where('period.to', $period['to'])->where('today', '2026-04-18')
        ->where('metrics.documents.activity.Revisions published', 1)
        ->where('metrics.documents.workload.Acknowledgments overdue', 1)
        ->where('metrics.nonconformances.activity.NCRs reported', 1)
        ->where('metrics.nonconformances.activity.NCRs closed', 1)
        ->where('metrics.audits.activity.Audits scheduled for period', 1)
        ->where('metrics.risks.workload.Risk reviews overdue', 0)
        ->where('metrics.training.workload.Expired or superseded records', 2)
        ->where('metrics.training.workload.Assignments overdue', 0)
        ->where('metrics.assets.workload.Equipment on hold', 1)
        ->where('metrics.suppliers.activity.Supplier assessments recorded', 1)
        ->where('metrics.customers.activity.Complaints received', 1)
        ->where('metrics.customers.workload.Customer responses overdue', 1)
        ->where('trend.0', ['month' => '2026-04-01', 'reported' => 1, 'closed' => 1])
        ->where('workspace.administrators', 1)->where('workspace.reviewers', 1)->where('workspace.unassigned', 1));

    $response = $this->get(route('reports.summary', $period))->assertOk()
        ->assertDownload('pulseiq-summary-2026-04-10-to-2026-04-15.csv');
    expect($response->streamedContent())->toContain(
        '"Document control","Revisions published",1,2026-04-10,2026-04-15,',
        '"Document control","Acknowledgments overdue",1,,,2026-04-18',
    );
});

it('exports actionable work and neutralizes spreadsheet formulas in free text', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $unsafeTitle = '=HYPERLINK("example","example")';
    $record = TrainingRecord::factory()->create(['title' => $unsafeTitle, 'due_on' => today()->subDay()->toDateString()]);
    $completed = AssetService::factory()->create(['completed_at' => now(), 'outcome' => 'passed']);
    $expiredCopy = DocumentRevision::factory()->create(['status' => 'superseded']);
    TrainingRecord::factory()->create(['title' => 'Old revision assignment', 'document_revision_id' => $expiredCopy->id]);

    $response = $this->actingAs($admin)->get(route('reports.work'))->assertOk()
        ->assertDownload('pulseiq-open-work-'.today()->toDateString().'.csv')
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    $rows = array_map(fn (string $line): array => str_getcsv($line, escape: ''), explode("\n", rtrim($response->streamedContent())));
    expect($rows)->toHaveCount(2);
    expect($rows[1])->toBe(['Training or qualification', (string) $record->id, "'".$unsafeTitle, $record->learner_name, $record->due_on, 'Overdue']);
    expect($completed->completed_at)->not->toBeNull();
});

it('restricts reports and direct downloads to administrators and rejects invalid ranges', function () {
    $this->get(route('reports.index'))->assertRedirect(route('login'));
    $reader = User::factory()->create(['quality_role' => 'reader']);
    $this->actingAs($reader)->get(route('reports.index'))->assertForbidden();
    $this->get(route('reports.summary'))->assertForbidden();
    $this->get(route('reports.work'))->assertForbidden();

    $admin = User::factory()->create(['quality_role' => 'manager']);
    $today = today()->toDateString();
    $this->actingAs($admin)->getJson(route('reports.index', ['from' => 'not-a-date', 'to' => $today]))
        ->assertUnprocessable()->assertJsonValidationErrors('from');
    $this->getJson(route('reports.summary', ['from' => today()->subYears(2)->toDateString(), 'to' => $today]))
        ->assertUnprocessable()->assertJsonValidationErrors('to');
});
