<?php

use App\Actions\WorkflowSettings;
use App\Models\CapaAction;
use App\Models\ControlledDocument;
use App\Models\DocumentRevision;
use App\Models\Nonconformance;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('allows admins alone to save validated workflow settings', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $reviewer = User::factory()->create(['quality_role' => 'reviewer']);
    $settings = [...WorkflowSettings::DEFAULTS, 'document_review_days' => 10, 'capa_verification_role' => 'manager'];

    $this->actingAs($reviewer)->get(route('quality-workflow.edit'))->assertForbidden();
    $this->patch(route('quality-workflow.update'), $settings)->assertForbidden();

    $this->actingAs($admin)->patch(route('quality-workflow.update'), [...$settings, 'escalation_days' => 0, 'document_review_role' => 'reader'])
        ->assertSessionHasErrors(['escalation_days', 'document_review_role']);
    $this->patch(route('quality-workflow.update'), $settings)->assertSessionHasNoErrors()->assertRedirect();

    $this->get(route('quality-workflow.edit'))->assertInertia(fn (Assert $page) => $page
        ->component('QualityWorkflow')->where('settings.document_review_days', 10)->where('settings.capa_verification_role', 'manager'));
});

it('prefills document dates and applies reviewer eligibility to new assignments', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $reviewer = User::factory()->create(['quality_role' => 'reviewer']);
    $author = User::factory()->create(['quality_role' => 'author']);
    $document = ControlledDocument::factory()->create(['owner_id' => $author->id]);
    $revision = DocumentRevision::factory()->for($document, 'document')->create(['author_id' => $author->id, 'status' => 'draft']);
    $settings = [...WorkflowSettings::DEFAULTS, 'document_review_role' => 'manager', 'document_publish_role' => 'manager', 'document_review_days' => 9, 'document_acknowledgment_days' => 11];

    $this->actingAs($admin)->patch(route('quality-workflow.update'), $settings)->assertSessionHasNoErrors();
    $this->actingAs($author)->get(route('documents.show', $document))->assertInertia(fn (Assert $page) => $page
        ->where('reviewRole', 'manager')->where('reviewDue', today()->addDays(9)->toDateString())
        ->where('acknowledgmentDue', today()->addDays(11)->toDateString()));

    $due = today()->addDays(12)->toDateString();
    $this->post(route('documents.submit', [$document, $revision]), ['reviewer_id' => $reviewer->id, 'due_on' => $due])->assertSessionHasErrors('reviewer_id');
    $this->post(route('documents.submit', [$document, $revision]), ['reviewer_id' => $admin->id, 'due_on' => $due])->assertSessionHasNoErrors();
    expect($revision->refresh()->review_due_on)->toBe($due);

    $this->actingAs($admin)->patch(route('quality-workflow.update'), [...$settings, 'document_review_role' => 'reviewer'])->assertSessionHasNoErrors();
    $this->post(route('documents.decide', [$document, $revision]), ['decision' => 'approved'])->assertSessionHasNoErrors();
    expect($revision->refresh()->status)->toBe('approved');

    $distribution = ['recipient_ids' => [$reviewer->id], 'due_on' => $due];
    $this->actingAs($author)->post(route('documents.publish', [$document, $revision]), $distribution)->assertForbidden();
    $this->actingAs($admin)->post(route('documents.publish', [$document, $revision]), $distribution)->assertSessionHasNoErrors();
    expect($revision->refresh()->status)->toBe('published');
});

it('prefills CAPA dates and limits who can be assigned to independently verify effectiveness', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $reviewer = User::factory()->create(['quality_role' => 'reviewer']);
    $implementer = User::factory()->create(['quality_role' => 'reader']);
    $record = Nonconformance::factory()->create(['status' => 'action_plan']);
    $record->actions()->save(CapaAction::factory()->make(['cycle' => $record->cycle, 'assignee_id' => $implementer->id, 'completed_at' => now()]));

    $this->actingAs($admin)->patch(route('quality-workflow.update'), [
        ...WorkflowSettings::DEFAULTS, 'capa_verification_role' => 'reviewer', 'capa_action_days' => 15, 'capa_verification_days' => 8,
    ])->assertSessionHasNoErrors();
    $this->get(route('nonconformances.show', $record))->assertInertia(fn (Assert $page) => $page
        ->where('verificationRole', 'reviewer')->where('actionDue', today()->addDays(15)->toDateString())
        ->where('verificationDue', today()->addDays(8)->toDateString()));

    $details = ['due_on' => today()->addDays(8)->toDateString(), 'criteria' => 'Check the next three jobs.'];
    $this->post(route('nonconformances.request-verification', $record), [...$details, 'verifier_id' => $admin->id])->assertSessionHasErrors('verifier_id');
    $this->post(route('nonconformances.request-verification', $record), [...$details, 'verifier_id' => $reviewer->id])->assertSessionHasNoErrors();
    expect($record->refresh()->verifier_id)->toBe($reviewer->id);
});

it('shows reminders only to assignees and escalates only open work past the configured threshold', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $reviewer = User::factory()->create(['quality_role' => 'reviewer']);
    $other = User::factory()->create(['quality_role' => 'reviewer']);
    $document = ControlledDocument::factory()->create();
    $review = DocumentRevision::factory()->for($document, 'document')->create([
        'status' => 'in_review', 'reviewer_id' => $reviewer->id, 'review_due_on' => today()->addDays(2)->toDateString(),
    ]);
    $record = Nonconformance::factory()->create(['status' => 'action_plan']);
    $action = $record->actions()->save(CapaAction::factory()->make([
        'assignee_id' => $other->id, 'completed_at' => null, 'due_on' => today()->subDays(3)->toDateString(),
    ]));

    $this->actingAs($admin)->patch(route('quality-workflow.update'), [...WorkflowSettings::DEFAULTS, 'reminder_days' => 2, 'escalation_days' => 4])->assertSessionHasNoErrors();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('overview.escalations', 0));

    $this->actingAs($reviewer)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('overview.reminders', 1)->where('overview.reminders.0.work_id', $review->id)->has('overview.escalations', 0));

    $this->travel(1)->days();
    $this->actingAs($admin)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('overview.reminders', 0)->has('overview.escalations', 1)->where('overview.escalations.0.id', $record->id));
    $action->update(['completed_at' => now()]);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('overview.escalations', 0));
});

it('allows an admin to approve their own revision only while the explicit setting is enabled', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $document = ControlledDocument::factory()->create(['owner_id' => $admin->id]);
    $revision = DocumentRevision::factory()->for($document, 'document')->create(['author_id' => $admin->id, 'status' => 'draft']);
    $targets = [$document, $revision];
    $assignment = ['reviewer_id' => $admin->id, 'due_on' => today()->toDateString()];
    $settings = [...WorkflowSettings::DEFAULTS, 'allow_admin_self_approval' => true];

    $this->actingAs($admin)->post(route('documents.submit', $targets), $assignment)->assertSessionHasErrors('reviewer_id');
    $this->patch(route('quality-workflow.update'), $settings)->assertSessionHasNoErrors();
    $this->post(route('documents.submit', $targets), $assignment)->assertSessionHasNoErrors();

    $this->patch(route('quality-workflow.update'), [...$settings, 'allow_admin_self_approval' => false])->assertSessionHasNoErrors();
    $this->post(route('documents.decide', $targets), ['decision' => 'approved'])->assertForbidden();

    $this->patch(route('quality-workflow.update'), $settings)->assertSessionHasNoErrors();
    $this->post(route('documents.decide', $targets), ['decision' => 'approved'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('document_activities', [
        'document_revision_id' => $revision->id, 'actor_id' => $admin->id, 'action' => 'Approved by admin (self-approval)',
    ]);
    $this->post(route('documents.publish', $targets), ['recipient_ids' => [$admin->id], 'due_on' => today()->toDateString()])
        ->assertSessionHasNoErrors();
    expect($revision->refresh()->status)->toBe('published');
});
