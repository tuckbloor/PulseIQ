<?php

use App\Models\ControlledDocument;
use App\Models\DocumentDistribution;
use App\Models\DocumentRevision;
use App\Models\Nonconformance;
use App\Models\QualityAudit;
use App\Models\SupplierIncident;
use App\Models\User;
use App\Notifications\DocumentUpdate;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertInertia(fn (Assert $page) => $page->component('Dashboard')->where('overview', null));
});

test('the overview counts assigned and overdue documents without exposing hidden documents', function () {
    $reviewer = User::factory()->create(['quality_role' => 'reviewer']);
    $review = DocumentRevision::factory()->create([
        'status' => 'in_review',
        'reviewer_id' => $reviewer->id,
        'review_due_on' => today()->addDay()->toDateString(),
    ]);
    $distribution = DocumentDistribution::factory()->create([
        'recipient_id' => $reviewer->id,
        'due_on' => today()->subDay()->toDateString(),
    ]);
    $distributionDocument = DocumentRevision::query()->findOrFail($distribution->document_revision_id)->document;
    $hidden = ControlledDocument::factory()->create();
    DocumentRevision::factory()->create(['controlled_document_id' => $hidden->id, 'status' => 'published', 'published_at' => now()]);
    $reviewer->notify(new DocumentUpdate($review->controlled_document_id, 'Review requested.'));

    $this->actingAs($reviewer)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->where('overview.documents', 2)
        ->where('overview.actionRequired', 2)
        ->where('overview.overdue', 1)
        ->where('overview.unread', 1)
        ->has('overview.activity', 1)
        ->where('overview.activity.0.kind', 'document')
        ->where('overview.activity.0.id', $distributionDocument->id));
});

test('team handoffs combine accessible events in chronological order', function () {
    $reviewer = User::factory()->create(['quality_role' => 'reviewer']);
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $audit = QualityAudit::factory()->create(['auditor_id' => $reviewer->id, 'closed_at' => now()->subDay()]);
    QualityAudit::factory()->create(['closed_at' => now()]);
    $report = Nonconformance::factory()->create(['reporter_id' => $reviewer->id, 'created_at' => now()->subHours(2)]);
    $incident = SupplierIncident::factory()->create(['nonconformance_id' => Nonconformance::factory()->state(['created_at' => now()])]);

    $this->actingAs($reviewer)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('overview.activity', 2)
        ->where('overview.activity.0.id', $report->id)
        ->where('overview.activity.0.event', 'Non-conformance reported')
        ->where('overview.activity.1.id', $audit->id)
        ->where('overview.activity.1.event', 'Audit completed'));

    $this->actingAs($admin)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('overview.activity', 4)
        ->where('overview.activity.0.id', $incident->nonconformance_id)
        ->where('overview.activity.0.event', 'Supplier defect raised'));
});
