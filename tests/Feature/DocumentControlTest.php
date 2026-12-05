<?php

use App\Models\ControlledDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function revisionUpload(string $name = 'procedure.pdf'): array
{
    return [
        'file' => UploadedFile::fake()->create($name, 50, 'application/pdf'),
        'summary' => 'Updated the equipment inspection procedure.',
    ];
}

it('takes a revision through independent approval and controlled distribution', function () {
    Storage::fake('local');
    $author = User::factory()->create(['quality_role' => 'author']);
    $reviewer = User::factory()->create(['quality_role' => 'reviewer']);
    $reader = User::factory()->create(['quality_role' => 'reader']);
    $otherReader = User::factory()->create(['quality_role' => 'reader']);

    $this->actingAs($author)->post(route('documents.store'), [
        'code' => 'sop-001',
        'title' => 'Equipment inspection',
        ...revisionUpload(),
    ])->assertRedirect();

    $document = ControlledDocument::query()->sole();
    $revision = $document->latestRevision()->sole();
    $targets = [$document, $revision];
    $dueOn = today()->addDays(2)->toDateString();
    expect($document->code)->toBe('SOP-001');
    Storage::disk('local')->assertExists($revision->path);

    $this->actingAs($reader)->get(route('documents.show', $document))->assertNotFound();
    $this->get(route('documents.download', $targets))->assertForbidden();

    $this->actingAs($author)->post(route('documents.publish', $targets), [
        'recipient_ids' => [$reader->id],
        'due_on' => $dueOn,
    ])->assertSessionHasErrors('revision');
    $this->post(route('documents.submit', $targets), [
        'reviewer_id' => $author->id,
        'due_on' => $dueOn,
    ])->assertSessionHasErrors('reviewer_id');
    $this->post(route('documents.submit', $targets), [
        'reviewer_id' => $reviewer->id,
        'due_on' => $dueOn,
    ])->assertRedirect(route('documents.show', $document));
    $this->post(route('documents.decide', $targets), ['decision' => 'approved'])->assertForbidden();

    $this->actingAs($reviewer)->get(route('documents.index', ['filter' => 'mine']))->assertInertia(fn (Assert $page) => $page
        ->component('documents/Index')->has('documents.data', 1)->where('unreadCount', 1));
    $this->get(route('documents.inbox'))->assertInertia(fn (Assert $page) => $page
        ->component('documents/Inbox')->where('notifications.data.0.document_id', $document->id));
    $this->post(route('documents.read-all'))->assertRedirect();
    expect($reviewer->unreadNotifications()->count())->toBe(0);
    $this->post(route('documents.decide', $targets), ['decision' => 'changes_requested'])->assertSessionHasErrors('note');
    $this->post(route('documents.decide', $targets), ['decision' => 'approved', 'note' => 'Verified against the inspection standard.'])->assertRedirect();

    $this->actingAs($author)->post(route('documents.publish', $targets), [
        'recipient_ids' => [$reader->id, $otherReader->id + 1000],
        'due_on' => $dueOn,
    ])->assertSessionHasErrors('recipient_ids');
    expect($revision->refresh()->status)->toBe('approved');

    $this->post(route('documents.publish', $targets), [
        'recipient_ids' => [$reader->id],
        'due_on' => $dueOn,
    ])->assertRedirect();

    $this->actingAs($otherReader)->get(route('documents.download', $targets))->assertForbidden();
    $this->actingAs($reader)->get(route('documents.download', $targets))->assertDownload('procedure.pdf');
    $this->get(route('documents.show', $document))->assertInertia(fn (Assert $page) => $page
        ->component('documents/Show')
        ->where('revisions.0.status', 'published')
        ->where('revisions.0.assignment.due_on', $dueOn)
        ->has('revisions.0.activity', 0)
        ->missing('revisions.0.path'));
    $this->travel(3)->days();
    $this->get(route('documents.index', ['filter' => 'overdue']))->assertInertia(fn (Assert $page) => $page
        ->component('documents/Index')
        ->has('documents.data', 1)
        ->where('documents.data.0.has_acknowledgment_due', true)
        ->where('documents.data.0.current_revision.number', 1));
    $this->travelBack();
    $this->post(route('documents.acknowledge', $targets))->assertRedirect();
    $this->post(route('documents.acknowledge', $targets))->assertRedirect();
    expect($revision->activities()->where('action', 'Acknowledged receipt')->count())->toBe(1);

    $this->actingAs($author)->post(route('documents.revise', $targets), revisionUpload('replacement.pdf'))->assertRedirect();
    $replacement = $document->latestRevision()->sole();
    $newTargets = [$document, $replacement];
    $this->post(route('documents.revise', $targets), revisionUpload())->assertSessionHasErrors('revision');
    $this->actingAs($reader)->get(route('documents.download', $targets))->assertDownload('procedure.pdf');
    $this->get(route('documents.download', $newTargets))->assertForbidden();

    $this->actingAs($author)->post(route('documents.submit', $newTargets), [
        'reviewer_id' => $reviewer->id,
        'due_on' => $dueOn,
    ])->assertRedirect();
    $this->actingAs($reviewer)->post(route('documents.decide', $newTargets), ['decision' => 'approved'])->assertRedirect();
    $this->actingAs($author)->post(route('documents.publish', $newTargets), [
        'recipient_ids' => [$reader->id],
        'due_on' => $dueOn,
    ])->assertRedirect();
    expect($revision->refresh()->status)->toBe('superseded');
    $this->get(route('documents.show', $document))->assertInertia(fn (Assert $page) => $page
        ->where('revisions.1.status', 'superseded')
        ->where('revisions.1.activity.2.action', 'Approved')
        ->where('revisions.1.activity.2.actor_name', $reviewer->name)
        ->where('revisions.1.activity.2.details', 'Verified against the inspection standard.')
        ->where('revisions.1.distributions.0.recipient_name', $reader->name));
    $this->actingAs($reader)->get(route('documents.download', $targets))->assertForbidden();
    $this->get(route('documents.download', $newTargets))->assertDownload('replacement.pdf');
    $this->get(route('documents.index', ['filter' => 'mine']))->assertInertia(fn (Assert $page) => $page
        ->has('documents.data', 1)
        ->where('documents.data.0.current_revision.number', 2));
});

it('denies unassigned users, scopes revision routes and validates uploads', function () {
    Storage::fake('local');
    $author = User::factory()->create(['quality_role' => 'author']);
    $unassigned = User::factory()->create();

    $this->get(route('documents.index'))->assertRedirect(route('login'));
    $this->actingAs($unassigned)->get(route('documents.index'))->assertForbidden();

    $this->actingAs($author)->post(route('documents.store'), [
        'code' => 'INVALID',
        'title' => 'Invalid file',
        ...revisionUpload('procedure.exe'),
    ])->assertSessionHasErrors('file');
    expect(ControlledDocument::count())->toBe(0);

    foreach (['SOP-1', 'SOP-2'] as $code) {
        $this->post(route('documents.store'), [
            'code' => $code,
            'title' => 'Procedure',
            ...revisionUpload(),
        ])->assertRedirect();
    }

    $first = ControlledDocument::where('code', 'SOP-1')->sole();
    $second = ControlledDocument::where('code', 'SOP-2')->sole();
    $this->get(route('documents.download', [$first, $second->latestRevision()->sole()]))->assertNotFound();
});

it('returns a revision for changes and preserves the review record', function () {
    Storage::fake('local');
    $author = User::factory()->create(['quality_role' => 'author']);
    $reviewer = User::factory()->create(['quality_role' => 'reviewer']);
    $this->actingAs($author)->post(route('documents.store'), [
        'code' => 'SOP-1', 'title' => 'Procedure', ...revisionUpload(),
    ])->assertRedirect();
    $document = ControlledDocument::query()->sole();
    $original = $document->latestRevision()->sole();
    $targets = [$document, $original];

    $this->post(route('documents.submit', $targets), [
        'reviewer_id' => $reviewer->id, 'due_on' => today()->toDateString(),
    ])->assertRedirect();
    $this->actingAs($reviewer)->post(route('documents.decide', $targets), [
        'decision' => 'changes_requested', 'note' => 'Add the inspection interval.',
    ])->assertRedirect();
    $this->actingAs($author)->post(route('documents.revise', $targets), revisionUpload())->assertRedirect();

    expect($original->refresh()->status)->toBe('changes_requested')
        ->and($original->activities()->latest('id')->first()->details)->toBe('Add the inspection interval.')
        ->and($document->latestRevision()->sole()->status)->toBe('draft');
});

it('withdraws an approved revision before publication and removes draft access when a reviewer loses their role', function () {
    Storage::fake('local');
    $author = User::factory()->create(['quality_role' => 'author']);
    $reviewer = User::factory()->create(['quality_role' => 'reviewer']);
    $this->actingAs($author)->post(route('documents.store'), [
        'code' => 'SOP-1', 'title' => 'Procedure', ...revisionUpload(),
    ])->assertRedirect();

    $document = ControlledDocument::query()->sole();
    $revision = $document->latestRevision()->sole();
    $targets = [$document, $revision];
    $dueOn = today()->toDateString();

    $this->post(route('documents.submit', $targets), [
        'reviewer_id' => $reviewer->id, 'due_on' => $dueOn,
    ])->assertRedirect();
    $this->actingAs($reviewer)->post(route('documents.decide', $targets), ['decision' => 'approved'])->assertRedirect();
    $this->actingAs($author)->post(route('documents.withdraw', $targets), ['reason' => 'Replace outdated safety references.'])->assertRedirect();
    expect($revision->refresh()->status)->toBe('withdrawn');
    expect($revision->activities()->latest('id')->first()->details)->toBe('Replace outdated safety references.');
    $this->post(route('documents.publish', $targets), [
        'recipient_ids' => [$reviewer->id], 'due_on' => $dueOn,
    ])->assertSessionHasErrors('revision');
    $this->post(route('documents.revise', $targets), revisionUpload())->assertRedirect();

    $reviewer->forceFill(['quality_role' => 'reader'])->save();
    $this->actingAs($reviewer)->get(route('documents.download', $targets))->assertForbidden();
    $this->get(route('documents.show', $document))->assertNotFound();
    $this->get(route('documents.index'))->assertInertia(fn (Assert $page) => $page->has('documents.data', 0));
});

it('lets an administrator assign and revoke another user’s access in the web app', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $member = User::factory()->create();

    $this->actingAs($member)->get(route('quality-access.index'))->assertForbidden();
    $this->patch(route('quality-access.update', $member), ['role' => 'manager'])->assertForbidden();

    $this->actingAs($admin)->get(route('quality-access.index'))->assertInertia(fn (Assert $page) => $page
        ->component('QualityAccess')
        ->has('members.data', 2));
    $this->patch(route('quality-access.update', $admin), ['role' => null])->assertForbidden();
    $this->patch(route('quality-access.update', $member), ['role' => 'invalid'])->assertSessionHasErrors('role');
    $this->patch(route('quality-access.update', $member), ['role' => 'reviewer'])->assertRedirect();
    expect($member->refresh()->quality_role)->toBe('reviewer');

    $this->patch(route('quality-access.update', $member), ['role' => null])->assertRedirect();
    expect($member->refresh()->quality_role)->toBeNull();
});
