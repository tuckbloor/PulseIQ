<?php

use App\Models\AuditCheck;
use App\Models\Nonconformance;
use App\Models\QualityAudit;
use App\Models\QualityRisk;
use App\Models\RiskMitigation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('schedules and runs an audit, then tracks a finding in NCR and the risk register', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $auditor = User::factory()->create(['quality_role' => 'reviewer']);
    $other = User::factory()->create(['quality_role' => 'reviewer']);
    $today = today()->toDateString();
    $schedule = [
        'title' => 'Inspection process audit', 'scope' => 'Review inspections and sign-offs in assembly.',
        'auditor_id' => $auditor->id, 'scheduled_on' => $today,
        'checklist' => "Current procedures are available.\r\nInspection records are signed.",
    ];

    $this->actingAs($auditor)->post(route('audits.store'), $schedule)->assertForbidden();
    $this->actingAs($admin)->post(route('audits.store'), [...$schedule, 'checklist' => "Duplicate.\nDuplicate."])->assertSessionHasErrors('checklist');
    $this->post(route('audits.store'), $schedule)->assertRedirect();
    $audit = QualityAudit::query()->sole();
    [$first, $second] = $audit->checks()->orderBy('id')->get()->all();
    expect($first->question)->toBe('Current procedures are available.');

    $this->actingAs($other)->get(route('audits.show', $audit))->assertNotFound();
    $this->post(route('audits.answer', [$audit, $first]), ['outcome' => 'conforming', 'evidence' => 'Checked.'])->assertForbidden();
    $different = AuditCheck::factory()->create();

    $this->actingAs($auditor)->post(route('audits.answer', [$audit, $different]), ['outcome' => 'conforming', 'evidence' => 'Checked.'])->assertNotFound();
    $this->post(route('audits.close', $audit))->assertSessionHasErrors('workflow');
    $this->post(route('audits.raise-finding', [$audit, $first]), ['severity' => 'major'])->assertSessionHasErrors('workflow');
    $this->post(route('audits.answer', [$audit, $first]), ['outcome' => 'conforming', 'evidence' => 'Latest versions available.'])->assertRedirect();
    $this->post(route('audits.answer', [$audit, $second]), ['outcome' => 'nonconforming', 'evidence' => 'April sign-off is missing.'])->assertRedirect();
    $this->post(route('audits.close', $audit))->assertSessionHasErrors('workflow');
    $this->post(route('audits.raise-finding', [$audit, $second]), ['severity' => 'major'])->assertRedirect();
    $this->post(route('audits.raise-finding', [$audit, $second]), ['severity' => 'major'])->assertRedirect();

    $ncr = Nonconformance::query()->sole();
    expect($ncr->description)->toContain($audit->reference(), 'April sign-off is missing.');
    $this->get(route('audits.show', $audit))->assertInertia(fn (Assert $page) => $page
        ->component('audits/Show')
        ->where('checks.1.ncr.id', $ncr->id)
        ->where('checks.1.answered_by_name', $auditor->name));
    $this->post(route('audits.answer', [$audit, $second]), ['outcome' => 'conforming', 'evidence' => 'Revised value.'])->assertSessionHasErrors('workflow');
    $this->post(route('audits.close', $audit))->assertRedirect();
    expect($audit->refresh()->closed_at)->not->toBeNull();

    $risk = [
        'title' => 'Unsigned inspection records', 'description' => 'A release could proceed without a complete record.',
        'likelihood' => 3, 'impact' => 4, 'review_due_on' => today()->addWeek()->toDateString(), 'finding_id' => $second->id,
    ];
    $this->actingAs($other)->post(route('risks.store'), $risk)->assertSessionHasErrors('finding_id');
    $this->actingAs($auditor)->get(route('risks.index', ['finding' => $second->id]))->assertInertia(fn (Assert $page) => $page
        ->where('source.id', $second->id));
    $this->post(route('risks.store'), $risk)->assertRedirect();
    $related = QualityRisk::query()->sole();
    $this->get(route('risks.show', $related))->assertInertia(fn (Assert $page) => $page
        ->where('source.audit_id', $audit->id));
    $this->get(route('audits.show', $audit))->assertInertia(fn (Assert $page) => $page
        ->where('checks.1.risks.0.id', $related->id));
    $this->get(route('audits.index', ['filter' => 'closed']))->assertInertia(fn (Assert $page) => $page
        ->where('audits.data.0.answered_count', 2));
});

it('scopes risks and mitigation actions and requires completed mitigations before closing a risk', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $owner = User::factory()->create(['quality_role' => 'author']);
    $implementer = User::factory()->create(['quality_role' => 'reader']);
    $stranger = User::factory()->create(['quality_role' => 'author']);
    $today = today()->toDateString();
    $later = today()->addWeek()->toDateString();

    $payload = [
        'title' => 'Calibration checks may be missed', 'description' => 'Missed checks can affect inspection accuracy.',
        'likelihood' => 5, 'impact' => 4, 'review_due_on' => $today,
    ];
    $this->actingAs($owner)->post(route('risks.store'), [...$payload, 'likelihood' => 6])->assertSessionHasErrors('likelihood');
    $this->post(route('risks.store'), $payload)->assertRedirect();
    $risk = QualityRisk::query()->sole();
    expect($risk->owner_id)->toBe($owner->id);

    $this->post(route('risks.assign', $risk), [
        'title' => 'Add a due-date check', 'instructions' => 'Check due dates before releasing inspection equipment.',
        'assignee_id' => $implementer->id, 'due_on' => $today,
    ])->assertRedirect();
    $mitigation = $risk->mitigations()->sole();

    $this->actingAs($stranger)->get(route('risks.show', $risk))->assertNotFound();
    $this->get(route('risks.index'))->assertInertia(fn (Assert $page) => $page->has('risks.data', 0));
    $this->travel(1)->days();
    $this->actingAs($implementer)->get(route('risks.index', ['filter' => 'overdue']))->assertInertia(fn (Assert $page) => $page
        ->where('risks.data.0.id', $risk->id)->where('risks.data.0.open_mitigations', 1));

    $review = ['residual_likelihood' => 2, 'residual_impact' => 4, 'review_evidence' => 'Sample records confirmed the new check.'];
    $this->post(route('risks.review', $risk), [...$review, 'decision' => 'close'])->assertForbidden();
    $this->actingAs($admin)->post(route('risks.review', $risk), [...$review, 'decision' => 'monitor'])->assertSessionHasErrors('review_due_on');
    $this->post(route('risks.review', $risk), [...$review, 'decision' => 'monitor', 'review_due_on' => $later])->assertRedirect();
    $this->post(route('risks.review', $risk), [...$review, 'decision' => 'close'])->assertSessionHasErrors('workflow');
    expect($risk->refresh()->closed_at)->toBeNull()->and($risk->review_due_on)->toBe($later);

    $otherAction = RiskMitigation::factory()->create(['assignee_id' => $implementer->id]);
    $this->actingAs($implementer)->post(route('risks.complete', [$risk, $otherAction]), ['evidence' => 'Wrong record.'])->assertNotFound();
    $this->post(route('risks.complete', [$risk, $mitigation]), ['evidence' => 'Due-date check added to the release checklist.'])->assertRedirect();
    $this->actingAs($admin)->post(route('risks.review', $risk), [...$review, 'decision' => 'close'])->assertRedirect();

    $this->actingAs($owner)->get(route('risks.show', $risk))->assertInertia(fn (Assert $page) => $page
        ->component('risks/Show')
        ->where('risk.residual_likelihood', 2)
        ->where('risk.reviewed_by_name', $admin->name)
        ->where('mitigations.0.evidence', 'Due-date check added to the release checklist.'));
    expect($risk->refresh()->closed_at)->not->toBeNull();
});
