<script setup lang="ts">
import { Head, useHttp } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { index, preview } from '@/routes/document-migration';

type Report = {
    total: number;
    ready: number;
    blocked: number;
    unused_files: string[];
    rows: {
        record: number;
        code: string;
        title: string;
        revision: string;
        status: string;
        filename: string;
        issues: string[];
        warnings: string[];
    }[];
};

const form = useHttp<{ register: File | null; files: File[] }, Report>({
    register: null,
    files: [],
});
const report = ref<Report | null>(null);
const error = ref('');

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Migration preview', href: index() },
        ],
    },
});

function fileList(event: Event) {
    return Array.from((event.target as HTMLInputElement).files ?? []);
}

async function submit() {
    error.value = '';
    report.value = null;
    try {
        report.value =
            (await form.submit(preview(), {
                onHttpException: (response) => {
                    error.value =
                        response.status === 413
                            ? 'This upload exceeds the server limit.'
                            : 'The preview could not be completed. Try again.';
                },
            })) ?? null;
    } catch {
        error.value ||= 'The preview could not be completed. Try again.';
    }
}

function saveFile(filename: string, mime: string, contents: string) {
    const url = URL.createObjectURL(new Blob([contents], { type: mime }));
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function downloadTemplate() {
    saveFile(
        'pulseiq-document-register.csv',
        'text/csv;charset=utf-8',
        'code,title,revision,status,filename\r\nSOP-001,Example procedure,1,published,example.docx\r\n',
    );
}

function downloadReport() {
    if (report.value) {
        saveFile(
            'pulseiq-migration-preview.json',
            'application/json',
            JSON.stringify(report.value, null, 2),
        );
    }
}
</script>

<template>
    <div class="mx-auto w-full max-w-6xl space-y-5 px-4 py-7 sm:px-8">
        <Head title="Migration preview" />
        <header
            class="flex flex-wrap items-end justify-between gap-4 rounded-2xl p-6 workspace-banner sm:p-8"
        >
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">
                    Document migration preview
                </h1>
                <p class="mt-2 text-sm text-muted-foreground">
                    Check an exported register and its original files before
                    importing any records.
                </p>
            </div>
            <Button type="button" variant="outline" @click="downloadTemplate"
                ><Download /> CSV template</Button
            >
        </header>
        <section
            class="space-y-4 rounded-xl border bg-card p-5"
            aria-labelledby="migration-instructions"
        >
            <h2 id="migration-instructions" class="text-lg font-semibold">
                How to run a migration preview
            </h2>
            <p class="text-sm text-muted-foreground">
                This is a dry run. PulseIQ checks the register and files and
                leaves your live records untouched.
            </p>
            <ol class="list-decimal space-y-4 pl-5 text-sm leading-relaxed">
                <li>
                    <strong>Prepare your register.</strong> Click
                    <strong>CSV template</strong> above, open it in Excel, and
                    replace the example row with your own data. If you have a
                    Q-Pulse export, copy the relevant values into the template.
                    Keep the column headings and save the file as
                    <strong>CSV UTF-8</strong>. Use one row per revision.
                    <dl
                        class="mt-2 grid gap-x-3 gap-y-1 text-muted-foreground sm:grid-cols-[max-content_1fr]"
                    >
                        <dt class="font-mono font-medium text-foreground">
                            code
                        </dt>
                        <dd>
                            The document reference. Use the same code for each
                            revision of that document.
                        </dd>
                        <dt class="font-mono font-medium text-foreground">
                            title
                        </dt>
                        <dd>The document title.</dd>
                        <dt class="font-mono font-medium text-foreground">
                            revision
                        </dt>
                        <dd>A positive whole number, such as 1 or 2.</dd>
                        <dt class="font-mono font-medium text-foreground">
                            status
                        </dt>
                        <dd>
                            <code>draft</code>, <code>published</code>, or
                            <code>superseded</code>. Use at most one published
                            revision per document.
                        </dd>
                        <dt class="font-mono font-medium text-foreground">
                            filename
                        </dt>
                        <dd>
                            The exact original filename, including its
                            extension. Leave out the folder path.
                        </dd>
                    </dl>
                </li>
                <li>
                    <strong>Select the register and original files.</strong>
                    Upload the CSV below, then select the matching originals.
                    The register can hold up to 250 rows and must be 256 KB or
                    smaller. For a file-matching check, work in batches of up to
                    8 originals, with a 2 MB limit per file and 6 MB total.
                    Supported originals are PDF, Word, Excel, PowerPoint, CSV
                    and TXT.
                </li>
                <li>
                    <strong>Run the preview.</strong> Look for missing files,
                    duplicate revisions, publication conflicts, and document
                    codes already in PulseIQ. For published rows, PulseIQ also
                    checks whether it can extract searchable text. Verify the
                    original approval evidence separately.
                </li>
                <li>
                    <strong>Fix issues and run it again.</strong> Edit the CSV
                    or include the missing originals, then upload the revised
                    batch. Click <strong>Download report</strong> to keep a copy
                    of the results.
                </li>
            </ol>
            <p class="rounded-lg bg-muted/50 px-4 py-3 text-sm">
                <strong>Try one document first.</strong> Use a TXT or Word file
                and a new document code. The existing
                <code>CAL-SOP-014</code> code will be flagged as a conflict.
            </p>
        </section>
        <form
            class="space-y-4 rounded-xl border bg-card p-5"
            @submit.prevent="submit"
        >
            <label class="grid gap-1.5 text-sm font-medium">
                Document register CSV
                <Input
                    type="file"
                    accept=".csv"
                    required
                    :disabled="form.processing"
                    @change="form.register = fileList($event)[0] ?? null"
                />
                <InputError :message="form.errors.register" />
            </label>
            <label class="grid gap-1.5 text-sm font-medium">
                Original files
                <Input
                    type="file"
                    accept=".pdf,.docx,.xlsx,.pptx,.csv,.txt"
                    multiple
                    :disabled="form.processing"
                    @change="form.files = fileList($event)"
                />
                <span class="text-xs font-normal text-muted-foreground"
                    >Optional. Include up to 8 files and 6 MB total to check
                    that originals match the register.</span
                >
                <InputError
                    v-for="(message, key) in form.errors"
                    v-show="key.startsWith('files')"
                    :key="key"
                    :message="message"
                />
            </label>
            <Button
                type="submit"
                :disabled="!form.register || form.processing"
                >{{ form.processing ? 'Checking…' : 'Run preview' }}</Button
            >
            <p v-if="error" role="alert" class="text-sm text-destructive">
                {{ error }}
            </p>
        </form>
        <section
            v-if="report"
            class="overflow-hidden rounded-xl border bg-card"
            aria-labelledby="preview-results"
        >
            <header
                class="flex flex-wrap items-center justify-between gap-3 border-b bg-workspace-heading px-5 py-4"
            >
                <div>
                    <h2 id="preview-results" class="font-semibold">
                        Preview results
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ report.total }} revisions · {{ report.ready }} ready
                        for review · {{ report.blocked }} with issues
                    </p>
                </div>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    @click="downloadReport"
                    ><Download /> Download report</Button
                >
            </header>
            <ul class="divide-y">
                <li
                    v-for="row in report.rows"
                    :key="row.record"
                    class="space-y-2 px-5 py-4"
                >
                    <p class="text-sm font-semibold">
                        {{ row.code || 'Missing code' }} · Revision
                        {{ row.revision || '—' }} · {{ row.title }}
                    </p>
                    <p class="text-xs break-all text-muted-foreground">
                        CSV record {{ row.record }} · {{ row.status }} ·
                        {{ row.filename }}
                    </p>
                    <ul
                        v-if="row.issues.length"
                        class="list-disc space-y-1 pl-5 text-sm text-destructive"
                    >
                        <li v-for="issue in row.issues" :key="issue">
                            {{ issue }}
                        </li>
                    </ul>
                    <p
                        v-for="warning in row.warnings"
                        :key="warning"
                        class="text-sm text-muted-foreground"
                    >
                        {{ warning }}
                    </p>
                </li>
            </ul>
            <p
                v-if="report.unused_files.length"
                class="border-t px-5 py-4 text-sm text-muted-foreground"
            >
                Files with no matching record ·
                {{ report.unused_files.join(', ') }}
            </p>
        </section>
    </div>
</template>
