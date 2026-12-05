<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, Check, ClipboardCheck, History } from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { feedback as showComplaint } from '@/routes/customers';
import { show as showSupplier } from '@/routes/suppliers';
import {
    assign,
    complete,
    index,
    investigate,
    reassign,
    requestVerification,
    show,
    verify,
} from '@/routes/nonconformances';
import { formatDate, stages } from './labels';
import type { Stage } from './labels';

type Action = {
    id: number;
    cycle: number;
    type: string;
    title: string;
    instructions: string;
    assignee_id: number | null;
    assignee_name: string;
    due_on: string;
    evidence: string | null;
    completed_at: string | null;
    can_complete: boolean;
};
type Entry = {
    id: number;
    actor_name: string;
    event: string;
    details: string | null;
    created_at: string;
};
type Member = { id: number; name: string; email: string; quality_role: string };

const props = defineProps<{
    record: {
        id: number;
        reference: string;
        title: string;
        description: string;
        severity: string;
        occurred_on: string;
        status: Stage;
        reporter_name: string;
        containment: string | null;
        root_cause: string | null;
        cycle: number;
        verifier: { id: number; name: string } | null;
        verification_due_on: string | null;
        verification_criteria: string | null;
        closed_at: string | null;
    };
    actions: Action[];
    activity: Entry[];
    relatedSupplier: number | null;
    relatedComplaint: { id: number; quality_customer_id: number } | null;
    canManage: boolean;
    verificationRole: string;
    actionDue: string;
    verificationDue: string;
    canVerify: boolean;
    members: Member[];
    today: string;
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Non-conformances', href: index() },
        { title: props.record.reference, href: show(props.record.id) },
    ],
});

const planning = computed(() => props.record.status === 'action_plan');
const pendingVerification = computed(
    () => props.record.status === 'verification',
);
const completePlan = computed(
    () =>
        props.actions.some((action) => action.cycle === props.record.cycle) &&
        props.actions.every((action) => action.completed_at),
);
const verifiers = computed(() =>
    props.members.filter(
        (member) =>
            ['manager', 'reviewer'].includes(member.quality_role) &&
            (props.verificationRole === 'either' ||
                member.quality_role === props.verificationRole ||
                member.id === props.record.verifier?.id) &&
            !props.actions.some((action) => action.assignee_id === member.id),
    ),
);

function formatTime(date: string) {
    return new Date(date).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}
</script>

<template>
    <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-7 sm:px-8">
        <Head :title="record.reference + ' · ' + record.title" />
        <header class="rounded-2xl p-6 workspace-banner sm:p-8">
            <Link
                :href="index()"
                class="mb-5 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                ><ArrowLeft class="size-4" /> Non-conformances</Link
            >
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-mono text-sm text-muted-foreground">{{
                    record.reference
                }}</span>
                <Badge class="bg-primary/10 text-primary">{{
                    stages[record.status]
                }}</Badge>
                <Badge
                    variant="outline"
                    class="border-border text-muted-foreground capitalize"
                    >{{ record.severity }}</Badge
                >
            </div>
            <h1
                class="mt-3 text-3xl font-semibold tracking-tight break-words sm:text-4xl"
            >
                {{ record.title }}
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                Observed {{ formatDate(record.occurred_on) }} · Reported by
                {{ record.reporter_name }}
            </p>
        </header>

        <div class="grid items-start gap-5 lg:grid-cols-[1.65fr_1fr]">
            <div class="min-w-0 space-y-5">
                <section class="space-y-4 rounded-2xl border bg-card p-5">
                    <div>
                        <h2 class="font-semibold">What happened</h2>
                        <Link
                            v-if="relatedSupplier"
                            :href="showSupplier(relatedSupplier)"
                            class="mt-2 block text-sm font-semibold text-primary hover:underline"
                            >Open supplier record</Link
                        >
                        <Link
                            v-if="relatedComplaint"
                            :href="
                                showComplaint([
                                    relatedComplaint.quality_customer_id,
                                    relatedComplaint.id,
                                ])
                            "
                            class="mt-2 block text-sm font-semibold text-primary hover:underline"
                            >Open customer complaint</Link
                        >
                        <p
                            class="mt-2 text-sm leading-6 break-words whitespace-pre-wrap"
                        >
                            {{ record.description }}
                        </p>
                    </div>
                    <div
                        v-if="record.root_cause"
                        class="grid gap-4 border-t pt-4 sm:grid-cols-2"
                    >
                        <div>
                            <h3 class="text-sm font-semibold">Containment</h3>
                            <p
                                class="mt-1 text-sm leading-6 break-words whitespace-pre-wrap text-muted-foreground"
                            >
                                {{ record.containment }}
                            </p>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold">Root cause</h3>
                            <p
                                class="mt-1 text-sm leading-6 break-words whitespace-pre-wrap text-muted-foreground"
                            >
                                {{ record.root_cause }}
                            </p>
                        </div>
                    </div>
                    <details
                        v-if="
                            canManage &&
                            (record.status === 'reported' || planning)
                        "
                        :open="record.status === 'reported'"
                        class="rounded-xl border p-4"
                    >
                        <summary class="cursor-pointer text-sm font-semibold">
                            {{
                                record.root_cause
                                    ? 'Update investigation'
                                    : 'Record investigation'
                            }}
                        </summary>
                        <Form
                            v-bind="investigate.form(record.id)"
                            v-slot="{ errors, processing }"
                            class="mt-4 space-y-3"
                        >
                            <label class="grid gap-2 text-sm"
                                >Containment or immediate response
                                <textarea
                                    name="containment"
                                    :value="record.containment ?? ''"
                                    required
                                    maxlength="5000"
                                    rows="3"
                                    class="rounded-md border bg-background p-3"
                                />
                                <InputError :message="errors.containment" />
                            </label>
                            <label class="grid gap-2 text-sm"
                                >Root cause
                                <textarea
                                    name="root_cause"
                                    :value="record.root_cause ?? ''"
                                    required
                                    maxlength="5000"
                                    rows="3"
                                    class="rounded-md border bg-background p-3"
                                />
                                <InputError :message="errors.root_cause" />
                            </label>
                            <InputError :message="errors.workflow" />
                            <Button type="submit" :disabled="processing"
                                >Save investigation</Button
                            >
                        </Form>
                    </details>
                    <p
                        v-else-if="record.status === 'reported'"
                        class="text-sm text-muted-foreground"
                    >
                        An administrator will investigate this report.
                    </p>
                </section>

                <section class="space-y-4 rounded-2xl border bg-card p-5">
                    <header
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h2 class="text-lg font-semibold">CAPA actions</h2>
                        <Badge v-if="record.cycle > 1" variant="outline"
                            >Follow-up plan {{ record.cycle }}</Badge
                        >
                    </header>
                    <p
                        v-if="!actions.length"
                        class="text-sm text-muted-foreground"
                    >
                        {{
                            record.status === 'reported'
                                ? 'Actions can be assigned once the investigation is recorded.'
                                : 'No actions assigned yet.'
                        }}
                    </p>

                    <article
                        v-for="action in actions"
                        :key="action.id"
                        class="space-y-3 rounded-xl border p-4"
                    >
                        <header
                            class="flex flex-wrap items-start justify-between gap-2"
                        >
                            <div>
                                <p
                                    class="text-xs font-medium text-muted-foreground capitalize"
                                >
                                    {{ action.type }} action<span
                                        v-if="record.cycle > 1"
                                    >
                                        · Plan {{ action.cycle }}</span
                                    >
                                </p>
                                <h3 class="mt-1 font-semibold break-words">
                                    {{ action.title }}
                                </h3>
                            </div>
                            <Badge
                                v-if="action.completed_at"
                                variant="outline"
                                class="text-emerald-700 dark:text-emerald-300"
                                ><Check class="size-3" /> Completed</Badge
                            >
                            <Badge
                                v-else-if="action.due_on < today"
                                variant="destructive"
                                >Overdue</Badge
                            >
                            <Badge v-else variant="secondary">Open</Badge>
                        </header>
                        <p
                            class="text-sm leading-6 break-words whitespace-pre-wrap"
                        >
                            {{ action.instructions }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ action.assignee_name }} · Due
                            {{ formatDate(action.due_on) }}
                        </p>
                        <div
                            v-if="action.completed_at"
                            class="rounded-lg bg-muted/60 p-3"
                        >
                            <p class="text-xs font-semibold">
                                Completion evidence ·
                                {{ formatTime(action.completed_at) }}
                            </p>
                            <p
                                class="mt-1 text-sm break-words whitespace-pre-wrap"
                            >
                                {{ action.evidence }}
                            </p>
                        </div>
                        <details
                            v-if="action.can_complete"
                            class="rounded-lg border p-3"
                        >
                            <summary
                                class="cursor-pointer text-sm font-semibold"
                            >
                                Record completion
                            </summary>
                            <Form
                                v-bind="complete.form([record.id, action.id])"
                                v-slot="{ errors, processing }"
                                class="mt-3 space-y-3"
                            >
                                <label class="grid gap-2 text-sm"
                                    >Evidence of the work done
                                    <textarea
                                        name="evidence"
                                        required
                                        maxlength="5000"
                                        rows="3"
                                        class="rounded-md border bg-background p-3"
                                    />
                                    <InputError :message="errors.evidence" />
                                </label>
                                <InputError :message="errors.workflow" />
                                <Button type="submit" :disabled="processing"
                                    >Mark action complete</Button
                                >
                            </Form>
                        </details>
                        <details
                            v-if="canManage && planning && !action.completed_at"
                            class="rounded-lg border p-3"
                        >
                            <summary
                                class="cursor-pointer text-sm font-semibold"
                            >
                                Change assignment
                            </summary>
                            <Form
                                v-bind="reassign.form([record.id, action.id])"
                                v-slot="{ errors, processing }"
                                class="mt-3 space-y-3"
                            >
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <label class="grid min-w-0 gap-2 text-sm"
                                        >Assigned to
                                        <select
                                            name="assignee_id"
                                            :value="action.assignee_id ?? ''"
                                            class="h-9 min-w-0 rounded-md border bg-background px-2"
                                            required
                                        >
                                            <option value="">
                                                Select a member
                                            </option>
                                            <option
                                                v-for="member in members"
                                                :key="member.id"
                                                :value="member.id"
                                            >
                                                {{ member.name }} ({{
                                                    member.email
                                                }})
                                            </option>
                                        </select>
                                        <InputError
                                            :message="errors.assignee_id"
                                        />
                                    </label>
                                    <label class="grid gap-2 text-sm"
                                        >Due date
                                        <Input
                                            name="due_on"
                                            type="date"
                                            :min="today"
                                            :default-value="action.due_on"
                                            required
                                        />
                                        <InputError :message="errors.due_on" />
                                    </label>
                                </div>
                                <InputError :message="errors.workflow" />
                                <Button
                                    type="submit"
                                    variant="outline"
                                    :disabled="processing"
                                    >Update assignment</Button
                                >
                            </Form>
                        </details>
                    </article>

                    <details
                        v-if="canManage && planning"
                        class="rounded-xl border p-4"
                    >
                        <summary class="cursor-pointer text-sm font-semibold">
                            Assign a CAPA action
                        </summary>
                        <Form
                            v-bind="assign.form(record.id)"
                            v-slot="{ errors, processing }"
                            reset-on-success
                            class="mt-4 grid gap-3 sm:grid-cols-2"
                        >
                            <label class="grid gap-2 text-sm"
                                >Action type
                                <select
                                    name="type"
                                    class="h-9 rounded-md border bg-background px-3"
                                    required
                                >
                                    <option value="">Select a type</option>
                                    <option value="corrective">
                                        Corrective
                                    </option>
                                    <option value="preventive">
                                        Preventive
                                    </option>
                                </select>
                                <InputError :message="errors.type" />
                            </label>
                            <label class="grid gap-2 text-sm"
                                >Due date
                                <Input
                                    name="due_on"
                                    type="date"
                                    :min="today"
                                    :default-value="actionDue"
                                    required
                                /><InputError :message="errors.due_on" />
                            </label>
                            <label class="grid gap-2 text-sm sm:col-span-2"
                                >Action title
                                <Input
                                    name="title"
                                    maxlength="180"
                                    required
                                /><InputError :message="errors.title" />
                            </label>
                            <label
                                class="grid min-w-0 gap-2 text-sm sm:col-span-2"
                                >Assigned to
                                <select
                                    name="assignee_id"
                                    class="h-9 min-w-0 rounded-md border bg-background px-3"
                                    required
                                >
                                    <option value="">Select a member</option>
                                    <option
                                        v-for="member in members"
                                        :key="member.id"
                                        :value="member.id"
                                    >
                                        {{ member.name }} ({{ member.email }})
                                    </option>
                                </select>
                                <InputError :message="errors.assignee_id" />
                            </label>
                            <label class="grid gap-2 text-sm sm:col-span-2"
                                >Instructions
                                <textarea
                                    name="instructions"
                                    required
                                    maxlength="3000"
                                    rows="3"
                                    class="rounded-md border bg-background p-3"
                                />
                                <InputError :message="errors.instructions" />
                            </label>
                            <div class="sm:col-span-2">
                                <InputError :message="errors.workflow" /><Button
                                    type="submit"
                                    :disabled="processing"
                                    >Assign action</Button
                                >
                            </div>
                        </Form>
                    </details>
                </section>

                <section class="space-y-4 rounded-2xl border bg-card p-5">
                    <h2 class="flex items-center gap-2 text-lg font-semibold">
                        <ClipboardCheck class="size-5 text-muted-foreground" />
                        Effectiveness check
                    </h2>
                    <p
                        v-if="record.closed_at"
                        class="rounded-lg bg-emerald-100 p-3 text-sm font-medium text-emerald-950 dark:bg-emerald-500/20 dark:text-emerald-100"
                    >
                        Verified effective and closed
                        {{ formatTime(record.closed_at) }}.
                    </p>
                    <p
                        v-else-if="!completePlan"
                        class="text-sm text-muted-foreground"
                    >
                        Complete the actions in the current plan before
                        requesting an effectiveness check.
                    </p>
                    <div
                        v-if="record.verification_criteria"
                        class="rounded-lg bg-muted/60 p-3"
                    >
                        <p class="text-sm font-medium">
                            {{ record.verifier?.name ?? 'Reviewer unavailable'
                            }}<span v-if="record.verification_due_on">
                                · Due
                                {{
                                    formatDate(record.verification_due_on)
                                }}</span
                            >
                        </p>
                        <p
                            class="mt-1 text-sm leading-6 break-words whitespace-pre-wrap"
                        >
                            {{ record.verification_criteria }}
                        </p>
                    </div>
                    <details
                        v-if="
                            canManage &&
                            completePlan &&
                            (planning || pendingVerification)
                        "
                        :open="planning"
                        class="rounded-xl border p-4"
                    >
                        <summary class="cursor-pointer text-sm font-semibold">
                            {{
                                pendingVerification
                                    ? 'Change verification assignment'
                                    : 'Request effectiveness check'
                            }}
                        </summary>
                        <p
                            v-if="!verifiers.length"
                            class="mt-3 text-sm text-muted-foreground"
                        >
                            Assign a reviewer or administrator who did not carry
                            out an action on this record.
                        </p>
                        <Form
                            v-else
                            v-bind="requestVerification.form(record.id)"
                            v-slot="{ errors, processing }"
                            class="mt-3 space-y-3"
                        >
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="grid min-w-0 gap-2 text-sm"
                                    >Verifier
                                    <select
                                        name="verifier_id"
                                        :value="record.verifier?.id ?? ''"
                                        class="h-9 min-w-0 rounded-md border bg-background px-3"
                                        required
                                    >
                                        <option value="">
                                            Select a verifier
                                        </option>
                                        <option
                                            v-for="member in verifiers"
                                            :key="member.id"
                                            :value="member.id"
                                        >
                                            {{ member.name }} ({{
                                                member.email
                                            }})
                                        </option>
                                    </select>
                                    <InputError :message="errors.verifier_id" />
                                </label>
                                <label class="grid gap-2 text-sm"
                                    >Due date
                                    <Input
                                        name="due_on"
                                        type="date"
                                        :min="today"
                                        :default-value="
                                            record.verification_due_on ??
                                            verificationDue
                                        "
                                        required
                                    />
                                    <InputError :message="errors.due_on" />
                                </label>
                            </div>
                            <label class="grid gap-2 text-sm"
                                >What will demonstrate that the actions worked?
                                <textarea
                                    name="criteria"
                                    :value="record.verification_criteria ?? ''"
                                    required
                                    maxlength="5000"
                                    rows="3"
                                    class="rounded-md border bg-background p-3"
                                />
                                <InputError :message="errors.criteria" />
                            </label>
                            <InputError :message="errors.workflow" />
                            <Button type="submit" :disabled="processing"
                                >Assign check</Button
                            >
                        </Form>
                    </details>
                    <Form
                        v-if="canVerify"
                        v-bind="verify.form(record.id)"
                        v-slot="{ errors, processing }"
                        class="space-y-3 rounded-xl border p-4"
                    >
                        <label class="grid gap-2 text-sm"
                            >Outcome
                            <select
                                name="outcome"
                                class="h-9 rounded-md border bg-background px-3"
                                required
                            >
                                <option value="">Select outcome</option>
                                <option value="effective">
                                    Effective — close record
                                </option>
                                <option value="ineffective">
                                    Ineffective — require follow-up
                                </option>
                            </select>
                            <InputError :message="errors.outcome" />
                        </label>
                        <label class="grid gap-2 text-sm"
                            >Verification evidence
                            <textarea
                                name="evidence"
                                required
                                maxlength="5000"
                                rows="3"
                                class="rounded-md border bg-background p-3"
                            />
                            <InputError :message="errors.evidence" />
                        </label>
                        <InputError :message="errors.workflow" />
                        <Button type="submit" :disabled="processing"
                            >Record effectiveness result</Button
                        >
                    </Form>
                </section>
            </div>

            <aside class="min-w-0 rounded-2xl border bg-card p-5">
                <h2 class="flex items-center gap-2 text-lg font-semibold">
                    <History class="size-5 text-muted-foreground" /> Activity
                </h2>
                <ol class="mt-3 divide-y">
                    <li
                        v-for="entry in activity"
                        :key="entry.id"
                        class="py-3 text-sm"
                    >
                        <p class="font-semibold">{{ entry.event }}</p>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ entry.actor_name }} ·
                            {{ formatTime(entry.created_at) }}
                        </p>
                        <p
                            v-if="entry.details"
                            class="mt-1 leading-6 break-words whitespace-pre-wrap text-muted-foreground"
                        >
                            {{ entry.details }}
                        </p>
                    </li>
                </ol>
            </aside>
        </div>
    </div>
</template>
