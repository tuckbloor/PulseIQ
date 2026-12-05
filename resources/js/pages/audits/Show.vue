<script setup lang="ts">
import { Form, Head, Link, setLayoutProps, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ClipboardCheck, Download } from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import {
    answer,
    close,
    index,
    raiseFinding,
    reschedule,
    show,
} from '@/routes/audits';
import { show as showNcr } from '@/routes/nonconformances';
import { evidence } from '@/routes/reports';
import { index as riskRegister, show as showRisk } from '@/routes/risks';
import { formatDate, stages } from '../nonconformances/labels';
import type { Stage } from '../nonconformances/labels';

const outcomes = {
    conforming: 'Conforming',
    nonconforming: 'Nonconforming',
    not_applicable: 'Not applicable',
};
type Check = {
    id: number;
    question: string;
    outcome: keyof typeof outcomes | null;
    evidence: string | null;
    answered_by_name: string | null;
    answered_at: string | null;
    ncr: { id: number | null; reference: string; status: Stage } | null;
    risks: { id: number; reference: string; title: string }[];
};
const props = defineProps<{
    audit: {
        id: number;
        reference: string;
        title: string;
        scope: string;
        scheduled_on: string;
        auditor_id: number | null;
        auditor_name: string;
        closed_at: string | null;
        closed_by_name: string | null;
    };
    checks: Check[];
    canConduct: boolean;
    canSchedule: boolean;
    today: string;
    auditors: { id: number; name: string; email: string }[];
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Audits', href: index() },
        { title: props.audit.reference, href: show(props.audit.id) },
    ],
});

const page = usePage();
const ready = computed(
    () =>
        props.checks.length > 0 &&
        props.checks.every(
            (check) =>
                check.outcome &&
                (check.outcome !== 'nonconforming' || check.ncr),
        ),
);
const answered = computed(
    () => props.checks.filter((check) => check.outcome).length,
);
</script>

<template>
    <div class="mx-auto w-full max-w-5xl space-y-5 px-4 py-7 sm:px-8">
        <Head :title="audit.reference + ' · ' + audit.title" />
        <header class="rounded-2xl p-6 workspace-banner sm:p-8">
            <Link
                :href="index()"
                class="mb-5 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                ><ArrowLeft class="size-4" /> Audits</Link
            >
            <p class="font-mono text-sm text-muted-foreground">
                {{ audit.reference }}
            </p>
            <h1
                class="mt-2 text-3xl font-semibold tracking-tight break-words sm:text-4xl"
            >
                {{ audit.title }}
            </h1>
            <Button
                v-if="page.props.auth.user.quality_role === 'manager'"
                as-child
                variant="outline"
                class="mt-4"
            >
                <a :href="evidence.url(audit.id)"><Download /> Evidence CSV</a>
            </Button>
            <p class="mt-2 text-sm text-muted-foreground">
                {{ audit.auditor_name }} · Scheduled
                {{ formatDate(audit.scheduled_on) }}
            </p>
        </header>
        <section class="space-y-4 rounded-2xl border bg-card p-5">
            <h2 class="font-semibold">Scope</h2>
            <p class="text-sm leading-6 break-words whitespace-pre-wrap">
                {{ audit.scope }}
            </p>
            <details v-if="canSchedule" class="rounded-xl border p-4">
                <summary class="cursor-pointer text-sm font-semibold">
                    Change date or auditor
                </summary>
                <Form
                    v-bind="reschedule.form(audit.id)"
                    v-slot="{ errors, processing }"
                    class="mt-3 grid gap-3 sm:grid-cols-2"
                >
                    <label class="grid min-w-0 gap-2 text-sm"
                        >Auditor
                        <select
                            name="auditor_id"
                            :value="audit.auditor_id ?? ''"
                            class="h-9 min-w-0 rounded-md border bg-background px-3"
                            required
                        >
                            <option value="">Select an auditor</option>
                            <option
                                v-for="member in auditors"
                                :key="member.id"
                                :value="member.id"
                            >
                                {{ member.name }} ({{ member.email }})
                            </option></select
                        ><InputError :message="errors.auditor_id" />
                    </label>
                    <label class="grid gap-2 text-sm"
                        >Scheduled date
                        <Input
                            name="scheduled_on"
                            type="date"
                            :default-value="audit.scheduled_on"
                            :min="today"
                            required
                        /><InputError :message="errors.scheduled_on" />
                    </label>
                    <div class="sm:col-span-2">
                        <InputError :message="errors.workflow" /><Button
                            type="submit"
                            :disabled="processing"
                            >Update schedule</Button
                        >
                    </div>
                </Form>
            </details>
        </section>

        <section class="space-y-3" aria-labelledby="checklist-heading">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2
                    id="checklist-heading"
                    class="flex items-center gap-2 text-xl font-semibold"
                >
                    <ClipboardCheck class="size-5" /> Checklist
                </h2>
                <Badge variant="outline"
                    >{{ answered }} / {{ checks.length }} answered</Badge
                >
            </div>
            <article
                v-for="check in checks"
                :key="check.id"
                class="space-y-3 rounded-2xl border bg-card p-5"
            >
                <header
                    class="flex flex-wrap items-start justify-between gap-2"
                >
                    <h3 class="font-semibold break-words">
                        {{ check.question }}
                    </h3>
                    <Badge
                        :variant="
                            check.outcome === 'nonconforming'
                                ? 'destructive'
                                : 'secondary'
                        "
                        >{{
                            check.outcome
                                ? outcomes[check.outcome]
                                : 'Unanswered'
                        }}</Badge
                    >
                </header>
                <p
                    v-if="check.evidence"
                    class="text-sm leading-6 break-words whitespace-pre-wrap"
                >
                    {{ check.evidence }}
                </p>
                <p
                    v-if="check.answered_by_name && check.answered_at"
                    class="text-xs text-muted-foreground"
                >
                    Recorded by {{ check.answered_by_name }} on
                    {{ formatDate(check.answered_at) }}
                </p>
                <details
                    v-if="canConduct && !check.ncr"
                    class="rounded-xl border p-3"
                >
                    <summary class="cursor-pointer text-sm font-semibold">
                        {{ check.outcome ? 'Edit result' : 'Record result' }}
                    </summary>
                    <Form
                        v-bind="answer.form([audit.id, check.id])"
                        v-slot="{ errors, processing }"
                        class="mt-3 space-y-3"
                    >
                        <label class="grid max-w-sm gap-2 text-sm"
                            >Outcome
                            <select
                                name="outcome"
                                :value="check.outcome ?? ''"
                                class="h-9 rounded-md border bg-background px-3"
                                required
                            >
                                <option value="">Select an outcome</option>
                                <option
                                    v-for="(label, value) in outcomes"
                                    :key="value"
                                    :value="value"
                                >
                                    {{ label }}
                                </option></select
                            ><InputError :message="errors.outcome" />
                        </label>
                        <label class="grid gap-2 text-sm"
                            >Evidence or reason
                            <textarea
                                name="evidence"
                                :value="check.evidence ?? ''"
                                rows="3"
                                maxlength="5000"
                                required
                                class="rounded-md border bg-background p-3"
                            /><InputError :message="errors.evidence" />
                        </label>
                        <InputError :message="errors.workflow" /><Button
                            type="submit"
                            :disabled="processing"
                            >Save result</Button
                        >
                    </Form>
                </details>
                <Form
                    v-if="
                        canConduct &&
                        check.outcome === 'nonconforming' &&
                        !check.ncr
                    "
                    v-bind="raiseFinding.form([audit.id, check.id])"
                    v-slot="{ errors, processing }"
                    class="space-y-2 rounded-xl border border-orange-500/35 p-3"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <label
                            class="text-sm font-medium"
                            :for="'severity-' + check.id"
                            >Finding severity</label
                        >
                        <select
                            :id="'severity-' + check.id"
                            name="severity"
                            class="h-9 rounded-md border bg-background px-3 text-sm"
                            required
                        >
                            <option value="minor">Minor</option>
                            <option value="major">Major</option>
                            <option value="critical">Critical</option>
                        </select>
                        <Button type="submit" :disabled="processing"
                            >Raise linked NCR</Button
                        >
                    </div>
                    <InputError :message="errors.severity" /><InputError
                        :message="errors.workflow"
                    />
                </Form>
                <div
                    v-if="check.ncr"
                    class="flex flex-wrap items-center gap-3 rounded-xl bg-muted/50 p-3 text-sm"
                >
                    <Link
                        v-if="check.ncr.id"
                        :href="showNcr(check.ncr.id)"
                        class="font-semibold text-primary hover:underline"
                        >{{ check.ncr.reference }}</Link
                    >
                    <span v-else class="font-semibold">{{
                        check.ncr.reference
                    }}</span>
                    <Badge variant="outline">{{
                        stages[check.ncr.status]
                    }}</Badge>
                    <Link
                        :href="riskRegister({ query: { finding: check.id } })"
                        class="ml-auto font-semibold text-primary hover:underline"
                        >Register related risk</Link
                    >
                </div>
                <ul v-if="check.risks.length" class="space-y-1 text-sm">
                    <li v-for="risk in check.risks" :key="risk.id">
                        <Link
                            :href="showRisk(risk.id)"
                            class="text-primary hover:underline"
                            >{{ risk.reference }} · {{ risk.title }}</Link
                        >
                    </li>
                </ul>
            </article>
        </section>

        <section class="space-y-2 rounded-2xl border bg-card p-5">
            <h2 class="font-semibold">
                {{ audit.closed_at ? 'Audit closed' : 'Close audit' }}
            </h2>
            <p v-if="audit.closed_at" class="text-sm text-muted-foreground">
                Closed {{ formatDate(audit.closed_at)
                }}<span v-if="audit.closed_by_name">
                    by {{ audit.closed_by_name }}</span
                >. Linked NCRs track follow-up independently.
            </p>
            <p v-else-if="!ready" class="text-sm text-muted-foreground">
                Complete every check and raise an NCR for each nonconforming
                result before closing.
            </p>
            <Form
                v-else-if="canConduct"
                v-bind="close.form(audit.id)"
                v-slot="{ errors, processing }"
                class="space-y-3"
            >
                <p class="text-sm text-muted-foreground">
                    The checklist will be locked. Continue follow-up in the
                    linked NCRs.
                </p>
                <InputError :message="errors.workflow" /><Button
                    type="submit"
                    :disabled="processing"
                    >Close audit</Button
                >
            </Form>
        </section>
    </div>
</template>
