<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, Plus } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PartnerFields from '@/components/PartnerFields.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { feedback, index, logFeedback, show, update } from '@/routes/customers';
import { formatDate } from '../nonconformances/labels';

type Entry = {
    id: number;
    reference: string;
    title: string;
    type: 'complaint' | 'feedback';
    received_on: string;
    due_on: string | null;
    responded_on: string | null;
    closed_at: string | null;
};
const props = defineProps<{
    customer: {
        id: number;
        code: string;
        name: string;
        contact_name: string | null;
        contact_email: string | null;
    };
    entries: { data: Entry[]; current_page: number; last_page: number };
    filter: string;
    today: string;
}>();
const adding = ref(false);
const type = ref('complaint');
const filters = {
    open: 'Open',
    overdue: 'Overdue responses',
    closed: 'Closed',
    all: 'All entries',
};
setLayoutProps({
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Customers', href: index() },
        { title: props.customer.code, href: show(props.customer.id) },
    ],
});
function overdue(entry: Entry) {
    return (
        !entry.closed_at &&
        !entry.responded_on &&
        entry.due_on !== null &&
        entry.due_on < props.today
    );
}
</script>

<template>
    <div class="mx-auto w-full max-w-6xl space-y-5 px-4 py-7 sm:px-8">
        <Head :title="customer.code + ' · ' + customer.name" />
        <header class="rounded-2xl p-6 workspace-banner sm:p-8">
            <Link
                :href="index()"
                class="mb-5 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                ><ArrowLeft class="size-4" /> Customers</Link
            >
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div class="min-w-0">
                    <p class="font-mono text-sm text-muted-foreground">
                        {{ customer.code }}
                    </p>
                    <h1
                        class="mt-2 text-3xl font-semibold tracking-tight break-words sm:text-4xl"
                    >
                        {{ customer.name }}
                    </h1>
                    <p
                        v-if="customer.contact_name || customer.contact_email"
                        class="mt-2 text-sm break-all text-muted-foreground"
                    >
                        {{
                            [customer.contact_name, customer.contact_email]
                                .filter(Boolean)
                                .join(' · ')
                        }}
                    </p>
                </div>
                <Button
                    type="button"
                    class="bg-primary text-primary-foreground hover:bg-primary/90"
                    :aria-expanded="adding"
                    @click="adding = !adding"
                    ><Plus />
                    {{
                        adding ? 'Close form' : 'Log complaint or feedback'
                    }}</Button
                >
            </div>
        </header>

        <section v-if="adding" class="rounded-2xl border bg-card p-5">
            <h2 class="mb-4 text-lg font-semibold">Log customer contact</h2>
            <Form
                v-bind="logFeedback.form(customer.id)"
                v-slot="{ errors, processing }"
                class="grid gap-4 sm:grid-cols-2"
            >
                <label class="grid gap-2 text-sm"
                    >Record type
                    <select
                        v-model="type"
                        name="type"
                        class="h-9 rounded-md border bg-background px-3"
                    >
                        <option value="complaint">Complaint</option>
                        <option value="feedback">Feedback</option></select
                    ><InputError :message="errors.type" />
                </label>
                <label class="grid gap-2 text-sm"
                    >Received on
                    <Input
                        name="received_on"
                        type="date"
                        :max="today"
                        :default-value="today"
                        required
                    /><InputError :message="errors.received_on" />
                </label>
                <label class="grid gap-2 text-sm"
                    >Response due{{ type === 'feedback' ? ' (optional)' : '' }}
                    <Input
                        name="due_on"
                        type="date"
                        :required="type === 'complaint'"
                    /><InputError :message="errors.due_on" />
                </label>
                <label class="grid gap-2 text-sm sm:col-span-2"
                    >Title
                    <Input name="title" maxlength="180" required /><InputError
                        :message="errors.title"
                    />
                </label>
                <label class="grid gap-2 text-sm sm:col-span-2"
                    >What did the customer report?
                    <textarea
                        name="description"
                        rows="4"
                        maxlength="4500"
                        required
                        class="rounded-md border bg-background p-3"
                    /><InputError :message="errors.description" />
                </label>
                <div>
                    <Button type="submit" :disabled="processing"
                        >Save entry</Button
                    >
                </div>
            </Form>
        </section>

        <section class="overflow-hidden rounded-2xl border bg-card">
            <div
                class="flex flex-wrap items-center justify-between gap-2 border-b p-4"
            >
                <h2 class="px-1 text-lg font-semibold">
                    Complaints and feedback
                </h2>
                <nav
                    aria-label="Customer feedback filters"
                    class="flex flex-wrap gap-1"
                >
                    <Button
                        v-for="(label, value) in filters"
                        :key="value"
                        as-child
                        :variant="filter === value ? 'secondary' : 'ghost'"
                    >
                        <Link
                            :href="
                                show(customer.id, { query: { filter: value } })
                            "
                            :aria-current="
                                filter === value ? 'page' : undefined
                            "
                            >{{ label }}</Link
                        >
                    </Button>
                </nav>
            </div>
            <ul v-if="entries.data.length" class="divide-y">
                <li v-for="entry in entries.data" :key="entry.id">
                    <Link
                        :href="feedback([customer.id, entry.id])"
                        class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 hover:bg-muted/50"
                    >
                        <div class="min-w-0">
                            <p class="text-xs text-muted-foreground capitalize">
                                {{ entry.reference }} · {{ entry.type }}
                            </p>
                            <p class="font-semibold break-words">
                                {{ entry.title }}
                            </p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                Received {{ formatDate(entry.received_on)
                                }}<span
                                    v-if="
                                        entry.due_on &&
                                        !entry.responded_on &&
                                        !entry.closed_at
                                    "
                                >
                                    · Response due
                                    {{ formatDate(entry.due_on) }}</span
                                >
                            </p>
                        </div>
                        <Badge
                            :variant="
                                overdue(entry) ? 'destructive' : 'outline'
                            "
                            >{{
                                entry.closed_at
                                    ? 'Closed'
                                    : entry.responded_on
                                      ? 'Responded'
                                      : overdue(entry)
                                        ? 'Response overdue'
                                        : 'Open'
                            }}</Badge
                        >
                    </Link>
                </li>
            </ul>
            <p v-else class="p-9 text-center text-sm text-muted-foreground">
                No entries in this view.
            </p>
            <nav
                v-if="entries.last_page > 1"
                aria-label="Feedback pages"
                class="flex justify-end gap-2 border-t p-4"
            >
                <Button
                    v-if="entries.current_page > 1"
                    as-child
                    variant="outline"
                    ><Link
                        :href="
                            show(customer.id, {
                                query: {
                                    filter,
                                    page: entries.current_page - 1,
                                },
                            })
                        "
                        >Previous</Link
                    ></Button
                >
                <Button
                    v-if="entries.current_page < entries.last_page"
                    as-child
                    variant="outline"
                    ><Link
                        :href="
                            show(customer.id, {
                                query: {
                                    filter,
                                    page: entries.current_page + 1,
                                },
                            })
                        "
                        >Next</Link
                    ></Button
                >
            </nav>
        </section>

        <details class="rounded-2xl border bg-card p-5">
            <summary class="cursor-pointer font-semibold">
                Edit customer details
            </summary>
            <Form
                v-bind="update.form(customer.id)"
                v-slot="{ errors, processing }"
                class="mt-4 space-y-4"
            >
                <PartnerFields
                    name-label="Customer name"
                    :values="customer"
                    :errors="errors"
                /><Button type="submit" :disabled="processing"
                    >Update details</Button
                >
            </Form>
        </details>
    </div>
</template>
