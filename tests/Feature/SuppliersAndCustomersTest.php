<?php

use App\Models\CustomerFeedback;
use App\Models\Nonconformance;
use App\Models\QualityCustomer;
use App\Models\QualitySupplier;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('records supplier approval, performance, and linked defects while protecting contact and assessment details', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $reader = User::factory()->create(['quality_role' => 'reader']);
    $details = [
        'code' => 'sup-123', 'name' => 'Component supplier', 'scope' => 'Machined components',
        'contact_name' => 'Sales team', 'contact_email' => 'supplier@example.com',
    ];
    $this->actingAs($reader)->post(route('suppliers.store'), $details)->assertForbidden();
    $this->actingAs($admin)->post(route('suppliers.store'), $details)->assertRedirect();
    $supplier = QualitySupplier::query()->sole();
    expect($supplier->code)->toBe('SUP-123')->and($supplier->status)->toBe('pending');

    $today = today()->toDateString();
    $assessment = [
        'period_from' => today()->subWeek()->toDateString(), 'period_to' => $today,
        'deliveries' => 10, 'on_time_deliveries' => 9, 'rejected_deliveries' => 2,
        'evidence' => 'Checked goods receipt and inspection logs.', 'decision' => 'approved', 'next_review_on' => $today,
    ];
    $this->post(route('suppliers.assess', $supplier), [...$assessment, 'rejected_deliveries' => 11])->assertSessionHasErrors('rejected_deliveries');
    $this->post(route('suppliers.assess', $supplier), $assessment)->assertRedirect();
    $this->get(route('suppliers.index', ['filter' => 'approved']))->assertInertia(fn (Assert $page) => $page
        ->component('suppliers/Index')->where('suppliers.data.0.status', 'approved'));
    $this->get(route('suppliers.index', ['filter' => 'due']))->assertInertia(fn (Assert $page) => $page->has('suppliers.data', 1));

    $this->post(route('suppliers.raise-defect', $supplier), [
        'title' => 'Incorrect component size', 'description' => 'Parts were outside the agreed tolerance.',
        'severity' => 'major', 'occurred_on' => $today, 'order_reference' => 'PO-23',
    ])->assertRedirect();
    $ncr = Nonconformance::query()->sole();
    $this->get(route('nonconformances.show', $ncr))->assertInertia(fn (Assert $page) => $page->where('relatedSupplier', $supplier->id));

    $this->get(route('suppliers.show', $supplier))->assertInertia(fn (Assert $page) => $page
        ->where('incidents.data.0.ncr.id', $ncr->id)
        ->where('incidents.data.0.order_reference', 'PO-23')
        ->where('assessments.data.0.assessor_name', $admin->name));
    $this->actingAs($reader)->get(route('suppliers.show', $supplier))->assertInertia(fn (Assert $page) => $page
        ->where('supplier.contact_email', null)->where('assessments', null)->where('incidents', null)
        ->where('performance.on_time_rate', 90)->where('performance.rejection_rate', 20)->where('defects.open', 1));

    $this->actingAs($admin)->post(route('suppliers.assess', $supplier), [
        ...$assessment, 'decision' => 'suspended', 'next_review_on' => null,
        'deliveries' => 0, 'on_time_deliveries' => 0, 'rejected_deliveries' => 0,
    ])->assertRedirect();
    $this->get(route('suppliers.index', ['filter' => 'approved']))->assertInertia(fn (Assert $page) => $page->has('suppliers.data', 0));
    $this->get(route('suppliers.show', $supplier))->assertInertia(fn (Assert $page) => $page
        ->where('performance.on_time_rate', null)->has('assessments.data', 2));
});

it('tracks an overdue complaint through its customer response and linked CAPA before closure', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $implementer = User::factory()->create(['quality_role' => 'author']);
    $this->actingAs($implementer)->get(route('customers.index'))->assertForbidden();
    $this->actingAs($admin)->post(route('customers.store'), [
        'code' => 'cust-23', 'name' => 'Customer organisation', 'contact_email' => 'customer@example.com',
    ])->assertRedirect();
    $customer = QualityCustomer::query()->sole();

    $today = today()->toDateString();
    $complaint = [
        'type' => 'complaint', 'title' => 'Incorrect tolerance report', 'description' => 'The report used the wrong range.',
        'received_on' => today()->subDays(3)->toDateString(),
    ];
    $this->post(route('customers.log-feedback', $customer), $complaint)->assertSessionHasErrors('due_on');
    $this->post(route('customers.log-feedback', $customer), [...$complaint, 'due_on' => today()->subDay()->toDateString()])->assertRedirect();
    $entry = $customer->feedback()->sole();
    $target = [$customer, $entry];
    $unrelatedCustomer = QualityCustomer::factory()->create();
    $this->get(route('customers.feedback', [$unrelatedCustomer, $entry]))->assertNotFound();

    $this->get(route('customers.show', [$customer, 'filter' => 'overdue']))->assertInertia(fn (Assert $page) => $page
        ->component('customers/Show')->where('entries.data.0.id', $entry->id));
    $this->post(route('customers.close', $target), ['resolution' => 'Resolved.'])->assertSessionHasErrors('workflow');
    $this->post(route('customers.respond', $target), ['response' => 'We confirmed receipt and are correcting the report.', 'responded_on' => $today])->assertRedirect();
    $this->post(route('customers.raise-complaint', $target), ['severity' => 'major'])->assertRedirect();
    $this->post(route('customers.raise-complaint', $target), ['severity' => 'major'])->assertRedirect();

    $ncr = Nonconformance::query()->sole();
    $this->get(route('nonconformances.show', $ncr))->assertInertia(fn (Assert $page) => $page->where('relatedComplaint.id', $entry->id));
    $this->post(route('customers.close', $target), ['resolution' => 'Resolved.'])->assertSessionHasErrors('workflow');
    $this->post(route('nonconformances.investigate', $ncr), ['containment' => 'Withdraw the report.', 'root_cause' => 'Old report template.'])->assertRedirect();
    $this->post(route('nonconformances.assign', $ncr), [
        'type' => 'corrective', 'title' => 'Replace the template', 'instructions' => 'Update the template and reissue the report.',
        'assignee_id' => $implementer->id, 'due_on' => $today,
    ])->assertRedirect();
    $action = $ncr->actions()->sole();
    $this->actingAs($implementer)->get(route('nonconformances.show', $ncr))->assertInertia(fn (Assert $page) => $page->where('relatedComplaint', null));
    $this->post(route('nonconformances.complete', [$ncr, $action]), ['evidence' => 'Updated template and reissued report.'])->assertRedirect();
    $this->actingAs($admin)->post(route('nonconformances.request-verification', $ncr), [
        'verifier_id' => $admin->id, 'due_on' => $today, 'criteria' => 'Compare the reissued report to the inspection specification.',
    ])->assertRedirect();
    $this->post(route('nonconformances.verify', $ncr), ['outcome' => 'effective', 'evidence' => 'The new report uses the correct range.'])->assertRedirect();
    $this->post(route('customers.close', $target), ['resolution' => 'Corrected report accepted by the customer.'])->assertRedirect();
    $this->get(route('customers.feedback', $target))->assertInertia(fn (Assert $page) => $page
        ->component('customers/Feedback')->where('entry.resolution', 'Corrected report accepted by the customer.')
        ->where('ncr.status', 'closed'));
    expect($entry->refresh()->closed_at)->not->toBeNull();
});

it('records and closes general feedback without opening an NCR', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $entry = CustomerFeedback::factory()->create(['type' => 'feedback', 'due_on' => null]);
    $target = [$entry->quality_customer_id, $entry];

    $this->actingAs($admin)->post(route('customers.raise-complaint', $target), ['severity' => 'minor'])->assertSessionHasErrors('workflow');
    $this->post(route('customers.close', $target), ['resolution' => 'Shared the suggestion with the team.'])->assertRedirect();
    expect($entry->refresh()->closed_at)->not->toBeNull();
    expect(Nonconformance::count())->toBe(0);
});
