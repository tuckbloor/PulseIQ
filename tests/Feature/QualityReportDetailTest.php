<?php

use App\Actions\QualityReport;
use App\Models\AuditCheck;
use App\Models\CapaAction;
use App\Models\DocumentRevision;
use App\Models\Nonconformance;
use App\Models\QualityAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('drills into the records behind every measure using its original filters', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $published = DocumentRevision::factory()->create(['status' => 'published', 'published_at' => now()->subDays(2)]);
    DocumentRevision::factory()->create(['status' => 'superseded', 'published_at' => now()->subDays(4)]);
    $period = ['from' => today()->subDays(3)->toDateString(), 'to' => today()->toDateString()];
    $counts = app(QualityReport::class)->metrics(today()->subDays(3), today(), today()->toDateString());

    foreach ($counts as $module => $groups) {
        foreach ([...$groups['activity'], ...$groups['workload']] as $metric => $count) {
            $this->actingAs($admin)->get(route('reports.records', ['module' => $module, 'metric' => $metric, ...$period]))
                ->assertInertia(fn (Assert $page) => $page->component('ReportRecords')->where('records.total', $count));
        }
    }

    $url = route('reports.records', ['module' => 'documents', 'metric' => 'Revisions published', ...$period]);
    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('records.data.0.id', $published->controlled_document_id)
        ->where('records.data.0.row_id', $published->id));
    $download = $this->get(route('reports.records-export', ['module' => 'documents', 'metric' => 'Revisions published', ...$period]))
        ->assertDownload('pulseiq-documents-records.csv');
    expect($download->streamedContent())->toContain($published->document->title);
    $this->get(route('reports.records', ['module' => 'documents', 'metric' => 'Unknown']))->assertNotFound();
    $this->actingAs(User::factory()->create(['quality_role' => 'reviewer']))->get($url)->assertForbidden();
});

it('saves dated views privately and lets their owner remove them', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $other = User::factory()->create(['quality_role' => 'manager']);
    $period = ['from' => today()->subDays(10)->toDateString(), 'to' => today()->toDateString()];

    $this->actingAs($admin)->post(route('reports.saved.store'), ['name' => 'Team review', ...$period])
        ->assertRedirect(route('reports.index', $period));
    $saved = DB::table('saved_quality_reports')->sole();
    $this->get(route('reports.index'))->assertInertia(fn (Assert $page) => $page
        ->where('savedReports.0.name', 'Team review')->where('savedReports.0.from', $period['from']));
    $this->post(route('reports.saved.store'), ['name' => 'Old review', ...$period, 'from' => today()->subYears(2)->toDateString()])
        ->assertSessionHasErrors('to');

    $this->actingAs($other)->get(route('reports.index'))->assertInertia(fn (Assert $page) => $page->has('savedReports', 0));
    $this->delete(route('reports.saved.destroy', $saved->id))->assertNotFound();
    $this->actingAs($admin)->delete(route('reports.saved.destroy', $saved->id))->assertRedirect();
    $this->assertDatabaseMissing('saved_quality_reports', ['id' => $saved->id]);
});

it('exports only the selected audit and its linked findings and CAPA evidence to admins', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $auditor = User::factory()->create(['quality_role' => 'reviewer']);
    $audit = QualityAudit::factory()->create(['auditor_id' => $auditor->id]);
    $finding = Nonconformance::factory()->create(['title' => 'Inspection finding']);
    AuditCheck::factory()->for($audit, 'audit')->create([
        'question' => 'Check inspection records', 'outcome' => 'nonconforming',
        'evidence' => '=Formula-like text', 'nonconformance_id' => $finding->id,
    ]);
    $finding->actions()->save(CapaAction::factory()->make(['evidence' => 'Training reviewed', 'completed_at' => now()]));
    $finding->activities()->create(['event' => 'Effectiveness recorded', 'actor_name' => $admin->name, 'details' => 'Three samples checked.']);
    AuditCheck::factory()->create(['question' => 'Other audit check']);

    $url = route('reports.evidence', $audit);
    $this->actingAs($auditor)->get($url)->assertForbidden();
    $download = $this->actingAs($admin)->get($url)->assertOk()->assertDownload('pulseiq-'.$audit->reference().'-evidence.csv')
        ->assertHeader('Cache-Control', 'no-store, private');
    expect($download->streamedContent())->toContain('Check inspection records', "'=Formula-like text",
        'Inspection finding', 'Training reviewed', 'Three samples checked.')->not->toContain('Other audit check');
});
