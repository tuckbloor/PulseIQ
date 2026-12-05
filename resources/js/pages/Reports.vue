<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, BarChart3, Download, Users } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { index as assets } from '@/routes/assets';
import { index as audits } from '@/routes/audits';
import { index as customers } from '@/routes/customers';
import { index as documents } from '@/routes/documents';
import { index as nonconformances } from '@/routes/nonconformances';
import { index as access } from '@/routes/quality-access';
import { index, records, summary, work } from '@/routes/reports';
import { destroy, store } from '@/routes/reports/saved';
import { index as risks } from '@/routes/risks';
import { index as suppliers } from '@/routes/suppliers';
import { index as training } from '@/routes/training';
import { formatDate } from './nonconformances/labels';

const moduleRoutes = {
    documents,
    nonconformances,
    audits,
    risks,
    training,
    assets,
    suppliers,
    customers,
};
type Module = keyof typeof moduleRoutes;

const props = defineProps<{
    period: { from: string; to: string };
    today: string;
    savedReports: { id: number; name: string; from: string; to: string }[];
    modules: Record<Module, string>;
    metrics: Record<
        Module,
        { activity: Record<string, number>; workload: Record<string, number> }
    >;
    trend: { month: string; reported: number; closed: number }[];
    workspace: {
        members: number;
        administrators: number;
        reviewers: number;
        unassigned: number;
    };
}>();

const page = usePage();
const from = ref(props.period.from);
const to = ref(props.period.to);
const loading = ref(false);
const chartMax = computed(() =>
    Math.max(
        1,
        ...props.trend.flatMap(({ reported, closed }) => [reported, closed]),
    ),
);
const hasTrend = computed(() =>
    props.trend.some(({ reported, closed }) => reported > 0 || closed > 0),
);
const people = computed(() => [
    { label: 'Users with workspace access', value: props.workspace.members },
    { label: 'Administrators', value: props.workspace.administrators },
    { label: 'Reviewers', value: props.workspace.reviewers },
    { label: 'Accounts awaiting a role', value: props.workspace.unassigned },
]);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Reports', href: index() },
        ],
    },
});

function applyPeriod() {
    router.get(
        index.url(),
        { from: from.value, to: to.value },
        {
            preserveState: true,
            preserveScroll: true,
            onStart: () => {
                loading.value = true;
            },
            onFinish: () => {
                loading.value = false;
            },
        },
    );
}

function choosePeriod(days: number) {
    const end = new Date(props.today + 'T00:00:00Z');
    end.setUTCDate(end.getUTCDate() - (days - 1));
    from.value = end.toISOString().slice(0, 10);
    to.value = props.today;
    applyPeriod();
}

function monthLabel(date: string) {
    return new Date(date + 'T00:00:00').toLocaleDateString(undefined, {
        year: 'numeric',
        month: 'short',
    });
}
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-7 sm:px-8">
        <Head title="Reports" />
        <header
            class="flex flex-wrap items-end justify-between gap-5 rounded-2xl p-6 workspace-banner sm:p-8"
        >
            <div>
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    Quality reports
                </h1>
                <p
                    class="mt-2 max-w-xl text-sm leading-6 text-muted-foreground"
                >
                    Compare activity across the workspace and see outstanding
                    work that needs attention.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    as-child
                    class="bg-primary text-primary-foreground hover:bg-primary/90"
                >
                    <a :href="summary.url({ query: period })"
                        ><Download /> Summary CSV</a
                    >
                </Button>
                <Button
                    as-child
                    variant="outline"
                    class="rounded-full bg-card hover:bg-muted"
                >
                    <a :href="work.url()"><Download /> Open work CSV</a>
                </Button>
            </div>
        </header>

        <section
            class="rounded-2xl border bg-card p-5"
            aria-labelledby="period-heading"
        >
            <h2 id="period-heading" class="text-lg font-semibold">
                Reporting period
            </h2>
            <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
                <form
                    class="flex flex-wrap items-end gap-3"
                    @submit.prevent="applyPeriod"
                >
                    <label class="grid gap-1.5 text-sm font-medium"
                        >From
                        <Input
                            v-model="from"
                            type="date"
                            :max="to || today"
                            required
                        />
                        <InputError :message="page.props.errors.from" />
                    </label>
                    <label class="grid gap-1.5 text-sm font-medium"
                        >To
                        <Input
                            v-model="to"
                            type="date"
                            :min="from"
                            :max="today"
                            required
                        />
                        <InputError :message="page.props.errors.to" />
                    </label>
                    <Button type="submit" :disabled="loading"
                        >Apply dates</Button
                    >
                </form>
                <div
                    class="flex flex-wrap gap-2"
                    aria-label="Quick reporting periods"
                >
                    <Button
                        v-for="days in [30, 90, 365]"
                        :key="days"
                        type="button"
                        size="sm"
                        variant="outline"
                        :disabled="loading"
                        @click="choosePeriod(days)"
                        >Last {{ days }} days</Button
                    >
                </div>
            </div>
            <p class="mt-3 text-xs leading-5 text-muted-foreground">
                Activity covers {{ formatDate(period.from) }} to
                {{ formatDate(period.to) }}. Workload and the open work export
                reflect {{ formatDate(today) }}.
            </p>
        </section>

        <section
            class="rounded-2xl border bg-card p-5"
            aria-labelledby="saved-heading"
        >
            <h2 id="saved-heading" class="text-lg font-semibold">
                Saved reports
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Save the applied dates for reuse. Each report refreshes its
                figures when opened.
            </p>
            <Form
                v-bind="store.form()"
                v-slot="{ errors, processing }"
                reset-on-success
                preserve-scroll
                class="mt-3 flex flex-wrap items-end gap-3"
            >
                <input type="hidden" name="from" :value="period.from" />
                <input type="hidden" name="to" :value="period.to" />
                <label class="grid gap-1.5 text-sm font-medium">
                    Report name
                    <Input name="name" maxlength="100" required />
                    <InputError
                        :message="errors.name || errors.from || errors.to"
                    />
                </label>
                <Button
                    type="submit"
                    variant="outline"
                    :disabled="processing || loading"
                    >Save dates</Button
                >
            </Form>
            <ul v-if="savedReports.length" class="mt-4 divide-y border-t">
                <li
                    v-for="saved in savedReports"
                    :key="saved.id"
                    class="flex flex-wrap items-center justify-between gap-2 py-3"
                >
                    <Link
                        :href="
                            index({ query: { from: saved.from, to: saved.to } })
                        "
                        class="text-sm font-medium text-primary hover:underline"
                    >
                        {{ saved.name }}
                        <span
                            class="block text-xs font-normal text-muted-foreground"
                            >{{ formatDate(saved.from) }} to
                            {{ formatDate(saved.to) }}</span
                        >
                    </Link>
                    <Form
                        v-bind="destroy.form(saved.id)"
                        v-slot="{ processing }"
                        preserve-scroll
                    >
                        <Button
                            type="submit"
                            size="sm"
                            variant="ghost"
                            :aria-label="'Remove ' + saved.name"
                            :disabled="processing"
                            >Remove</Button
                        >
                    </Form>
                </li>
            </ul>
        </section>

        <div class="grid items-start gap-5 lg:grid-cols-[1.6fr_1fr]">
            <section class="space-y-4 rounded-2xl border bg-card p-5">
                <h2 class="flex items-center gap-2 text-lg font-semibold">
                    <BarChart3 class="size-5 text-muted-foreground" /> NCRs
                    reported and closed
                </h2>
                <p
                    v-if="!hasTrend"
                    class="rounded-xl bg-muted/50 p-5 text-sm text-muted-foreground"
                >
                    No NCRs were reported or closed during this period.
                </p>
                <template v-else>
                    <div
                        class="flex flex-wrap gap-x-4 gap-y-2 text-xs text-muted-foreground"
                    >
                        <span class="flex items-center gap-2"
                            ><span
                                class="size-2 rounded-full bg-indigo-600"
                                aria-hidden="true"
                            ></span>
                            Reported</span
                        >
                        <span class="flex items-center gap-2"
                            ><span
                                class="size-2 rounded-full bg-teal-600"
                                aria-hidden="true"
                            ></span>
                            Closed</span
                        >
                    </div>
                    <ol class="space-y-3">
                        <li
                            v-for="month in trend"
                            :key="month.month"
                            class="grid grid-cols-[5.5rem_minmax(0,1fr)_3.5rem] items-center gap-2 text-xs"
                        >
                            <span class="font-medium">{{
                                monthLabel(month.month)
                            }}</span>
                            <div class="space-y-1.5" aria-hidden="true">
                                <div
                                    class="h-2 overflow-hidden rounded-full bg-muted"
                                >
                                    <div
                                        class="h-full rounded-full bg-indigo-600 dark:bg-indigo-400"
                                        :style="{
                                            width:
                                                (100 * month.reported) /
                                                    chartMax +
                                                '%',
                                        }"
                                    ></div>
                                </div>
                                <div
                                    class="h-2 overflow-hidden rounded-full bg-muted"
                                >
                                    <div
                                        class="h-full rounded-full bg-teal-600 dark:bg-teal-400"
                                        :style="{
                                            width:
                                                (100 * month.closed) /
                                                    chartMax +
                                                '%',
                                        }"
                                    ></div>
                                </div>
                            </div>
                            <span
                                class="text-right text-muted-foreground tabular-nums"
                                aria-hidden="true"
                                >{{ month.reported }} / {{ month.closed }}</span
                            >
                            <span class="sr-only"
                                >{{ month.reported }} reported and
                                {{ month.closed }} closed.</span
                            >
                        </li>
                    </ol>
                </template>
            </section>

            <section class="rounded-2xl border bg-card p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="flex items-center gap-2 text-lg font-semibold">
                        <Users class="size-5 text-muted-foreground" /> Workspace
                        access
                    </h2>
                    <Link
                        :href="access()"
                        class="text-sm font-semibold text-primary hover:underline"
                        >Users and roles</Link
                    >
                </div>
                <dl class="mt-3 divide-y">
                    <div
                        v-for="item in people"
                        :key="item.label"
                        class="flex items-center justify-between gap-3 py-3 text-sm"
                    >
                        <dt class="text-muted-foreground">{{ item.label }}</dt>
                        <dd class="font-semibold tabular-nums">
                            {{ item.value }}
                        </dd>
                    </div>
                </dl>
            </section>
        </div>

        <section class="space-y-3" aria-labelledby="modules-heading">
            <h2 id="modules-heading" class="text-xl font-semibold">
                Activity and workload by module
            </h2>
            <div class="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="(name, module) in modules"
                    :key="module"
                    class="min-w-0 rounded-2xl border bg-card p-5"
                >
                    <Link
                        :href="moduleRoutes[module]()"
                        class="group flex items-center justify-between gap-2 font-semibold hover:text-indigo-700 dark:hover:text-indigo-300"
                    >
                        <h3>{{ name }}</h3>
                        <ArrowRight
                            class="size-4 text-muted-foreground group-hover:text-foreground"
                        />
                    </Link>
                    <h4
                        class="mt-4 text-xs font-semibold text-muted-foreground"
                    >
                        Activity in period
                    </h4>
                    <dl class="mt-1">
                        <div
                            v-for="(count, label) in metrics[module].activity"
                            :key="label"
                            class="flex justify-between gap-3 py-1.5 text-sm"
                        >
                            <dt>
                                <Link
                                    :href="
                                        records(module, {
                                            query: { ...period, metric: label },
                                        })
                                    "
                                    class="text-primary underline-offset-4 hover:underline"
                                    >{{ label }}</Link
                                >
                            </dt>
                            <dd class="font-semibold tabular-nums">
                                {{ count }}
                            </dd>
                        </div>
                    </dl>
                    <h4
                        class="mt-3 border-t pt-3 text-xs font-semibold text-muted-foreground"
                    >
                        Current workload
                    </h4>
                    <dl class="mt-1">
                        <div
                            v-for="(count, label) in metrics[module].workload"
                            :key="label"
                            class="flex justify-between gap-3 py-1.5 text-sm"
                        >
                            <dt>
                                <Link
                                    :href="
                                        records(module, {
                                            query: { ...period, metric: label },
                                        })
                                    "
                                    class="text-primary underline-offset-4 hover:underline"
                                    >{{ label }}</Link
                                >
                            </dt>
                            <dd
                                class="font-semibold tabular-nums"
                                :class="{
                                    'text-destructive':
                                        label.includes('overdue') && count > 0,
                                }"
                            >
                                {{ count }}
                            </dd>
                        </div>
                    </dl>
                </article>
            </div>
        </section>
    </div>
</template>
