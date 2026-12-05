<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { ClipboardList, Plus, Search } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { index, show, store } from '@/routes/nonconformances';
import { formatDate, stages } from './labels';
import type { Stage } from './labels';

type Record = {
    id: number;
    reference: string;
    title: string;
    severity: string;
    status: Stage;
    occurred_on: string;
};
const props = defineProps<{
    records: { data: Record[]; current_page: number; last_page: number };
    filters: { search: string; filter: string; status: string };
    today: string;
}>();

const reporting = ref(false);
const search = ref(props.filters.search);
const status = ref(props.filters.status);
const tabs = [
    { value: 'all', label: 'All records' },
    { value: 'mine', label: 'My actions' },
    { value: 'overdue', label: 'Overdue for me' },
];

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Non-conformances', href: index() },
        ],
    },
});

function applyFilters() {
    router.get(
        index.url(),
        {
            search: search.value,
            filter: props.filters.filter,
            status: status.value,
        },
        { preserveState: true },
    );
}
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-7 sm:px-8">
        <Head title="Non-conformances" />
        <header
            class="flex flex-wrap items-end justify-between gap-4 rounded-2xl p-6 workspace-banner sm:p-8"
        >
            <div>
                <p class="mb-2 text-sm font-medium text-muted-foreground">
                    Corrective and preventive action
                </p>
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    Non-conformances
                </h1>
                <p class="mt-2 text-sm leading-6 text-muted-foreground">
                    Report an issue, track the investigation, and confirm the
                    actions worked.
                </p>
            </div>
            <Button
                type="button"
                class="bg-primary text-primary-foreground hover:bg-primary/90"
                :aria-expanded="reporting"
                @click="reporting = !reporting"
            >
                <Plus /> {{ reporting ? 'Close form' : 'Report an issue' }}
            </Button>
        </header>

        <section v-if="reporting" class="rounded-2xl border bg-card p-5">
            <h2 class="mb-4 text-lg font-semibold">Report a non-conformance</h2>
            <Form
                v-bind="store.form()"
                v-slot="{ errors, processing }"
                class="grid gap-4 sm:grid-cols-2"
            >
                <label class="grid gap-2 text-sm font-medium sm:col-span-2"
                    >Title
                    <Input
                        name="title"
                        required
                        maxlength="180"
                        placeholder="What went wrong?"
                    />
                    <InputError :message="errors.title" />
                </label>
                <label class="grid gap-2 text-sm font-medium"
                    >Date observed
                    <Input
                        name="occurred_on"
                        type="date"
                        :max="today"
                        :default-value="today"
                        required
                    />
                    <InputError :message="errors.occurred_on" />
                </label>
                <label class="grid gap-2 text-sm font-medium"
                    >Severity
                    <select
                        name="severity"
                        class="h-9 rounded-md border bg-background px-3"
                        required
                    >
                        <option value="">Select severity</option>
                        <option value="minor">Minor</option>
                        <option value="major">Major</option>
                        <option value="critical">Critical</option>
                    </select>
                    <InputError :message="errors.severity" />
                </label>
                <label class="grid gap-2 text-sm font-medium sm:col-span-2"
                    >What happened?
                    <textarea
                        name="description"
                        required
                        maxlength="5000"
                        rows="4"
                        class="rounded-md border bg-background p-3"
                    />
                    <InputError :message="errors.description" />
                </label>
                <div>
                    <Button type="submit" :disabled="processing"
                        >Submit report</Button
                    >
                </div>
            </Form>
        </section>

        <section class="overflow-hidden rounded-2xl border bg-card">
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b p-4"
            >
                <nav
                    aria-label="Non-conformance filters"
                    class="flex flex-wrap gap-1"
                >
                    <Button
                        v-for="tab in tabs"
                        :key="tab.value"
                        as-child
                        :variant="
                            filters.filter === tab.value ? 'secondary' : 'ghost'
                        "
                    >
                        <Link
                            :href="
                                index({
                                    query: { ...filters, filter: tab.value },
                                })
                            "
                            :aria-current="
                                filters.filter === tab.value
                                    ? 'page'
                                    : undefined
                            "
                            >{{ tab.label }}</Link
                        >
                    </Button>
                </nav>
                <form
                    class="flex flex-wrap gap-2"
                    @submit.prevent="applyFilters"
                >
                    <Input
                        v-model="search"
                        type="search"
                        aria-label="Search by title or reference"
                        placeholder="Find an NCR"
                        maxlength="100"
                        class="w-48"
                    />
                    <select
                        v-model="status"
                        aria-label="Filter by stage"
                        class="h-9 rounded-md border bg-background px-3 text-sm"
                    >
                        <option value="">All stages</option>
                        <option
                            v-for="(label, value) in stages"
                            :key="value"
                            :value="value"
                        >
                            {{ label }}
                        </option>
                    </select>
                    <Button
                        type="submit"
                        variant="outline"
                        size="icon"
                        aria-label="Apply filters"
                        ><Search
                    /></Button>
                </form>
            </div>

            <div v-if="records.data.length" class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/55 text-muted-foreground">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">
                                Record
                            </th>
                            <th scope="col" class="px-5 py-3 font-medium">
                                Stage
                            </th>
                            <th scope="col" class="px-5 py-3 font-medium">
                                Severity
                            </th>
                            <th scope="col" class="px-5 py-3 font-medium">
                                Observed
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="record in records.data"
                            :key="record.id"
                            class="hover:bg-muted/30"
                        >
                            <td class="px-5 py-4">
                                <Link
                                    :href="show(record.id)"
                                    class="font-semibold hover:underline"
                                    ><span
                                        class="block font-mono text-xs font-normal text-muted-foreground"
                                        >{{ record.reference }}</span
                                    >{{ record.title }}</Link
                                >
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <Badge variant="outline">{{
                                    stages[record.status]
                                }}</Badge>
                            </td>
                            <td
                                class="px-5 py-4 capitalize"
                                :class="{
                                    'font-semibold text-destructive':
                                        record.severity === 'critical',
                                }"
                            >
                                {{ record.severity }}
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                {{ formatDate(record.occurred_on) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-else
                class="grid justify-items-center gap-2 p-10 text-center"
            >
                <ClipboardList class="mb-1 size-6 text-muted-foreground" />
                <p class="font-medium">
                    {{
                        filters.filter === 'all'
                            ? 'No matching records'
                            : 'No assignments in this view'
                    }}
                </p>
                <p
                    v-if="
                        filters.filter === 'all' &&
                        !filters.search &&
                        !filters.status
                    "
                    class="text-sm text-muted-foreground"
                >
                    Report an issue to start an investigation.
                </p>
            </div>
            <nav
                v-if="records.last_page > 1"
                class="flex justify-end gap-2 border-t p-4"
                aria-label="Record pages"
            >
                <Button
                    v-if="records.current_page > 1"
                    variant="outline"
                    as-child
                    ><Link
                        :href="
                            index({
                                query: {
                                    ...filters,
                                    page: records.current_page - 1,
                                },
                            })
                        "
                        >Previous</Link
                    ></Button
                >
                <Button
                    v-if="records.current_page < records.last_page"
                    variant="outline"
                    as-child
                    ><Link
                        :href="
                            index({
                                query: {
                                    ...filters,
                                    page: records.current_page + 1,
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
