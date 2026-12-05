<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { edit, update } from '@/routes/quality-workflow';

type RoleField =
    | 'document_review_role'
    | 'document_publish_role'
    | 'capa_verification_role';
type DayField =
    | 'document_review_days'
    | 'document_acknowledgment_days'
    | 'capa_action_days'
    | 'capa_verification_days'
    | 'reminder_days'
    | 'escalation_days';

defineProps<{
    settings: Record<RoleField, string> &
        Record<DayField, number> & { allow_admin_self_approval: boolean };
}>();

const workflows: {
    title: string;
    role: RoleField;
    roleLabel: string;
    dates: { name: DayField; label: string }[];
}[] = [
    {
        title: 'Document control',
        role: 'document_review_role',
        roleLabel: 'Who can approve a revision',
        dates: [
            { name: 'document_review_days', label: 'Review due in days' },
            {
                name: 'document_acknowledgment_days',
                label: 'Acknowledgment due in days',
            },
        ],
    },
    {
        title: 'Corrective and preventive actions',
        role: 'capa_verification_role',
        roleLabel: 'Who can verify effectiveness',
        dates: [
            { name: 'capa_action_days', label: 'Action due in days' },
            {
                name: 'capa_verification_days',
                label: 'Effectiveness check due in days',
            },
        ],
    },
];

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Workflow settings', href: edit() },
        ],
    },
});
</script>

<template>
    <div class="mx-auto w-full max-w-5xl space-y-6 px-4 py-8 sm:px-8">
        <Head title="Workflow settings" />
        <header class="rounded-2xl px-5 py-6 workspace-banner sm:px-7">
            <h1 class="text-3xl font-semibold tracking-tight">
                Workflow settings
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                Set eligibility and default dates for new assignments. Due dates
                can be edited when work is assigned.
            </p>
        </header>
        <Form
            v-bind="update.form()"
            v-slot="{ errors, processing }"
            class="space-y-5"
        >
            <div class="grid gap-4 md:grid-cols-2">
                <fieldset
                    v-for="workflow in workflows"
                    :key="workflow.role"
                    class="min-w-0 space-y-4 rounded-xl border bg-card p-5"
                >
                    <legend class="px-2 font-semibold">
                        {{ workflow.title }}
                    </legend>
                    <label class="grid gap-2 text-sm">
                        {{ workflow.roleLabel }}
                        <select
                            :name="workflow.role"
                            :value="settings[workflow.role]"
                            class="h-9 rounded-md border bg-background px-3"
                        >
                            <option value="either">Admins and reviewers</option>
                            <option value="reviewer">Reviewers only</option>
                            <option value="manager">Admins only</option>
                        </select>
                        <InputError :message="errors[workflow.role]" />
                    </label>
                    <label
                        v-if="workflow.role === 'document_review_role'"
                        class="grid gap-2 text-sm"
                    >
                        Who can publish after approval
                        <select
                            name="document_publish_role"
                            :value="settings.document_publish_role"
                            class="h-9 rounded-md border bg-background px-3"
                        >
                            <option value="owner_or_admin">
                                Document owner or admin
                            </option>
                            <option value="manager">Admins only</option>
                        </select>
                        <InputError :message="errors.document_publish_role" />
                    </label>
                    <label
                        v-if="workflow.role === 'document_review_role'"
                        class="grid gap-2 text-sm"
                    >
                        Allow admin self-approval
                        <select
                            name="allow_admin_self_approval"
                            :value="
                                settings.allow_admin_self_approval ? '1' : '0'
                            "
                            class="h-9 rounded-md border bg-background px-3"
                        >
                            <option value="0">Off</option>
                            <option value="1">On</option>
                        </select>
                        <span class="text-xs text-muted-foreground"
                            >Applies when admins are eligible to review.
                            Self-approvals appear in the revision history.</span
                        >
                        <InputError
                            :message="errors.allow_admin_self_approval"
                        />
                    </label>
                    <label
                        v-for="field in workflow.dates"
                        :key="field.name"
                        class="grid gap-2 text-sm"
                    >
                        {{ field.label }}
                        <Input
                            :name="field.name"
                            type="number"
                            min="0"
                            max="365"
                            :default-value="settings[field.name]"
                            required
                        />
                        <InputError :message="errors[field.name]" />
                    </label>
                </fieldset>
            </div>
            <fieldset
                class="grid gap-4 rounded-xl border bg-card p-5 sm:grid-cols-2"
            >
                <legend class="px-2 font-semibold">
                    Dashboard reminders and escalations
                </legend>
                <label class="grid content-start gap-2 text-sm">
                    Remind assignees this many days before the deadline
                    <Input
                        name="reminder_days"
                        type="number"
                        min="0"
                        max="90"
                        :default-value="settings.reminder_days"
                        required
                    />
                    <InputError :message="errors.reminder_days" />
                </label>
                <label class="grid content-start gap-2 text-sm">
                    Show admins work this many days overdue
                    <Input
                        name="escalation_days"
                        type="number"
                        min="1"
                        max="90"
                        :default-value="settings.escalation_days"
                        required
                    />
                    <InputError :message="errors.escalation_days" />
                </label>
            </fieldset>
            <Button type="submit" :disabled="processing"
                >Save workflow settings</Button
            >
        </Form>
    </div>
</template>
