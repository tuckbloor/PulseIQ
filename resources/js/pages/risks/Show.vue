<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, ShieldCheck } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { show as showAudit } from '@/routes/audits';
import {
    assign,
    complete,
    index,
    reassign,
    review,
    show,
} from '@/routes/risks';
import { formatDate } from '../nonconformances/labels';

type Member = { id: number; name: string; email: string };
type Mitigation = {
    id: number;
    title: string;
    instructions: string;
    assignee_id: number | null;
    assignee_name: string;
    due_on: string;
    evidence: string | null;
    completed_at: string | null;
    can_complete: boolean;
};
const props = defineProps<{
    risk: {
        id: number;
        reference: string;
        title: string;
        description: string;
        owner_name: string;
        likelihood: number;
        impact: number;
        review_due_on: string;
        residual_likelihood: number | null;
        residual_impact: number | null;
        review_evidence: string | null;
        reviewed_by_name: string | null;
        reviewed_at: string | null;
        closed_at: string | null;
    };
    source: { audit_id: number; reference: string; question: string } | null;
    mitigations: Mitigation[];
    members: Member[];
    canManage: boolean;
    canReview: boolean;
    today: string;
}>();
const decision = ref('monitor');
setLayoutProps({
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Risk register', href: index() },
        { title: props.risk.reference, href: show(props.risk.id) },
    ],
});
</script>

<template>
    <div class="mx-auto w-full max-w-6xl space-y-5 px-4 py-7 sm:px-8">
        <Head :title="risk.reference + ' · ' + risk.title" />
        <header class="rounded-2xl p-6 workspace-banner sm:p-8">
            <Link
                :href="index()"
                class="mb-5 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                ><ArrowLeft class="size-4" /> Risk register</Link
            >
            <div class="flex items-center gap-3">
                <span class="font-mono text-sm text-muted-foreground">{{
                    risk.reference
                }}</span>
                <Badge class="bg-primary/10 text-primary">{{
                    risk.closed_at ? 'Closed' : 'Open'
                }}</Badge>
            </div>
            <h1
                class="mt-2 text-3xl font-semibold tracking-tight break-words sm:text-4xl"
            >
                {{ risk.title }}
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                Owner: {{ risk.owner_name
                }}<span v-if="!risk.closed_at">
                    · Review due {{ formatDate(risk.review_due_on) }}</span
                >
            </p>
        </header>

        <section class="space-y-4 rounded-2xl border bg-card p-5">
            <h2 class="font-semibold">Risk assessment</h2>
            <p class="text-sm leading-6 break-words whitespace-pre-wrap">
                {{ risk.description }}
            </p>
            <Link
                v-if="source"
                :href="showAudit(source.audit_id)"
                class="block text-sm font-semibold text-primary hover:underline"
                >{{ source.reference }} · {{ source.question }}</Link
            >
            <dl class="grid gap-3 sm:grid-cols-2">
                <div class="rounded-xl bg-muted/65 p-4">
                    <dt class="text-sm text-muted-foreground">
                        Initial assessment
                    </dt>
                    <dd class="mt-1 text-2xl font-semibold">
                        {{ risk.likelihood * risk.impact
                        }}<span class="text-sm text-muted-foreground">
                            / 25</span
                        >
                    </dd>
                    <p class="text-xs text-muted-foreground">
                        Likelihood {{ risk.likelihood }} × impact
                        {{ risk.impact }}
                    </p>
                </div>
                <div class="rounded-xl bg-indigo-50 p-4 dark:bg-indigo-400/10">
                    <dt class="text-sm text-muted-foreground">
                        Residual assessment
                    </dt>
                    <template
                        v-if="risk.residual_likelihood && risk.residual_impact"
                        ><dd class="mt-1 text-2xl font-semibold">
                            {{ risk.residual_likelihood * risk.residual_impact
                            }}<span class="text-sm text-muted-foreground">
                                / 25</span
                            >
                        </dd>
                        <p class="text-xs text-muted-foreground">
                            Likelihood {{ risk.residual_likelihood }} × impact
                            {{ risk.residual_impact }}
                        </p></template
                    >
                    <dd v-else class="mt-2 text-sm font-medium">
                        Awaiting review
                    </dd>
                </div>
            </dl>
        </section>

        <div class="grid items-start gap-5 lg:grid-cols-[1.35fr_1fr]">
            <section class="min-w-0 space-y-4 rounded-2xl border bg-card p-5">
                <h2 class="text-lg font-semibold">Mitigation actions</h2>
                <p
                    v-if="!mitigations.length"
                    class="text-sm text-muted-foreground"
                >
                    No mitigations assigned yet.
                </p>
                <article
                    v-for="action in mitigations"
                    :key="action.id"
                    class="space-y-3 rounded-xl border p-4"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <h3 class="font-semibold break-words">
                            {{ action.title }}
                        </h3>
                        <Badge
                            :variant="
                                !action.completed_at && action.due_on < today
                                    ? 'destructive'
                                    : 'outline'
                            "
                            >{{
                                action.completed_at
                                    ? 'Completed'
                                    : action.due_on < today
                                      ? 'Overdue'
                                      : 'Open'
                            }}</Badge
                        >
                    </div>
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
                        class="rounded-lg bg-muted/65 p-3"
                    >
                        <p class="text-xs font-semibold">
                            Completion evidence ·
                            {{ formatDate(action.completed_at) }}
                        </p>
                        <p class="mt-1 text-sm break-words whitespace-pre-wrap">
                            {{ action.evidence }}
                        </p>
                    </div>
                    <details
                        v-if="action.can_complete"
                        class="rounded-lg border p-3"
                    >
                        <summary class="cursor-pointer text-sm font-semibold">
                            Record completion
                        </summary>
                        <Form
                            v-bind="complete.form([risk.id, action.id])"
                            v-slot="{ errors, processing }"
                            class="mt-3 space-y-3"
                        >
                            <label class="grid gap-2 text-sm"
                                >Evidence
                                <textarea
                                    name="evidence"
                                    rows="3"
                                    maxlength="5000"
                                    required
                                    class="rounded-md border bg-background p-3"
                                /><InputError :message="errors.evidence" />
                            </label>
                            <InputError :message="errors.workflow" /><Button
                                type="submit"
                                :disabled="processing"
                                >Complete mitigation</Button
                            >
                        </Form>
                    </details>
                    <details
                        v-if="canManage && !action.completed_at"
                        class="rounded-lg border p-3"
                    >
                        <summary class="cursor-pointer text-sm font-semibold">
                            Change assignment
                        </summary>
                        <Form
                            v-bind="reassign.form([risk.id, action.id])"
                            v-slot="{ errors, processing }"
                            class="mt-3 space-y-3"
                        >
                            <label class="grid min-w-0 gap-2 text-sm"
                                >Assigned to
                                <select
                                    name="assignee_id"
                                    :value="action.assignee_id ?? ''"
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
                                    </option></select
                                ><InputError :message="errors.assignee_id" />
                            </label>
                            <label class="grid gap-2 text-sm"
                                >Due date
                                <Input
                                    name="due_on"
                                    type="date"
                                    :default-value="action.due_on"
                                    :min="today"
                                    required
                                /><InputError :message="errors.due_on" />
                            </label>
                            <InputError :message="errors.workflow" /><Button
                                type="submit"
                                variant="outline"
                                :disabled="processing"
                                >Update assignment</Button
                            >
                        </Form>
                    </details>
                </article>
                <details v-if="canManage" class="rounded-xl border p-4">
                    <summary class="cursor-pointer text-sm font-semibold">
                        Assign a mitigation
                    </summary>
                    <Form
                        v-bind="assign.form(risk.id)"
                        v-slot="{ errors, processing }"
                        reset-on-success
                        class="mt-3 space-y-3"
                    >
                        <label class="grid gap-2 text-sm"
                            >Action title
                            <Input
                                name="title"
                                maxlength="180"
                                required
                            /><InputError :message="errors.title" />
                        </label>
                        <label class="grid gap-2 text-sm"
                            >Instructions
                            <textarea
                                name="instructions"
                                rows="3"
                                maxlength="3000"
                                required
                                class="rounded-md border bg-background p-3"
                            /><InputError :message="errors.instructions" />
                        </label>
                        <label class="grid min-w-0 gap-2 text-sm"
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
                                </option></select
                            ><InputError :message="errors.assignee_id" />
                        </label>
                        <label class="grid gap-2 text-sm"
                            >Due date
                            <Input
                                name="due_on"
                                type="date"
                                :min="today"
                                required
                            /><InputError :message="errors.due_on" />
                        </label>
                        <InputError :message="errors.workflow" /><Button
                            type="submit"
                            :disabled="processing"
                            >Assign mitigation</Button
                        >
                    </Form>
                </details>
            </section>

            <section class="space-y-4 rounded-2xl border bg-card p-5">
                <h2 class="flex items-center gap-2 text-lg font-semibold">
                    <ShieldCheck class="size-5 text-muted-foreground" /> Risk
                    review
                </h2>
                <div
                    v-if="risk.review_evidence"
                    class="rounded-xl bg-muted/60 p-3"
                >
                    <p class="text-xs font-semibold">
                        Reviewed by {{ risk.reviewed_by_name
                        }}<span v-if="risk.closed_at">
                            · Closed {{ formatDate(risk.closed_at) }}</span
                        >
                    </p>
                    <p
                        class="mt-2 text-sm leading-6 break-words whitespace-pre-wrap"
                    >
                        {{ risk.review_evidence }}
                    </p>
                </div>
                <p v-else-if="!canReview" class="text-sm text-muted-foreground">
                    An administrator will review the remaining risk.
                </p>
                <Form
                    v-if="canReview"
                    v-bind="review.form(risk.id)"
                    v-slot="{ errors, processing }"
                    class="space-y-3"
                >
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="grid gap-2 text-sm"
                            >Residual likelihood
                            <Input
                                name="residual_likelihood"
                                type="number"
                                min="1"
                                max="5"
                                :default-value="
                                    risk.residual_likelihood ?? undefined
                                "
                                required
                            /><InputError
                                :message="errors.residual_likelihood"
                            />
                        </label>
                        <label class="grid gap-2 text-sm"
                            >Residual impact
                            <Input
                                name="residual_impact"
                                type="number"
                                min="1"
                                max="5"
                                :default-value="
                                    risk.residual_impact ?? undefined
                                "
                                required
                            /><InputError :message="errors.residual_impact" />
                        </label>
                    </div>
                    <label class="grid gap-2 text-sm"
                        >Evidence and rationale
                        <textarea
                            name="review_evidence"
                            rows="3"
                            maxlength="5000"
                            required
                            class="rounded-md border bg-background p-3"
                        /><InputError :message="errors.review_evidence" />
                    </label>
                    <label class="grid gap-2 text-sm"
                        >Decision
                        <select
                            v-model="decision"
                            name="decision"
                            class="h-9 rounded-md border bg-background px-3"
                        >
                            <option value="monitor">Keep monitoring</option>
                            <option value="close">
                                Accept and close
                            </option></select
                        ><InputError :message="errors.decision" />
                    </label>
                    <label
                        v-if="decision === 'monitor'"
                        class="grid gap-2 text-sm"
                        >Next review due
                        <Input
                            name="review_due_on"
                            type="date"
                            :min="today"
                            required
                        /><InputError :message="errors.review_due_on" />
                    </label>
                    <p v-else class="text-xs text-muted-foreground">
                        Complete every mitigation before closing this risk.
                    </p>
                    <InputError :message="errors.workflow" /><Button
                        type="submit"
                        :disabled="processing"
                        >Save review</Button
                    >
                </Form>
            </section>
        </div>
    </div>
</template>
