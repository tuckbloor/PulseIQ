<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { CalendarClock, Plus } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { index, show, store } from '@/routes/audits';
import { formatDate } from '../nonconformances/labels';

type Audit = {
    id: number;
    reference: string;
    title: string;
    auditor_name: string;
    scheduled_on: string;
    checks_count: number;
    answered_count: number;
    closed_at: string | null;
};
defineProps<{
    audits: { data: Audit[]; current_page: number; last_page: number };
    filter: string;
    canSchedule: boolean;
    today: string;
    auditors: { id: number; name: string; email: string }[];
}>();
const scheduling = ref(false);
const filters = {
    open: 'Upcoming and open',
    overdue: 'Overdue',
    closed: 'Closed',
};
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Audits', href: index() },
        ],
    },
});
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-7 sm:px-8">
        <Head title="Audits" />
        <header
            class="flex flex-wrap items-end justify-between gap-4 rounded-2xl p-6 workspace-banner sm:p-8"
        >
            <div>
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    Audits
                </h1>
                <p class="mt-2 text-sm leading-6 text-muted-foreground">
                    Schedule audits, complete checklists, and follow findings
                    into CAPA.
                </p>
            </div>
            <Button
                v-if="canSchedule"
                type="button"
                class="bg-primary text-primary-foreground hover:bg-primary/90"
                :aria-expanded="scheduling"
                @click="scheduling = !scheduling"
            >
                <Plus /> {{ scheduling ? 'Close form' : 'Schedule an audit' }}
            </Button>
        </header>

        <section v-if="scheduling" class="rounded-2xl border bg-card p-5">
            <h2 class="mb-4 text-lg font-semibold">Schedule an audit</h2>
            <Form
                v-bind="store.form()"
                v-slot="{ errors, processing }"
                class="grid gap-4 sm:grid-cols-2"
            >
                <label class="grid gap-2 text-sm font-medium sm:col-span-2"
                    >Audit title
                    <Input
                        name="title"
                        placeholder="Internal process audit"
                        required
                        maxlength="180"
                    /><InputError :message="errors.title" />
                </label>
                <label class="grid min-w-0 gap-2 text-sm font-medium"
                    >Auditor
                    <select
                        name="auditor_id"
                        class="h-9 min-w-0 rounded-md border bg-background px-3"
                        required
                    >
                        <option value="">Select an auditor</option>
                        <option
                            v-for="auditor in auditors"
                            :key="auditor.id"
                            :value="auditor.id"
                        >
                            {{ auditor.name }} ({{ auditor.email }})
                        </option>
                    </select>
                    <InputError :message="errors.auditor_id" />
                </label>
                <label class="grid gap-2 text-sm font-medium"
                    >Scheduled date
                    <Input
                        name="scheduled_on"
                        type="date"
                        :min="today"
                        :default-value="today"
                        required
                    /><InputError :message="errors.scheduled_on" />
                </label>
                <label class="grid gap-2 text-sm font-medium sm:col-span-2"
                    >Scope
                    <textarea
                        name="scope"
                        rows="3"
                        maxlength="3000"
                        required
                        class="rounded-md border bg-background p-3"
                    /><InputError :message="errors.scope" />
                </label>
                <label class="grid gap-2 text-sm font-medium sm:col-span-2"
                    >Checklist
                    <textarea
                        name="checklist"
                        rows="4"
                        maxlength="12000"
                        required
                        class="rounded-md border bg-background p-3"
                        placeholder="Are current work instructions available at each station?"
                    />
                    <span class="text-xs font-normal text-muted-foreground"
                        >Enter one check per line.</span
                    ><InputError :message="errors.checklist" />
                </label>
                <div>
                    <Button type="submit" :disabled="processing"
                        >Schedule audit</Button
                    >
                </div>
            </Form>
        </section>

        <section class="overflow-hidden rounded-2xl border bg-card">
            <nav
                aria-label="Audit filters"
                class="flex flex-wrap gap-1 border-b p-4"
            >
                <Button
                    v-for="(label, value) in filters"
                    :key="value"
                    as-child
                    :variant="filter === value ? 'secondary' : 'ghost'"
                >
                    <Link
                        :href="index({ query: { filter: value } })"
                        :aria-current="filter === value ? 'page' : undefined"
                        >{{ label }}</Link
                    >
                </Button>
            </nav>
            <ul v-if="audits.data.length" class="divide-y">
                <li v-for="audit in audits.data" :key="audit.id">
                    <Link
                        :href="show(audit.id)"
                        class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 hover:bg-muted/50"
                    >
                        <div class="min-w-0">
                            <p class="font-mono text-xs text-muted-foreground">
                                {{ audit.reference }}
                            </p>
                            <p class="font-semibold break-words">
                                {{ audit.title }}
                            </p>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ audit.auditor_name }} ·
                                {{ formatDate(audit.scheduled_on) }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <Badge variant="outline"
                                >{{ audit.answered_count }} /
                                {{ audit.checks_count }} answered</Badge
                            >
                            <Badge v-if="audit.closed_at" variant="secondary"
                                >Closed</Badge
                            >
                            <Badge
                                v-else-if="audit.scheduled_on < today"
                                variant="destructive"
                                >Overdue</Badge
                            >
                        </div>
                    </Link>
                </li>
            </ul>
            <div
                v-else
                class="grid justify-items-center gap-2 p-10 text-center"
            >
                <CalendarClock class="size-6 text-muted-foreground" />
                <p class="font-medium">
                    No {{ filter === 'open' ? 'open' : filter }} audits
                </p>
            </div>
            <nav
                v-if="audits.last_page > 1"
                class="flex justify-end gap-2 border-t p-4"
                aria-label="Audit pages"
            >
                <Button
                    v-if="audits.current_page > 1"
                    as-child
                    variant="outline"
                    ><Link
                        :href="
                            index({
                                query: {
                                    filter,
                                    page: audits.current_page - 1,
                                },
                            })
                        "
                        >Previous</Link
                    ></Button
                >
                <Button
                    v-if="audits.current_page < audits.last_page"
                    as-child
                    variant="outline"
                    ><Link
                        :href="
                            index({
                                query: {
                                    filter,
                                    page: audits.current_page + 1,
                                },
                            })
                        "
                        >Next</Link
                    ></Button
                >
            </nav>
        </section>
    </div>
</template>
