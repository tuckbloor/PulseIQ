<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { GraduationCap, Plus } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { store as storeRevisionTraining } from '@/routes/documents/training';
import { index, show, store } from '@/routes/training';
import { formatDate } from '../nonconformances/labels';
import { trainingStatus } from './status';
import type { TrainingSummary } from './status';

type Member = { id: number; name: string; email: string };
type Revision = {
    id: number;
    number: number;
    document: { code: string; title: string };
};
const props = defineProps<{
    records: {
        data: TrainingSummary[];
        current_page: number;
        last_page: number;
    };
    canAssign: boolean;
    members: Member[];
    revisions: Revision[];
    selectedRevision: number;
    selectedDocument: number | null;
    learner: number;
    filter: string;
    today: string;
}>();
const assigning = ref(
    props.revisions.some((revision) => revision.id === props.selectedRevision),
);
const type = ref('training');
const selectedLearner = ref(props.learner || '');
const filters = {
    all: 'All records',
    mine: 'My records',
    overdue: 'Overdue',
    review: 'Awaiting review',
    renew: 'Needs renewal',
};
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'People and training', href: index() },
        ],
    },
});

function filterPerson() {
    router.get(
        index.url(),
        { filter: props.filter, learner: selectedLearner.value },
        { preserveState: true },
    );
}
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-7 sm:px-8">
        <Head title="People and training" />
        <header
            class="flex flex-wrap items-end justify-between gap-4 rounded-2xl p-6 workspace-banner sm:p-8"
        >
            <div>
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    People and training
                </h1>
                <p class="mt-2 text-sm leading-6 text-muted-foreground">
                    Assign training, verify qualifications, and track overdue
                    work and renewals.
                </p>
            </div>
            <Button
                v-if="canAssign"
                type="button"
                class="bg-primary text-primary-foreground hover:bg-primary/90"
                :aria-expanded="assigning"
                @click="assigning = !assigning"
            >
                <Plus />
                {{
                    assigning
                        ? 'Close form'
                        : 'Assign training or qualification'
                }}
            </Button>
        </header>

        <section v-if="assigning" class="rounded-2xl border bg-card p-5">
            <h2 class="mb-4 text-lg font-semibold">
                Assign training or a qualification
            </h2>
            <Form
                v-bind="
                    selectedDocument
                        ? storeRevisionTraining.form([
                              selectedDocument,
                              selectedRevision,
                          ])
                        : store.form()
                "
                v-slot="{ errors, processing }"
                class="grid gap-4 sm:grid-cols-2"
            >
                <label class="grid min-w-0 gap-2 text-sm font-medium"
                    >Person
                    <select
                        name="learner_id"
                        :value="learner || ''"
                        class="h-9 min-w-0 rounded-md border bg-background px-3"
                        required
                    >
                        <option value="">Select a person</option>
                        <option
                            v-for="member in members"
                            :key="member.id"
                            :value="member.id"
                        >
                            {{ member.name }} ({{ member.email }})
                        </option></select
                    ><InputError :message="errors.learner_id" />
                </label>
                <label
                    v-if="!selectedDocument"
                    class="grid gap-2 text-sm font-medium"
                    >Record type
                    <select
                        v-model="type"
                        name="type"
                        class="h-9 rounded-md border bg-background px-3"
                    >
                        <option value="training">Training</option>
                        <option value="qualification">
                            Qualification
                        </option></select
                    ><InputError :message="errors.type" />
                </label>
                <label class="grid gap-2 text-sm font-medium sm:col-span-2"
                    >Title
                    <Input name="title" required maxlength="180" /><InputError
                        :message="errors.title"
                    />
                </label>
                <label
                    v-if="type === 'training'"
                    class="grid min-w-0 gap-2 text-sm font-medium"
                    >{{
                        selectedDocument
                            ? 'Controlled procedure'
                            : 'Controlled procedure (optional)'
                    }}
                    <select
                        name="document_revision_id"
                        :value="selectedRevision || ''"
                        :disabled="!!selectedDocument"
                        class="h-9 min-w-0 rounded-md border bg-background px-3"
                    >
                        <option value="">General training</option>
                        <option
                            v-for="revision in revisions"
                            :key="revision.id"
                            :value="revision.id"
                        >
                            {{ revision.document.code }} · Rev.
                            {{ revision.number }} ·
                            {{ revision.document.title }}
                        </option></select
                    ><InputError :message="errors.document_revision_id" />
                </label>
                <label class="grid gap-2 text-sm font-medium"
                    >Due date
                    <Input
                        name="due_on"
                        type="date"
                        :min="today"
                        required
                    /><InputError :message="errors.due_on" />
                </label>
                <label class="grid gap-2 text-sm font-medium sm:col-span-2"
                    >Requirements or competency to demonstrate
                    <textarea
                        name="requirements"
                        rows="3"
                        maxlength="5000"
                        required
                        class="rounded-md border bg-background p-3"
                    /><InputError :message="errors.requirements" />
                </label>
                <div class="sm:col-span-2">
                    <InputError :message="errors.revision" /><InputError
                        :message="errors.recipient_ids"
                    /><Button type="submit" :disabled="processing"
                        >Assign record</Button
                    >
                </div>
            </Form>
        </section>

        <section class="overflow-hidden rounded-2xl border bg-card">
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b p-4"
            >
                <nav aria-label="Training filters" class="flex flex-wrap gap-1">
                    <Button
                        v-for="(label, value) in filters"
                        :key="value"
                        as-child
                        :variant="filter === value ? 'secondary' : 'ghost'"
                    >
                        <Link
                            :href="
                                index({
                                    query: {
                                        filter: value,
                                        learner:
                                            value === 'mine'
                                                ? undefined
                                                : learner || undefined,
                                    },
                                })
                            "
                            :aria-current="
                                filter === value ? 'page' : undefined
                            "
                            >{{ label }}</Link
                        >
                    </Button>
                </nav>
                <form
                    v-if="canAssign && filter !== 'mine'"
                    class="flex flex-wrap gap-2"
                    @submit.prevent="filterPerson"
                >
                    <select
                        v-model="selectedLearner"
                        aria-label="Filter by person"
                        class="h-9 max-w-52 rounded-md border bg-background px-3 text-sm"
                    >
                        <option value="">Everyone</option>
                        <option
                            v-for="member in members"
                            :key="member.id"
                            :value="member.id"
                        >
                            {{ member.name }}
                        </option>
                    </select>
                    <Button type="submit" variant="outline">Filter</Button>
                </form>
            </div>
            <ul v-if="records.data.length" class="divide-y">
                <li v-for="record in records.data" :key="record.id">
                    <Link
                        :href="show(record.id)"
                        class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 hover:bg-muted/50"
                    >
                        <div class="min-w-0">
                            <p class="text-xs text-muted-foreground capitalize">
                                {{ record.type }} · {{ record.learner_name }}
                            </p>
                            <p class="font-semibold break-words">
                                {{ record.title }}
                            </p>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{
                                    record.expires_on
                                        ? 'Expires ' +
                                          formatDate(record.expires_on)
                                        : 'Due ' + formatDate(record.due_on)
                                }}
                            </p>
                        </div>
                        <Badge
                            :variant="
                                ['Overdue', 'Expired'].includes(
                                    trainingStatus(record, today),
                                )
                                    ? 'destructive'
                                    : 'outline'
                            "
                            >{{ trainingStatus(record, today) }}</Badge
                        >
                    </Link>
                </li>
            </ul>
            <div
                v-else
                class="grid justify-items-center gap-2 p-10 text-center"
            >
                <GraduationCap class="size-6 text-muted-foreground" />
                <p class="font-medium">
                    No training or qualifications in this view
                </p>
            </div>
            <nav
                v-if="records.last_page > 1"
                aria-label="Training pages"
                class="flex justify-end gap-2 border-t p-4"
            >
                <Button
                    v-if="records.current_page > 1"
                    as-child
                    variant="outline"
                    ><Link
                        :href="
                            index({
                                query: {
                                    filter,
                                    learner: learner || undefined,
                                    page: records.current_page - 1,
                                },
                            })
                        "
                        >Previous</Link
                    ></Button
                >
                <Button
                    v-if="records.current_page < records.last_page"
                    as-child
                    variant="outline"
                    ><Link
                        :href="
                            index({
                                query: {
                                    filter,
                                    learner: learner || undefined,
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
