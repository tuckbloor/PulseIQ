<?php

use App\Models\AssetService;
use App\Models\DocumentRevision;
use App\Models\QualityAsset;
use App\Models\TrainingRecord;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('assigns training on a published procedure, distributes its copy, and verifies acknowledged evidence', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $learner = User::factory()->create(['quality_role' => 'reader']);
    $other = User::factory()->create(['quality_role' => 'reader']);
    $draft = DocumentRevision::factory()->create();
    $revision = DocumentRevision::factory()->create([
        'controlled_document_id' => $draft->controlled_document_id, 'number' => 2, 'status' => 'published', 'published_at' => now(),
    ]);
    $due = today()->addWeek()->toDateString();
    $assignment = [
        'learner_id' => $learner->id, 'type' => 'training', 'title' => 'Inspection procedure training',
        'requirements' => 'Read the document and demonstrate the inspection.', 'due_on' => $due, 'document_revision_id' => $revision->id,
    ];

    $this->actingAs($other)->post(route('training.store'), $assignment)->assertForbidden();
    $this->actingAs($admin)->post(route('training.store'), [...$assignment, 'document_revision_id' => $draft->id])
        ->assertSessionHasErrors('document_revision_id');
    $this->post(route('training.store'), $assignment)->assertRedirect();
    $this->post(route('training.store'), $assignment)->assertSessionHasErrors('document_revision_id');
    $training = TrainingRecord::query()->sole();
    expect($revision->distributions()->sole()->recipient_id)->toBe($learner->id);

    $this->actingAs($other)->get(route('training.show', $training))->assertNotFound();
    $this->actingAs($learner)->get(route('training.show', $training))->assertInertia(fn (Assert $page) => $page
        ->where('document.canOpen', true)->where('document.revision', 2)->where('acknowledged', false));
    $evidence = ['evidence' => 'Demonstrated the procedure on two sample items.'];
    $this->post(route('training.submit', $training), $evidence)->assertSessionHasErrors('workflow');
    $this->post(route('documents.acknowledge', [$revision->document, $revision]))->assertRedirect();
    $this->post(route('training.submit', $training), $evidence)->assertRedirect();

    $this->actingAs($admin)->post(route('training.review', $training), [
        'decision' => 'returned', 'review_note' => 'Add the recorded measurement.',
    ])->assertRedirect();
    $this->actingAs($learner)->post(route('training.submit', $training), ['evidence' => 'Demonstrated both items and logged the measurements.'])->assertRedirect();
    $this->actingAs($admin)->post(route('training.review', $training), [
        'decision' => 'verified', 'review_note' => 'Observed the demonstration and checked the measurements.', 'expires_on' => $due,
    ])->assertRedirect();
    expect($training->refresh()->status)->toBe('verified')->and($training->reviewer_id)->toBe($admin->id);

    $revision->update(['status' => 'superseded']);
    $this->actingAs($learner)->get(route('training.index', ['filter' => 'renew']))->assertInertia(fn (Assert $page) => $page
        ->where('records.data.0.superseded', true));
    $this->get(route('training.show', $training))->assertInertia(fn (Assert $page) => $page
        ->where('document.canOpen', false)->where('canSubmit', false));
});

it('records qualifications, prevents self-verification, and identifies expiration', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $learner = User::factory()->create(['quality_role' => 'manager']);
    $training = TrainingRecord::factory()->create(['learner_id' => $learner->id, 'type' => 'qualification']);
    $this->actingAs($learner)->post(route('training.submit', $training), ['evidence' => 'Completed the practical competency assessment.'])->assertRedirect();
    $review = ['decision' => 'verified', 'review_note' => 'Assessment signed.', 'expires_on' => today()->toDateString()];
    $this->post(route('training.review', $training), $review)->assertForbidden();
    $this->actingAs($admin)->post(route('training.review', $training), $review)->assertRedirect();

    $this->travel(1)->days();
    $this->actingAs($learner)->get(route('training.index', ['filter' => 'renew', 'learner' => $learner->id]))->assertInertia(fn (Assert $page) => $page
        ->where('records.data.0.id', $training->id)
        ->where('records.data.0.type', 'qualification'));
});

it('records asset service, preserves holds by service type, and creates only one recurring service on retry', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $tech = User::factory()->create(['quality_role' => 'author']);
    $today = today()->toDateString();
    $this->actingAs($tech)->post(route('assets.store'), ['tag' => 'eq-1', 'name' => 'Gauge', 'location' => 'Inspection'])->assertForbidden();
    $this->actingAs($admin)->post(route('assets.store'), ['tag' => 'eq-1', 'name' => 'Gauge', 'location' => 'Inspection'])->assertRedirect();
    $asset = QualityAsset::query()->sole();
    expect($asset->tag)->toBe('EQ-1');
    $plan = ['type' => 'calibration', 'assignee_id' => $tech->id, 'due_on' => $today, 'instructions' => 'Check against the reference standard.', 'repeat_every_days' => 30];
    $this->post(route('assets.schedule', $asset), $plan)->assertRedirect();
    $this->post(route('assets.schedule', $asset), $plan)->assertSessionHasErrors('type');
    $calibration = $asset->services()->sole();
    $another = AssetService::factory()->create(['assignee_id' => $tech->id]);
    $this->post(route('assets.complete', [$asset, $calibration]), ['outcome' => 'passed', 'evidence' => 'OK'])->assertForbidden();

    $this->actingAs($tech)->get(route('assets.index', ['filter' => 'mine', 'search' => 'gauge']))->assertInertia(fn (Assert $page) => $page
        ->where('assets.data.0.id', $asset->id)->where('assets.data.0.next_due_on', $today));
    $this->post(route('assets.complete', [$asset, $another]), ['outcome' => 'passed', 'evidence' => 'Wrong record.'])->assertNotFound();
    $this->post(route('assets.complete', [$asset, $calibration]), ['outcome' => 'failed', 'evidence' => 'Outside tolerance.'])->assertRedirect();
    $this->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
        ->where('asset.on_hold', true)->where('history.data.0.outcome', 'failed')->has('pending', 0));

    $this->actingAs($admin)->post(route('assets.schedule', $asset), [...$plan, 'type' => 'inspection', 'repeat_every_days' => null])->assertRedirect();
    $inspection = $asset->services()->where('type', 'inspection')->sole();
    $this->actingAs($tech)->post(route('assets.complete', [$asset, $inspection]), ['outcome' => 'passed', 'evidence' => 'No visible damage.'])->assertRedirect();
    $this->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page->where('asset.on_hold', true));

    $this->actingAs($admin)->post(route('assets.schedule', $asset), $plan)->assertRedirect();
    $retest = $asset->services()->where('type', 'calibration')->whereNull('completed_at')->sole();
    $this->actingAs($tech)->post(route('assets.complete', [$asset, $retest]), ['outcome' => 'passed', 'evidence' => 'Within tolerance following adjustment.'])->assertRedirect();
    $this->post(route('assets.complete', [$asset, $retest]), ['outcome' => 'failed', 'evidence' => 'Duplicate attempt.'])->assertRedirect();
    $this->get(route('assets.show', $asset))->assertInertia(fn (Assert $page) => $page
        ->where('asset.on_hold', false)->has('pending', 1)->where('pending.0.due_on', today()->addDays(30)->toDateString()));
});

it('uses scoped document revision routes for assigning training', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $learner = User::factory()->create(['quality_role' => 'reader']);
    $revision = DocumentRevision::factory()->create(['status' => 'published']);
    $other = DocumentRevision::factory()->create(['status' => 'published']);
    $targets = [$revision->controlled_document_id, $revision];

    $this->actingAs($learner)->get(route('documents.training.create', $targets))->assertForbidden();
    $this->actingAs($admin)->get(route('training.index', ['revision' => $revision->id]))
        ->assertRedirect(route('documents.training.create', $targets));
    $this->get(route('documents.training.create', [$other->controlled_document_id, $revision]))->assertNotFound();
    $this->get(route('documents.training.create', $targets))->assertInertia(fn (Assert $page) => $page
        ->component('training/Index')->where('selectedRevision', $revision->id));
    $this->post(route('documents.training.store', $targets), [
        'learner_id' => $learner->id, 'title' => 'Scoped training', 'requirements' => 'Read and demonstrate the procedure.',
        'due_on' => today()->toDateString(), 'document_revision_id' => $other->id,
    ])->assertSessionHasNoErrors();
    expect(TrainingRecord::query()->sole()->document_revision_id)->toBe($revision->id);
    $revision->update(['status' => 'superseded']);
    $this->get(route('documents.training.create', $targets))->assertNotFound();
});
