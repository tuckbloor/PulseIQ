<?php

use App\Models\CapaAction;
use App\Models\Nonconformance;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('closes an NCR only after completed CAPA actions and a successful independent check', function () {
    $reporter = User::factory()->create(['quality_role' => 'reader']);
    $manager = User::factory()->create(['quality_role' => 'manager']);
    $implementer = User::factory()->create(['quality_role' => 'author']);
    $verifier = User::factory()->create(['quality_role' => 'reviewer']);
    $dueOn = today()->addDays(2)->toDateString();

    $this->actingAs($reporter)->post(route('nonconformances.store'), [
        'title' => 'Missing inspection sign-off',
        'description' => 'An audit found one checklist with a blank sign-off.',
        'severity' => 'major',
        'occurred_on' => today()->toDateString(),
    ])->assertRedirect();

    $record = Nonconformance::query()->sole();
    $this->get(route('nonconformances.index', ['search' => $record->reference()]))->assertInertia(fn (Assert $page) => $page
        ->component('nonconformances/Index')
        ->where('records.data.0.reference', $record->reference()));

    $investigation = ['containment' => 'Hold the affected batch for review.', 'root_cause' => 'The checklist allowed the signature field to be skipped.'];
    $this->post(route('nonconformances.investigate', $record), $investigation)->assertForbidden();

    $this->actingAs($manager)->post(route('nonconformances.investigate', $record), $investigation)->assertRedirect();
    $plan = [
        'type' => 'corrective', 'title' => 'Make the signature mandatory', 'instructions' => 'Update the checklist and review it with the team.',
        'assignee_id' => $implementer->id, 'due_on' => $dueOn,
    ];
    $check = ['verifier_id' => $verifier->id, 'due_on' => $dueOn, 'criteria' => 'Review the next three inspection records.'];

    $this->post(route('nonconformances.request-verification', $record), $check)->assertSessionHasErrors('workflow');
    $this->post(route('nonconformances.assign', $record), $plan)->assertRedirect();
    $action = $record->actions()->sole();
    $this->post(route('nonconformances.request-verification', $record), $check)->assertSessionHasErrors('workflow');
    $this->post(route('nonconformances.complete', [$record, $action]), ['evidence' => 'Completed.'])->assertForbidden();

    $this->actingAs($implementer)->get(route('nonconformances.index', ['filter' => 'mine']))->assertInertia(fn (Assert $page) => $page
        ->has('records.data', 1));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('overview.capaAssignments', 1));
    $this->travel(3)->days();
    $this->get(route('nonconformances.index', ['filter' => 'overdue']))->assertInertia(fn (Assert $page) => $page
        ->where('records.data.0.id', $record->id));
    $this->travelBack();

    $this->post(route('nonconformances.complete', [$record, $action]), ['evidence' => ''])->assertSessionHasErrors('evidence');
    $this->post(route('nonconformances.complete', [$record, $action]), ['evidence' => 'Checklist revision 2 issued.'])->assertRedirect();
    $this->post(route('nonconformances.complete', [$record, $action]), ['evidence' => 'Duplicate submission.'])->assertRedirect();
    expect($action->refresh()->evidence)->toBe('Checklist revision 2 issued.');

    $this->actingAs($manager)->post(route('nonconformances.request-verification', $record), $check)->assertRedirect();
    $this->post(route('nonconformances.verify', $record), ['outcome' => 'effective', 'evidence' => 'Checked.'])->assertForbidden();

    $this->actingAs($verifier)->get(route('nonconformances.show', $record))->assertInertia(fn (Assert $page) => $page
        ->component('nonconformances/Show')->where('canVerify', true)->where('record.status', 'verification'));
    $this->post(route('nonconformances.verify', $record), ['outcome' => 'ineffective', 'evidence' => 'One of three inspections bypassed the check.'])->assertRedirect();
    expect($record->refresh()->status)->toBe('action_plan')->and($record->cycle)->toBe(2);

    $this->actingAs($manager)->post(route('nonconformances.request-verification', $record), $check)->assertSessionHasErrors('workflow');
    $this->post(route('nonconformances.assign', $record), [...$plan, 'type' => 'preventive', 'title' => 'Add checklist training', 'assignee_id' => $manager->id])->assertRedirect();
    $followUp = $record->actions()->where('cycle', 2)->sole();
    $this->post(route('nonconformances.complete', [$record, $followUp]), ['evidence' => 'Training and sample review completed.'])->assertRedirect();
    $this->post(route('nonconformances.request-verification', $record), [...$check, 'verifier_id' => $manager->id])->assertSessionHasErrors('verifier_id');
    $this->post(route('nonconformances.request-verification', $record), $check)->assertRedirect();

    $this->actingAs($verifier)->post(route('nonconformances.verify', $record), ['outcome' => 'effective', 'evidence' => 'Three consecutive inspections included sign-off.'])->assertRedirect();
    expect($record->refresh()->status)->toBe('closed')->and($record->closed_at)->not->toBeNull();
    $this->get(route('nonconformances.show', $record))->assertInertia(fn (Assert $page) => $page
        ->where('activity.0.actor_name', $verifier->name)
        ->where('activity.0.details', 'Three consecutive inspections included sign-off.')
        ->has('actions', 2));
    $this->actingAs($manager)->post(route('nonconformances.assign', $record), $plan)->assertSessionHasErrors('workflow');
});

it('restricts NCR visibility, prevents action access through another record, and supports reassignment', function () {
    $manager = User::factory()->create(['quality_role' => 'manager']);
    $formerAssignee = User::factory()->create(['quality_role' => 'author']);
    $newAssignee = User::factory()->create(['quality_role' => 'author']);
    $unassigned = User::factory()->create();
    $action = CapaAction::factory()->create(['assignee_id' => $formerAssignee->id]);
    $record = Nonconformance::query()->findOrFail($action->nonconformance_id);
    $differentRecord = Nonconformance::factory()->create();

    $this->get(route('nonconformances.index'))->assertRedirect(route('login'));
    $this->actingAs($unassigned)->get(route('nonconformances.index'))->assertForbidden();
    $this->actingAs($newAssignee)->get(route('nonconformances.show', $record))->assertNotFound();
    $this->actingAs($formerAssignee)->post(route('nonconformances.complete', [$differentRecord, $action]), ['evidence' => 'Test'])->assertNotFound();
    $this->actingAs($manager)->post(route('nonconformances.reassign', [$record, $action]), [
        'assignee_id' => $newAssignee->id, 'due_on' => today()->toDateString(),
    ])->assertRedirect();
    $this->actingAs($formerAssignee)->post(route('nonconformances.complete', [$record, $action]), ['evidence' => 'Test'])->assertForbidden();
    $this->actingAs($newAssignee)->get(route('nonconformances.show', $record))->assertInertia(fn (Assert $page) => $page
        ->where('actions.0.assignee_name', $newAssignee->name)->where('actions.0.can_complete', true));
});
