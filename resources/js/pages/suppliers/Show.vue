<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, ClipboardCheck } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PartnerFields from '@/components/PartnerFields.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { show as showNcr } from '@/routes/nonconformances';
import { assess, index, raiseDefect, show, update } from '@/routes/suppliers';
import { formatDate, stages } from '../nonconformances/labels';
import type { Stage } from '../nonconformances/labels';

type Performance = {
    period_from: string;
    period_to: string;
    deliveries: number;
    on_time_rate: number | null;
    rejection_rate: number | null;
};
type Assessment = Performance & {
    id: number;
    decision: string;
    next_review_on: string | null;
    evidence: string;
    assessor_name: string;
    created_at: string;
};
type Incident = {
    id: number;
    order_reference: string | null;
    ncr: {
        id: number;
        reference: string;
        title: string;
        status: Stage;
        occurred_on: string;
    } | null;
};
type Page<T> = { data: T[]; current_page: number; last_page: number };
const props = defineProps<{
    supplier: {
        id: number;
        code: string;
        name: string;
        scope: string;
        contact_name: string | null;
        contact_email: string | null;
        status: string;
        next_review_on: string | null;
    };
    performance: Performance | null;
    defects: { total: number; open: number };
    assessments: Page<Assessment> | null;
    incidents: Page<Incident> | null;
    canManage: boolean;
    today: string;
}>();
const decision = ref('approved');
setLayoutProps({
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Suppliers', href: index() },
        { title: props.supplier.code, href: show(props.supplier.id) },
    ],
});

function rate(value: number | null | undefined) {
    return value == null ? '—' : value + '%';
}
</script>

<template>
    <div class="mx-auto w-full max-w-6xl space-y-5 px-4 py-7 sm:px-8">
        <Head :title="supplier.code + ' · ' + supplier.name" />
        <header class="rounded-2xl p-6 workspace-banner sm:p-8">
            <Link
                :href="index()"
                class="mb-5 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                ><ArrowLeft class="size-4" /> Suppliers</Link
            >
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-mono text-sm text-muted-foreground">{{
                    supplier.code
                }}</span
                ><Badge
                    :variant="
                        supplier.status === 'suspended'
                            ? 'destructive'
                            : 'secondary'
                    "
                    class="capitalize"
                    >{{ supplier.status }}</Badge
                ><Badge
                    v-if="
                        supplier.next_review_on &&
                        supplier.next_review_on < today
                    "
                    variant="destructive"
                    >Review overdue</Badge
                >
            </div>
            <h1
                class="mt-2 text-3xl font-semibold tracking-tight break-words sm:text-4xl"
            >
                {{ supplier.name }}
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                {{
                    supplier.next_review_on
                        ? 'Next review ' + formatDate(supplier.next_review_on)
                        : 'No review date scheduled'
                }}
            </p>
        </header>
        <section class="space-y-4 rounded-2xl border bg-card p-5">
            <div>
                <h2 class="font-semibold">Supply scope</h2>
                <p
                    class="mt-2 text-sm leading-6 break-words whitespace-pre-wrap"
                >
                    {{ supplier.scope }}
                </p>
            </div>
            <p
                v-if="
                    canManage &&
                    (supplier.contact_name || supplier.contact_email)
                "
                class="text-sm break-all text-muted-foreground"
            >
                {{
                    [supplier.contact_name, supplier.contact_email]
                        .filter(Boolean)
                        .join(' · ')
                }}
            </p>
            <details v-if="canManage" class="rounded-xl border p-4">
                <summary class="cursor-pointer text-sm font-semibold">
                    Edit supplier details
                </summary>
                <Form
                    v-bind="update.form(supplier.id)"
                    v-slot="{ errors, processing }"
                    class="mt-3 space-y-4"
                >
                    <PartnerFields
                        name-label="Supplier name"
                        include-scope
                        :values="supplier"
                        :errors="errors"
                    /><Button type="submit" :disabled="processing"
                        >Update details</Button
                    >
                </Form>
            </details>
        </section>
        <section class="space-y-4 rounded-2xl border bg-card p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-semibold">Supplier performance</h2>
                <p v-if="performance" class="text-xs text-muted-foreground">
                    Assessment period
                    {{ formatDate(performance.period_from) }} –
                    {{ formatDate(performance.period_to) }} ·
                    {{ performance.deliveries }} deliveries
                </p>
            </div>
            <dl class="grid gap-3 sm:grid-cols-3">
                <div class="rounded-xl bg-muted/60 p-4">
                    <dt class="text-sm text-muted-foreground">
                        On-time deliveries
                    </dt>
                    <dd class="mt-1 text-2xl font-semibold">
                        {{ rate(performance?.on_time_rate) }}
                    </dd>
                </div>
                <div class="rounded-xl bg-muted/60 p-4">
                    <dt class="text-sm text-muted-foreground">
                        Rejected deliveries
                    </dt>
                    <dd class="mt-1 text-2xl font-semibold">
                        {{ rate(performance?.rejection_rate) }}
                    </dd>
                </div>
                <div class="rounded-xl bg-muted/60 p-4">
                    <dt class="text-sm text-muted-foreground">
                        Open supplier defects
                    </dt>
                    <dd class="mt-1 text-2xl font-semibold">
                        {{ defects.open }}
                        <span class="text-sm text-muted-foreground"
                            >of {{ defects.total }} logged</span
                        >
                    </dd>
                </div>
            </dl>
        </section>
        <div v-if="canManage" class="grid items-start gap-5 lg:grid-cols-2">
            <section class="min-w-0 space-y-4 rounded-2xl border bg-card p-5">
                <h2 class="flex items-center gap-2 text-lg font-semibold">
                    <ClipboardCheck class="size-5 text-muted-foreground" />
                    Assessments
                </h2>
                <details class="rounded-xl border p-4">
                    <summary class="cursor-pointer text-sm font-semibold">
                        Record assessment and approval
                    </summary>
                    <Form
                        v-bind="assess.form(supplier.id)"
                        v-slot="{ errors, processing }"
                        reset-on-success
                        class="mt-4 grid gap-3 sm:grid-cols-2"
                    >
                        <label class="grid gap-2 text-sm"
                            >Period starts
                            <Input
                                name="period_from"
                                type="date"
                                :max="today"
                                required
                            /><InputError :message="errors.period_from" />
                        </label>
                        <label class="grid gap-2 text-sm"
                            >Period ends
                            <Input
                                name="period_to"
                                type="date"
                                :max="today"
                                :default-value="today"
                                required
                            /><InputError :message="errors.period_to" />
                        </label>
                        <label class="grid gap-2 text-sm sm:col-span-2"
                            >Total deliveries
                            <Input
                                name="deliveries"
                                type="number"
                                min="0"
                                max="1000000"
                                required
                            /><InputError :message="errors.deliveries" />
                        </label>
                        <label class="grid gap-2 text-sm"
                            >On time
                            <Input
                                name="on_time_deliveries"
                                type="number"
                                min="0"
                                required
                            /><InputError
                                :message="errors.on_time_deliveries"
                            />
                        </label>
                        <label class="grid gap-2 text-sm"
                            >Rejected
                            <Input
                                name="rejected_deliveries"
                                type="number"
                                min="0"
                                required
                            /><InputError
                                :message="errors.rejected_deliveries"
                            />
                        </label>
                        <label class="grid gap-2 text-sm"
                            >Decision
                            <select
                                v-model="decision"
                                name="decision"
                                class="h-9 rounded-md border bg-background px-3"
                            >
                                <option value="approved">Approved</option>
                                <option value="conditional">Conditional</option>
                                <option value="suspended">
                                    Suspended
                                </option></select
                            ><InputError :message="errors.decision" />
                        </label>
                        <label class="grid gap-2 text-sm"
                            >Next review{{
                                decision === 'suspended' ? ' (optional)' : ''
                            }}
                            <Input
                                name="next_review_on"
                                type="date"
                                :min="today"
                                :required="decision !== 'suspended'"
                            /><InputError :message="errors.next_review_on" />
                        </label>
                        <label class="grid gap-2 text-sm sm:col-span-2"
                            >Evidence and conditions
                            <textarea
                                name="evidence"
                                rows="4"
                                maxlength="5000"
                                required
                                class="rounded-md border bg-background p-3"
                            /><InputError :message="errors.evidence" />
                        </label>
                        <div class="sm:col-span-2">
                            <Button type="submit" :disabled="processing"
                                >Save assessment</Button
                            >
                        </div>
                    </Form>
                </details>
                <p
                    v-if="!assessments?.data.length"
                    class="text-sm text-muted-foreground"
                >
                    No assessments recorded.
                </p>
                <ol v-else class="divide-y">
                    <li
                        v-for="item in assessments.data"
                        :key="item.id"
                        class="space-y-1 py-3"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <p class="text-sm font-semibold">
                                {{ formatDate(item.period_from) }} –
                                {{ formatDate(item.period_to) }}
                            </p>
                            <Badge variant="outline" class="capitalize">{{
                                item.decision
                            }}</Badge>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ item.assessor_name }} ·
                            {{ item.deliveries }} deliveries ·
                            {{ rate(item.on_time_rate) }} on time ·
                            {{ rate(item.rejection_rate) }} rejected
                        </p>
                        <p
                            class="text-sm leading-6 break-words whitespace-pre-wrap"
                        >
                            {{ item.evidence }}
                        </p>
                    </li>
                </ol>
                <nav
                    v-if="assessments && assessments.last_page > 1"
                    class="flex gap-2"
                    aria-label="Assessment pages"
                >
                    <Button
                        v-if="assessments.current_page > 1"
                        as-child
                        variant="outline"
                        ><Link
                            :href="
                                show(supplier.id, {
                                    query: {
                                        assessments:
                                            assessments.current_page - 1,
                                        incidents: incidents?.current_page,
                                    },
                                })
                            "
                            >Previous</Link
                        ></Button
                    >
                    <Button
                        v-if="assessments.current_page < assessments.last_page"
                        as-child
                        variant="outline"
                        ><Link
                            :href="
                                show(supplier.id, {
                                    query: {
                                        assessments:
                                            assessments.current_page + 1,
                                        incidents: incidents?.current_page,
                                    },
                                })
                            "
                            >Next</Link
                        ></Button
                    >
                </nav>
            </section>

            <section class="min-w-0 space-y-4 rounded-2xl border bg-card p-5">
                <h2 class="text-lg font-semibold">Supplier defects</h2>
                <details class="rounded-xl border p-4">
                    <summary class="cursor-pointer text-sm font-semibold">
                        Report a defect
                    </summary>
                    <Form
                        v-bind="raiseDefect.form(supplier.id)"
                        v-slot="{ errors, processing }"
                        class="mt-4 grid gap-3 sm:grid-cols-2"
                    >
                        <label class="grid gap-2 text-sm sm:col-span-2"
                            >Title
                            <Input
                                name="title"
                                maxlength="180"
                                required
                            /><InputError :message="errors.title" />
                        </label>
                        <label class="grid gap-2 text-sm"
                            >Observed on
                            <Input
                                name="occurred_on"
                                type="date"
                                :max="today"
                                :default-value="today"
                                required
                            /><InputError :message="errors.occurred_on" />
                        </label>
                        <label class="grid gap-2 text-sm"
                            >Severity
                            <select
                                name="severity"
                                class="h-9 rounded-md border bg-background px-3"
                            >
                                <option value="minor">Minor</option>
                                <option value="major">Major</option>
                                <option value="critical">
                                    Critical
                                </option></select
                            ><InputError :message="errors.severity" />
                        </label>
                        <label class="grid gap-2 text-sm sm:col-span-2"
                            >Order or batch reference (optional)
                            <Input
                                name="order_reference"
                                maxlength="180"
                            /><InputError :message="errors.order_reference" />
                        </label>
                        <label class="grid gap-2 text-sm sm:col-span-2"
                            >Defect description
                            <textarea
                                name="description"
                                rows="4"
                                maxlength="4500"
                                required
                                class="rounded-md border bg-background p-3"
                            /><InputError :message="errors.description" />
                        </label>
                        <div class="sm:col-span-2">
                            <Button type="submit" :disabled="processing"
                                >Raise NCR</Button
                            >
                        </div>
                    </Form>
                </details>
                <p
                    v-if="!incidents?.data.length"
                    class="text-sm text-muted-foreground"
                >
                    No defects reported.
                </p>
                <ul v-else class="divide-y">
                    <li
                        v-for="incident in incidents.data"
                        :key="incident.id"
                        class="py-3"
                    >
                        <template v-if="incident.ncr">
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <Link
                                    :href="showNcr(incident.ncr.id)"
                                    class="font-semibold text-primary hover:underline"
                                    >{{ incident.ncr.reference }} ·
                                    {{ incident.ncr.title }}</Link
                                ><Badge variant="outline">{{
                                    stages[incident.ncr.status]
                                }}</Badge>
                            </div>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ formatDate(incident.ncr.occurred_on)
                                }}<span v-if="incident.order_reference">
                                    · {{ incident.order_reference }}</span
                                >
                            </p>
                        </template>
                    </li>
                </ul>
                <nav
                    v-if="incidents && incidents.last_page > 1"
                    class="flex gap-2"
                    aria-label="Defect pages"
                >
                    <Button
                        v-if="incidents.current_page > 1"
                        as-child
                        variant="outline"
                        ><Link
                            :href="
                                show(supplier.id, {
                                    query: {
                                        incidents: incidents.current_page - 1,
                                        assessments: assessments?.current_page,
                                    },
                                })
                            "
                            >Previous</Link
                        ></Button
                    >
                    <Button
                        v-if="incidents.current_page < incidents.last_page"
                        as-child
                        variant="outline"
                        ><Link
                            :href="
                                show(supplier.id, {
                                    query: {
                                        incidents: incidents.current_page + 1,
                                        assessments: assessments?.current_page,
                                    },
                                })
                            "
                            >Next</Link
                        ></Button
                    >
                </nav>
            </section>
        </div>
    </div>
</template>
