<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { Bell, FileText, Plus, Search } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { bulk, inbox, index, show, store } from '@/routes/documents';

type Revision = { number: number; status: string };
type Document = {
    id: number;
    code: string;
    title: string;
    latest_revision: Revision | null;
    current_revision: Revision | null;
    has_acknowledgment_due: boolean;
};

const props = defineProps<{
    documents: {
        data: Document[];
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: { search: string; filter: string };
    canCreate: boolean;
    unreadCount: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Document control', href: index() },
        ],
    },
});

const search = ref(props.filters.search);
const creating = ref(false);
const tabs = [
    { key: 'all', label: 'All documents' },
    { key: 'mine', label: 'My tasks' },
    { key: 'overdue', label: 'Overdue for me' },
];

function searchDocuments() {
    router.get(
        index.url(),
        { search: search.value, filter: props.filters.filter },
        { preserveState: true },
    );
}
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-7 px-4 py-8 sm:px-8">
        <Head title="Document control" />

        <header
            class="flex flex-wrap items-end justify-between gap-5 rounded-xl border bg-card p-5 sm:p-6"
        >
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">
                    Document control
                </h1>
                <p class="mt-2 text-sm text-muted-foreground">
                    Manage revisions, approvals and controlled distribution.
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button as-child variant="outline">
                    <Link :href="inbox()"
                        ><Bell /> Inbox
                        <span v-if="unreadCount"
                            >({{ unreadCount }})</span
                        ></Link
                    >
                </Button>
                <Button v-if="canCreate" as-child variant="outline"
                    ><Link :href="bulk()">Bulk upload</Link></Button
                >
                <Button
                    v-if="canCreate"
                    type="button"
                    :aria-expanded="creating"
                    @click="creating = !creating"
                >
                    <Plus /> {{ creating ? 'Close form' : 'New document' }}
                </Button>
            </div>
        </header>

        <section v-if="creating" class="rounded-xl border bg-card p-5">
            <h2 class="mb-4 text-lg font-semibold">
                Create a controlled document
            </h2>
            <Form
                v-bind="store.form()"
                v-slot="{ errors, processing }"
                class="grid gap-4 sm:grid-cols-2"
            >
                <label class="grid gap-2 text-sm font-medium"
                    >Document code
                    <Input
                        name="code"
                        placeholder="SOP-001"
                        maxlength="40"
                        required
                    />
                    <InputError :message="errors.code" />
                </label>
                <label class="grid gap-2 text-sm font-medium"
                    >Title
                    <Input name="title" maxlength="200" required />
                    <InputError :message="errors.title" />
                </label>
                <label class="grid gap-2 text-sm font-medium sm:col-span-2"
                    >Revision summary
                    <textarea
                        name="summary"
                        maxlength="2000"
                        required
                        rows="3"
                        class="rounded-md border bg-background p-3"
                    />
                    <InputError :message="errors.summary" />
                </label>
                <label class="grid gap-2 text-sm font-medium sm:col-span-2"
                    >Revision file
                    <Input
                        name="file"
                        type="file"
                        accept=".pdf,.docx,.xlsx,.pptx,.csv,.txt"
                        required
                    />
                    <span class="text-xs font-normal text-muted-foreground"
                        >PDF, Word, Excel, PowerPoint, CSV or TXT, up to 2
                        MB.</span
                    >
                    <InputError :message="errors.file" />
                </label>
                <div>
                    <Button type="submit" :disabled="processing"
                        >Create draft</Button
                    >
                </div>
            </Form>
        </section>

        <section class="overflow-hidden rounded-xl border bg-card">
            <div
                class="flex flex-wrap items-center justify-between gap-4 border-b p-4"
            >
                <nav aria-label="Document filters" class="flex flex-wrap gap-1">
                    <Button
                        v-for="tab in tabs"
                        :key="tab.key"
                        as-child
                        :variant="
                            filters.filter === tab.key ? 'secondary' : 'ghost'
                        "
                    >
                        <Link
                            :href="
                                index({
                                    query: {
                                        filter: tab.key,
                                        search: filters.search,
                                    },
                                })
                            "
                            :aria-current="
                                filters.filter === tab.key ? 'page' : undefined
                            "
                            >{{ tab.label }}</Link
                        >
                    </Button>
                </nav>
                <form
                    class="flex w-full gap-2 sm:w-auto"
                    @submit.prevent="searchDocuments"
                >
                    <Input
                        v-model="search"
                        type="search"
                        aria-label="Find by code or title"
                        placeholder="Find by code or title"
                        maxlength="100"
                    />
                    <Button
                        variant="outline"
                        size="icon"
                        type="submit"
                        aria-label="Search"
                        ><Search
                    /></Button>
                </form>
            </div>

            <div v-if="documents.data.length" class="overflow-x-auto">
                <table class="w-full text-left text-sm whitespace-nowrap">
                    <thead class="bg-muted/50 text-xs text-muted-foreground">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">
                                Document
                            </th>
                            <th scope="col" class="px-5 py-3 font-medium">
                                Current revision
                            </th>
                            <th scope="col" class="px-5 py-3 font-medium">
                                Workflow
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="document in documents.data"
                            :key="document.id"
                            class="hover:bg-muted/30"
                        >
                            <td class="px-5 py-4">
                                <Link
                                    :href="show(document.id)"
                                    class="group flex items-center gap-3 font-medium"
                                >
                                    <FileText
                                        class="size-4 shrink-0 text-muted-foreground"
                                    />
                                    <span>
                                        <span
                                            class="block font-mono text-xs text-muted-foreground"
                                            >{{ document.code }}</span
                                        >
                                        <span class="group-hover:underline">{{
                                            document.title
                                        }}</span>
                                    </span>
                                </Link>
                            </td>
                            <td class="px-5 py-4">
                                {{
                                    document.current_revision
                                        ? 'Rev. ' +
                                          document.current_revision.number
                                        : '—'
                                }}
                            </td>
                            <td class="space-y-1 px-5 py-4">
                                <Badge
                                    v-if="document.latest_revision"
                                    variant="outline"
                                    class="capitalize"
                                    >{{
                                        document.latest_revision.status.replaceAll(
                                            '_',
                                            ' ',
                                        )
                                    }}</Badge
                                >
                                <p
                                    v-if="document.has_acknowledgment_due"
                                    class="text-xs text-muted-foreground"
                                >
                                    Acknowledgment due
                                </p>
                                <p
                                    v-else-if="!document.latest_revision"
                                    class="text-xs text-muted-foreground"
                                >
                                    —
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-else
                class="grid justify-items-center gap-2 p-12 text-center"
            >
                <FileText class="mb-2 size-7 text-muted-foreground" />
                <p class="font-medium">
                    {{
                        filters.search
                            ? 'No matching documents'
                            : filters.filter === 'all'
                              ? 'No documents available'
                              : 'No tasks in this view'
                    }}
                </p>
                <p
                    v-if="
                        canCreate && !filters.search && filters.filter === 'all'
                    "
                    class="text-sm text-muted-foreground"
                >
                    Create a draft to start a review.
                </p>
            </div>
            <footer
                v-if="documents.last_page > 1"
                class="flex flex-wrap items-center justify-between gap-2 border-t p-4 text-sm"
            >
                <span
                    >Page {{ documents.current_page }} of
                    {{ documents.last_page }}</span
                >
                <div class="flex gap-2">
                    <Button
                        v-if="documents.current_page > 1"
                        as-child
                        variant="outline"
                        ><Link
                            :href="
                                index({
                                    query: {
                                        ...filters,
                                        page: documents.current_page - 1,
                                    },
                                })
                            "
                            >Previous</Link
                        ></Button
                    >
                    <Button
                        v-if="documents.current_page < documents.last_page"
                        as-child
                        variant="outline"
                        ><Link
                            :href="
                                index({
                                    query: {
                                        ...filters,
                                        page: documents.current_page + 1,
                                    },
                                })
                            "
                            >Next</Link
                        ></Button
                    >
                </div>
            </footer>
        </section>
    </div>
</template>
