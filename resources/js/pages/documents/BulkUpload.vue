<script setup lang="ts">
import { Head, Link, useHttp, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { bulk, bulkStore, index, show } from '@/routes/documents';
import { edit as aiSettings } from '@/routes/quality-ai';

type Upload = {
    file: File;
    code: string;
    title: string;
    id?: number;
    error?: string;
};
defineProps<{ ready: boolean }>();
const page = usePage();
const uploads = ref<Upload[]>([]);
const running = ref(false);
const notice = ref('');
const form = useHttp<
    { file: File | null; code: string; title: string; summary: string },
    { id: number }
>({
    file: null,
    code: '',
    title: '',
    summary: '',
});

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Document control', href: index() },
            { title: 'Bulk upload', href: bulk() },
        ],
    },
});

function selectFiles(event: Event) {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    const available = 50 - uploads.value.length;
    notice.value =
        files.length > available
            ? 'Up to 50 files can be staged at a time.'
            : '';

    for (const file of files.slice(0, available)) {
        const name = file.name.replace(/\.[^.]+$/, '');
        uploads.value.push({
            file,
            title: name.slice(0, 200),
            code: name
                .toUpperCase()
                .replace(/[^A-Z0-9]+/g, '-')
                .slice(0, 40)
                .replace(/^-|-$/g, ''),
        });
    }
    input.value = '';
}

async function upload() {
    running.value = true;
    try {
        for (const row of uploads.value) {
            if (row.id) continue;

            row.error = undefined;
            form.clearErrors();
            form.file = row.file;
            form.code = row.code;
            form.title = row.title;
            form.summary = 'Initial revision from bulk upload.';

            try {
                const response = await form.submit(bulkStore(), {
                    headers: { Accept: 'application/json' },
                    onHttpException: (response) => {
                        row.error =
                            response.status === 429
                                ? 'Upload limit reached. Try again shortly.'
                                : 'Upload failed. Try again.';
                        return false;
                    },
                });
                if (response?.id) {
                    row.id = response.id;
                } else {
                    row.error =
                        form.errors.file ||
                        form.errors.code ||
                        form.errors.title ||
                        'Upload failed. Try again.';
                }
            } catch {
                row.error ??=
                    form.errors.file ||
                    form.errors.code ||
                    form.errors.title ||
                    'Upload failed. Try again.';
            }
        }
    } finally {
        running.value = false;
    }
}
</script>

<template>
    <div class="mx-auto w-full max-w-5xl space-y-5 px-4 py-7 sm:px-8">
        <Head title="Bulk upload" />
        <header class="rounded-2xl p-6 workspace-banner sm:p-8">
            <h1 class="text-3xl font-semibold tracking-tight">
                Bulk upload documents
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                Files become individual drafts. When a revision is approved and
                published, PulseIQ queues it for vector indexing.
            </p>
        </header>
        <p
            v-if="!ready"
            class="rounded-xl border bg-card p-5 text-sm text-muted-foreground"
        >
            Choose an embedding model before bulk uploading.
            <Link
                v-if="page.props.auth.user.quality_role === 'manager'"
                :href="aiSettings()"
                class="font-medium text-primary hover:underline"
                >Open AI settings</Link
            >
        </p>
        <form v-else class="space-y-4" @submit.prevent="upload">
            <label
                class="grid gap-2 rounded-xl border bg-card p-5 text-sm font-medium"
            >
                Choose files
                <Input
                    type="file"
                    accept=".pdf,.docx,.xlsx,.pptx,.csv,.txt"
                    multiple
                    :disabled="running || uploads.length >= 50"
                    @change="selectFiles"
                />
                <span class="text-xs font-normal text-muted-foreground"
                    >PDF, Word, Excel, PowerPoint, CSV or TXT, up to 2 MB each.
                    PDFs require the server’s text extractor.</span
                >
                <span v-if="notice" role="status">{{ notice }}</span>
            </label>

            <ul
                v-if="uploads.length"
                class="divide-y rounded-xl border bg-card"
            >
                <li
                    v-for="(row, position) in uploads"
                    :key="position"
                    class="space-y-3 p-4"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <p class="text-sm font-semibold break-all">
                            {{ row.file.name }}
                        </p>
                        <Link
                            v-if="row.id"
                            :href="show(row.id)"
                            class="text-sm font-medium text-primary hover:underline"
                            >Open draft</Link
                        >
                        <Button
                            v-else
                            type="button"
                            variant="ghost"
                            size="sm"
                            :disabled="running"
                            @click="uploads.splice(position, 1)"
                            >Remove</Button
                        >
                    </div>
                    <div
                        v-if="!row.id"
                        class="grid gap-3 sm:grid-cols-[1fr_2fr]"
                    >
                        <label class="grid gap-1 text-sm"
                            >Document code<Input
                                v-model="row.code"
                                maxlength="40"
                                required
                                :disabled="running"
                        /></label>
                        <label class="grid gap-1 text-sm"
                            >Title<Input
                                v-model="row.title"
                                maxlength="200"
                                required
                                :disabled="running"
                        /></label>
                    </div>
                    <p
                        v-if="row.error"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ row.error }}
                    </p>
                </li>
            </ul>
            <Button
                type="submit"
                :disabled="running || !uploads.some((row) => !row.id)"
                >{{
                    running ? 'Uploading documents…' : 'Create drafts'
                }}</Button
            >
            <p
                v-if="uploads.some((row) => row.id)"
                role="status"
                class="text-sm text-muted-foreground"
            >
                {{ uploads.filter((row) => row.id).length }} of
                {{ uploads.length }} drafts created.
            </p>
        </form>
    </div>
</template>
