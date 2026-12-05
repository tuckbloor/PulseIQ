<?php

use App\Models\ControlledDocument;
use App\Models\Nonconformance;
use App\Models\QualityAudit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

it('reconciles audit evidence and management reports after a controlled procedure fixes an audit finding', function () {
    Storage::fake('local');
    $this->freezeTime();
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $reviewer = User::factory()->create(['quality_role' => 'reviewer']);
    $author = User::factory()->create(['quality_role' => 'author']);
    $operator = User::factory()->create(['quality_role' => 'reader']);
    $today = today()->toDateString();
    $due = today()->addDays(2)->toDateString();
    $criteria = 'Check a signed inspection record after rollout.';

    $this->actingAs($admin)->post(route('audits.store'), [
        'title' => 'Assembly inspection audit',
        'scope' => 'Check the release approval step.',
        'auditor_id' => $reviewer->id,
        'scheduled_on' => $today,
        'checklist' => 'Release records include an inspection sign-off.',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $audit = QualityAudit::query()->sole();
    $check = $audit->checks()->sole();
    $this->actingAs($reviewer)->post(route('audits.answer', [$audit, $check]), [
        'outcome' => 'nonconforming', 'evidence' => 'One release had no inspection sign-off.',
    ])->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('audits.raise-finding', [$audit, $check]), ['severity' => 'major'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('audits.close', $audit))->assertSessionHasNoErrors()->assertRedirect();
    $record = Nonconformance::findOrFail($check->refresh()->nonconformance_id);

    $this->actingAs($admin)->post(route('nonconformances.investigate', $record), [
        'containment' => 'Hold unsigned releases.',
        'root_cause' => 'The procedure did not require a release sign-off.',
    ])->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('nonconformances.assign', $record), [
        'type' => 'corrective', 'title' => 'Issue a controlled release procedure',
        'instructions' => 'Publish the sign-off requirement and distribute it to the operator.',
        'assignee_id' => $author->id, 'due_on' => $due,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $action = $record->actions()->sole();

    $this->actingAs($author)->post(route('documents.store'), [
        'code' => 'SOP-RELEASE', 'title' => 'Assembly release procedure',
        'file' => UploadedFile::fake()->create('release-procedure.pdf', 25, 'application/pdf'),
        'summary' => 'Require inspection sign-off before release.',
    ])->assertSessionHasNoErrors()->assertRedirect();
    $document = ControlledDocument::query()->sole();
    $revision = $document->revisions()->sole();
    $targets = [$document, $revision];
    $this->post(route('documents.submit', $targets), ['reviewer_id' => $reviewer->id, 'due_on' => $due])
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($reviewer)->post(route('documents.decide', $targets), ['decision' => 'approved'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($author)->post(route('documents.publish', $targets), ['recipient_ids' => [$operator->id], 'due_on' => $due])
        ->assertSessionHasNoErrors()->assertRedirect();

    $this->actingAs($operator)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('overview.reminders.0.label', 'Document acknowledgment')
        ->where('overview.reminders.0.id', $document->id));
    $this->post(route('documents.acknowledge', $targets))->assertSessionHasNoErrors()->assertRedirect();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('overview.reminders', 0));

    $this->actingAs($author)->post(route('nonconformances.complete', [$record, $action]), [
        'evidence' => 'SOP-RELEASE revision 1 was published and acknowledged.',
    ])->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($admin)->post(route('nonconformances.request-verification', $record), [
        'verifier_id' => $reviewer->id, 'due_on' => $due, 'criteria' => $criteria,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($reviewer)->post(route('nonconformances.verify', $record), [
        'outcome' => 'effective', 'evidence' => 'The sampled release included a signed inspection record.',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $this->actingAs($admin)->get(route('reports.index', ['from' => $today, 'to' => $today]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('metrics.documents.activity.Revisions published', 1)
            ->where('metrics.documents.activity.Copies acknowledged', 1)
            ->where('metrics.audits.activity.Audits closed', 1)
            ->where('metrics.nonconformances.activity.NCRs closed', 1)
            ->where('metrics.nonconformances.workload.Open NCRs', 0)
            ->where('metrics.nonconformances.activity.CAPA actions completed', 1));

    $export = $this->get(route('reports.evidence', $audit))->assertOk();
    expect($export->streamedContent())->toContain(
        'One release had no inspection sign-off.',
        $record->reference(),
        'SOP-RELEASE revision 1 was published and acknowledged.',
        'The sampled release included a signed inspection record.',
    );
});
