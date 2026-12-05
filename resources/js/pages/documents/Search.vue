<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { Download, Search } from '@lucide/vue';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import {
    download,
    index as documents,
    reindex,
    search,
} from '@/routes/documents';
import { edit as aiSettings } from '@/routes/quality-ai';

const props = defineProps<{
    question: string;
    enabled: boolean;
    results: {
        document_id: number;
        revision_id: number;
        number: number;
        position: number;
        code: string;
        title: string;
        content: string;
    }[];
    error: string | null;
    index: {
        total: number;
        ready: number;
        failed: number;
        examples: { code: string; message: string }[];
        engine: string;
    } | null;
}>();
const page = usePage();
const question = ref(props.question);
const searching = ref(false);
watch(
    () => props.question,
    (value) => {
        question.value = value;
    },
);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Documents', href: documents() },
            { title: 'Document search', href: search() },
        ],
    },
});

function passageBlocks(content: string) {
    return content.split(/\n\s*\n/).map((block) => {
        const lines = block.split('\n').map((line) => line.trim());
        const bullets = lines.map((line) => line.match(/^[-*•]\s+(.+)$/)?.[1]);
        if (bullets.every((item) => item !== undefined)) {
            return { text: '', heading: '', bullets };
        }

        const first = lines[0];
        const heading =
            lines.length > 1 && /^[\p{L}][\p{L}\p{N} &/-]{1,44}$/u.test(first)
                ? first
                : '';
        return {
            text: heading ? lines.slice(1).join('\n') : block,
            heading,
            bullets: null,
        };
    });
}

function submit() {
    router.get(
        search.url(),
        { q: question.value.trim() },
        {
            preserveState: true,
            onStart: () => (searching.value = true),
            onFinish: () => (searching.value = false),
        },
    );
}
</script>

<template>
    <div class="mx-auto w-full max-w-5xl space-y-5 px-4 py-7 sm:px-8">
        <Head title="Document search" />
        <header class="rounded-2xl p-6 workspace-banner sm:p-8">
            <h1 class="text-3xl font-semibold tracking-tight">
                Document search
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                Find relevant passages in approved documents you can access.
            </p>
        </header>

        <form
            v-if="enabled"
            class="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-5"
            @submit.prevent="submit"
        >
            <label class="grid min-w-48 flex-1 gap-1.5 text-sm font-medium">
                Search term or question
                <Input
                    v-model="question"
                    placeholder="What do I do if calibration fails?"
                    minlength="2"
                    maxlength="240"
                    required
                />
            </label>
            <Button
                type="submit"
                :disabled="searching || question.trim().length < 2"
                ><Search /> {{ searching ? 'Searching…' : 'Search' }}</Button
            >
            <InputError class="basis-full" :message="page.props.errors.q" />
        </form>
        <p
            v-else
            class="rounded-xl border bg-card p-5 text-sm text-muted-foreground"
        >
            Document search needs an embedding model.
            <Link
                v-if="index"
                :href="aiSettings()"
                class="font-medium text-primary hover:underline"
                >Open AI settings</Link
            >
        </p>
        <p
            v-if="error"
            role="alert"
            class="rounded-xl border bg-card p-5 text-sm text-destructive"
        >
            {{ error }}
        </p>
        <p
            v-else-if="props.question && enabled && results.length === 0"
            class="rounded-xl border bg-card p-5 text-sm text-muted-foreground"
        >
            No indexed passages are available for this search.
        </p>

        <ol v-if="results.length" class="space-y-3">
            <li
                v-for="result in results"
                :key="result.revision_id + '-' + result.position"
                class="overflow-hidden rounded-xl border bg-card"
            >
                <header
                    class="flex flex-wrap items-center justify-between gap-3 border-b bg-workspace-heading px-5 py-4"
                >
                    <div class="min-w-0">
                        <h2 class="font-semibold break-words">
                            {{ result.title }}
                        </h2>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ result.code }} · Revision {{ result.number }} ·
                            Passage {{ result.position }}
                        </p>
                    </div>
                    <Button as-child variant="outline" size="sm">
                        <a
                            :href="
                                download.url([
                                    result.document_id,
                                    result.revision_id,
                                ])
                            "
                            ><Download /> Download revision</a
                        >
                    </Button>
                </header>
                <div class="space-y-4 px-5 py-5 text-sm leading-relaxed">
                    <div
                        v-for="(block, position) in passageBlocks(
                            result.content,
                        )"
                        :key="position"
                    >
                        <ul
                            v-if="block.bullets"
                            class="list-disc space-y-1 pl-5"
                        >
                            <li
                                v-for="(item, itemPosition) in block.bullets"
                                :key="itemPosition"
                                class="break-words"
                            >
                                {{ item }}
                            </li>
                        </ul>
                        <template v-else>
                            <h3 v-if="block.heading" class="mb-1 font-semibold">
                                {{ block.heading }}
                            </h3>
                            <p class="break-words whitespace-pre-line">
                                {{ block.text }}
                            </p>
                        </template>
                    </div>
                </div>
            </li>
        </ol>

        <section
            v-if="index"
            class="space-y-3 rounded-xl border bg-card p-5"
            aria-labelledby="index-status"
        >
            <h2 id="index-status" class="font-semibold">Index status</h2>
            <p class="text-sm text-muted-foreground">
                {{ index.ready }} of {{ index.total }} published revisions
                indexed · {{ index.failed }} failed · {{ index.engine }}
            </p>
            <ul v-if="index.examples.length" class="space-y-1 text-sm">
                <li
                    v-for="(failure, position) in index.examples"
                    :key="position"
                >
                    {{ failure.code }} · {{ failure.message }}
                </li>
            </ul>
            <Form
                v-if="enabled"
                v-bind="reindex.form()"
                v-slot="{ processing, errors }"
                class="flex flex-wrap gap-2"
            >
                <Button type="submit" variant="outline" :disabled="processing"
                    >Queue unindexed revisions</Button
                >
                <Button
                    type="button"
                    variant="ghost"
                    @click="router.reload({ only: ['index'] })"
                    >Refresh status</Button
                >
                <InputError :message="errors.index" />
            </Form>
            <Form
                v-if="enabled && index.ready"
                v-bind="reindex.form()"
                v-slot="{ processing }"
            >
                <input type="hidden" name="rebuild" value="1" />
                <Button
                    type="submit"
                    variant="ghost"
                    size="sm"
                    :disabled="processing"
                    >Rebuild index</Button
                >
            </Form>
        </section>
    </div>
</template>
