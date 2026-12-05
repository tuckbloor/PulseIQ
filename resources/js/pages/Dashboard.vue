<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    ArrowUpRight,
    Bell,
    Check,
    ClipboardCheck,
    ClipboardList,
    Clock3,
    FileCheck,
    FileText,
    LockKeyhole,
} from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { workspaceNavigation } from '@/lib/workspaceNavigation';
import { dashboard } from '@/routes';
import { show as showAudit } from '@/routes/audits';
import { inbox, index, show as showDocument } from '@/routes/documents';
import {
    index as nonconformances,
    show as showNcr,
} from '@/routes/nonconformances';
import { index as reports } from '@/routes/reports';

const eventTypes = {
    document: { icon: FileCheck, href: showDocument },
    nonconformance: { icon: ClipboardList, href: showNcr },
    audit: { icon: ClipboardCheck, href: showAudit },
};

type Deadline = {
    id: number;
    work_id: number;
    kind: 'document' | 'nonconformance';
    label: string;
    title: string;
    due_on: string;
    assignee: string | null;
};

const props = defineProps<{
    overview: {
        documents: number;
        actionRequired: number;
        overdue: number;
        unread: number;
        capaAssignments: number;
        reminders: Deadline[];
        escalations: Deadline[];
        activity: {
            kind: keyof typeof eventTypes;
            id: number;
            title: string;
            event: string;
            reference: string;
            occurred_at: string;
        }[];
    } | null;
}>();

const deadlineGroups = computed(() =>
    [
        {
            title: 'My deadline reminders',
            items: props.overview?.reminders ?? [],
            escalation: false,
        },
        {
            title: 'Escalations for admins',
            items: props.overview?.escalations ?? [],
            escalation: true,
        },
    ].filter((group) => group.items.length > 0),
);

const page = usePage();
const user = computed(() => page.props.auth.user);
const groups = computed(() =>
    workspaceNavigation(user.value.quality_role).filter((group) =>
        ['Quality', 'Operations'].includes(group.label),
    ),
);
const assignments = computed(() =>
    props.overview
        ? [
              {
                  label: 'Document reviews and acknowledgments',
                  count: props.overview.actionRequired,
                  icon: FileText,
                  href: index({ query: { filter: 'mine' } }),
              },
              {
                  label: 'NCRs requiring action',
                  count: props.overview.capaAssignments,
                  icon: ClipboardList,
                  href: nonconformances({ query: { filter: 'mine' } }),
              },
              {
                  label: 'Unread document notifications',
                  count: props.overview.unread,
                  icon: Bell,
                  href: inbox(),
              },
          ]
        : [],
);

defineOptions({
    layout: { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] },
});

function activityTime(value: string) {
    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-8 sm:py-8">
        <Head title="Dashboard" />
        <header
            class="flex flex-wrap items-end justify-between gap-4 rounded-2xl px-5 py-6 workspace-banner sm:px-7 sm:py-7"
        >
            <div>
                <p
                    class="text-xs font-semibold tracking-[0.13em] text-primary uppercase"
                >
                    Dashboard
                </p>
                <h1
                    class="mt-2 text-3xl font-semibold tracking-[-0.04em] sm:text-4xl"
                >
                    Team handoffs
                </h1>
                <p class="mt-2 text-sm text-muted-foreground">
                    Welcome, {{ user.name }}. See what moved forward and what’s
                    waiting on you.
                </p>
            </div>
            <div v-if="overview" class="flex flex-wrap gap-2">
                <Button
                    v-if="user.quality_role === 'manager'"
                    variant="outline"
                    as-child
                    ><Link :href="reports()">Reports</Link></Button
                >
                <Button as-child
                    ><Link :href="index()"
                        >Document register <ArrowRight /></Link
                ></Button>
            </div>
        </header>

        <template v-if="overview">
            <section
                v-for="group in deadlineGroups"
                :key="group.title"
                class="overflow-hidden rounded-2xl border bg-card"
            >
                <h2
                    class="border-b bg-workspace-heading px-5 py-4 font-semibold"
                >
                    {{ group.title }}
                </h2>
                <ul class="divide-y">
                    <li
                        v-for="entry in group.items"
                        :key="entry.label + entry.work_id"
                    >
                        <Link
                            :href="eventTypes[entry.kind].href(entry.id)"
                            class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 hover:bg-muted/65"
                        >
                            <div>
                                <p class="font-medium">{{ entry.title }}</p>
                                <p class="text-sm text-muted-foreground">
                                    {{ entry.label
                                    }}<template v-if="group.escalation">
                                        ·
                                        {{
                                            entry.assignee ?? 'Unassigned'
                                        }}</template
                                    >
                                </p>
                            </div>
                            <span class="text-sm text-muted-foreground">
                                Due
                                <time :datetime="entry.due_on">{{
                                    entry.due_on
                                }}</time>
                            </span>
                        </Link>
                    </li>
                </ul>
            </section>
            <div class="grid items-start gap-4 lg:grid-cols-[1.35fr_1fr]">
                <section
                    aria-labelledby="activity-heading"
                    class="overflow-hidden rounded-2xl border bg-card"
                >
                    <header
                        class="flex items-center gap-3 border-b bg-workspace-heading px-5 py-4"
                    >
                        <span
                            class="grid size-8 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"
                            ><Clock3 class="size-4" aria-hidden="true"
                        /></span>
                        <h2
                            id="activity-heading"
                            class="text-base font-semibold"
                        >
                            Recent activity
                        </h2>
                    </header>
                    <ol v-if="overview.activity.length" class="divide-y">
                        <li
                            v-for="entry in overview.activity"
                            :key="entry.kind + '-' + entry.id"
                        >
                            <Link
                                :href="eventTypes[entry.kind].href(entry.id)"
                                class="group flex items-start gap-3 px-5 py-3.5 hover:bg-muted/65"
                            >
                                <span
                                    class="mt-0.5 grid size-8 shrink-0 place-items-center rounded-lg bg-secondary text-primary"
                                    ><component
                                        :is="eventTypes[entry.kind].icon"
                                        class="size-4"
                                        aria-hidden="true"
                                /></span>
                                <div class="min-w-0 flex-1">
                                    <div
                                        class="flex flex-wrap items-baseline gap-x-3 gap-y-0.5"
                                    >
                                        <p class="text-sm font-semibold">
                                            {{ entry.event }}
                                        </p>
                                        <time
                                            :datetime="entry.occurred_at"
                                            class="text-xs whitespace-nowrap text-muted-foreground"
                                            >{{
                                                activityTime(entry.occurred_at)
                                            }}</time
                                        >
                                    </div>
                                    <p
                                        class="mt-1 text-sm break-words text-muted-foreground"
                                    >
                                        {{ entry.reference }} ·
                                        {{ entry.title }}
                                    </p>
                                </div>
                                <ArrowUpRight
                                    class="mt-1 size-4 shrink-0 text-muted-foreground group-hover:text-primary"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    </ol>
                    <div v-else class="px-5 py-7">
                        <p class="text-sm font-medium">
                            No handoffs to show yet.
                        </p>
                        <p class="mt-1 text-sm leading-6 text-muted-foreground">
                            Document releases, NCRs, and completed audits appear
                            here as your team works.
                        </p>
                    </div>
                    <footer
                        class="flex flex-wrap items-center justify-between gap-2 border-t bg-muted/35 px-5 py-3 text-xs text-muted-foreground"
                    >
                        <span
                            >{{ overview.documents }}
                            {{
                                overview.documents === 1
                                    ? 'document'
                                    : 'documents'
                            }}
                            visible to you</span
                        >
                        <Link
                            :href="index()"
                            class="font-semibold text-primary hover:underline"
                            >View register</Link
                        >
                    </footer>
                </section>

                <section
                    aria-labelledby="handoffs-heading"
                    class="overflow-hidden rounded-2xl border bg-secondary/75"
                >
                    <header
                        class="flex items-center gap-3 border-b bg-workspace-heading px-5 py-4"
                    >
                        <span
                            class="grid size-8 shrink-0 place-items-center rounded-lg bg-card text-primary"
                            ><ClipboardList class="size-4" aria-hidden="true"
                        /></span>
                        <h2
                            id="handoffs-heading"
                            class="text-base font-semibold"
                        >
                            Waiting on you
                        </h2>
                    </header>
                    <div class="space-y-3 px-4 py-4">
                        <Link
                            v-if="overview.overdue"
                            :href="index({ query: { filter: 'overdue' } })"
                            class="flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-sm font-medium text-amber-950 hover:bg-amber-100 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200"
                        >
                            <Clock3
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {{ overview.overdue }} overdue
                            {{
                                overview.overdue === 1
                                    ? 'document'
                                    : 'documents'
                            }}
                            <ArrowRight
                                class="ml-auto size-4 shrink-0"
                                aria-hidden="true"
                            />
                        </Link>
                        <ul class="space-y-2">
                            <li
                                v-for="assignment in assignments"
                                :key="assignment.label"
                            >
                                <Link
                                    :href="assignment.href"
                                    class="group flex items-center gap-3 rounded-lg border bg-card px-3 py-3 hover:border-primary/40"
                                >
                                    <component
                                        :is="assignment.icon"
                                        class="size-4 shrink-0 text-primary"
                                        aria-hidden="true"
                                    />
                                    <span
                                        class="min-w-0 flex-1 text-sm font-medium"
                                        >{{ assignment.label }}</span
                                    >
                                    <span
                                        class="grid min-w-7 place-items-center rounded-md bg-secondary px-1.5 py-0.5 text-sm font-semibold text-primary tabular-nums"
                                        >{{ assignment.count }}</span
                                    >
                                </Link>
                            </li>
                        </ul>
                        <p
                            v-if="
                                !overview.actionRequired &&
                                !overview.capaAssignments &&
                                !overview.unread
                            "
                            class="flex items-center gap-2 px-1 text-sm text-muted-foreground"
                        >
                            <Check
                                class="size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            You’re caught up on these handoffs.
                        </p>
                    </div>
                </section>
            </div>

            <section aria-labelledby="registers-heading" class="space-y-3">
                <h2
                    id="registers-heading"
                    class="text-lg font-semibold tracking-tight"
                >
                    Workspace registers
                </h2>
                <div class="grid gap-4 lg:grid-cols-2">
                    <section
                        v-for="group in groups"
                        :key="group.label"
                        class="overflow-hidden rounded-xl border bg-card"
                    >
                        <h3
                            class="border-b bg-workspace-heading px-5 py-3 text-xs font-semibold tracking-wider text-primary uppercase"
                        >
                            {{ group.label }}
                        </h3>
                        <ul class="grid grid-cols-1 gap-x-4 p-2 sm:grid-cols-2">
                            <li v-for="item in group.items" :key="item.title">
                                <Link
                                    :href="item.href"
                                    class="group flex items-center gap-2.5 rounded-md px-3 py-2.5 text-sm font-medium hover:bg-muted"
                                >
                                    <component
                                        :is="item.icon"
                                        class="size-4 shrink-0 text-primary"
                                        aria-hidden="true"
                                    /><span class="flex-1">{{
                                        item.title
                                    }}</span>
                                    <ArrowUpRight
                                        class="size-3.5 shrink-0 text-muted-foreground group-hover:text-primary"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>
                </div>
            </section>
        </template>

        <section
            v-else
            class="flex items-start gap-4 rounded-xl border bg-card p-5"
        >
            <LockKeyhole
                class="mt-0.5 size-5 shrink-0 text-primary"
                aria-hidden="true"
            />
            <div>
                <h2 class="font-semibold">Waiting for workspace access</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Ask your PulseIQ administrator to assign your role.
                </p>
            </div>
        </section>
    </div>
</template>
