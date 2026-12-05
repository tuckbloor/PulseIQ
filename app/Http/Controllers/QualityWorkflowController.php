<?php

namespace App\Http\Controllers;

use App\Actions\WorkflowSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class QualityWorkflowController extends Controller
{
    public function edit(WorkflowSettings $workflow): Response
    {
        return Inertia::render('QualityWorkflow', ['settings' => $workflow->values()]);
    }

    public function update(Request $request, WorkflowSettings $workflow): RedirectResponse
    {
        $deadline = ['required', 'integer', 'between:0,365'];
        $role = ['required', 'in:either,reviewer,manager'];
        $settings = $request->validate([
            'document_review_role' => $role,
            'allow_admin_self_approval' => ['sometimes', 'boolean'],
            'document_publish_role' => ['required', 'in:owner_or_admin,manager'],
            'capa_verification_role' => $role,
            'document_review_days' => $deadline,
            'document_acknowledgment_days' => $deadline,
            'capa_action_days' => $deadline,
            'capa_verification_days' => $deadline,
            'reminder_days' => ['required', 'integer', 'between:0,90'],
            'escalation_days' => ['required', 'integer', 'between:1,90'],
        ]);

        foreach ($settings as $field => $value) {
            if (str_ends_with($field, '_days')) {
                $settings[$field] = (int) $value;
            }
        }

        $settings['allow_admin_self_approval'] = (bool) ($settings['allow_admin_self_approval'] ?? $workflow->values()['allow_admin_self_approval']);
        $workflow->save($settings);
        Log::notice('QMS workflow settings saved', ['actor_id' => $request->user()->id, 'settings' => $settings]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Workflow settings saved.']);

        return back();
    }
}
