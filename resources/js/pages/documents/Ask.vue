<script setup lang="ts">
import { Head, Link, useHttp, usePage } from '@inertiajs/vue3';
import { Download, Send } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { answer, ask, download, search } from '@/routes/documents';
import { edit as aiSettings } from '@/routes/quality-ai';

type Point = {
    text: string;
    quote: string;
    source: {
        document_id: number;
        revision_id: number;
        number: number;
        position: number;
        code: string;
        title: string;
    };
};

defineProps<{ ready: boolean }>();
const page = usePage();
const form = useHttp<{ question: string }, { points: Point[] }>({
    question: '',
});
const result = ref<{ question: string; points: Point[] } | null>(null);
const error = ref('');

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Ask PulseIQ', href: ask() },
        ],
    },
});

async function submit() {
    const question = form.question.trim();
    result.value = null;
    error.value = '';

    try {
        const response = await form.submit(answer(), {
            headers: { Accept: 'application/json' },
            onHttpException: (response) => {
                error.value =
                    response.status === 429
                        ? 'Too many requests. Wait a moment and try again.'
                        : 'Ask PulseIQ is unavailable. Check that Ollama is running and try again.';
                return false;
            },
            onNetworkError: () => {
                error.value = 'Could not connect to PulseIQ. Try again.';
                return false;
            },
        });
        result.value = { question, points: response.points };
    } catch {
        if (!error.value && !form.errors.question) {
            error.value = 'Could not complete the request. Try again.';
        }
    }
}
</script>

<template>
    <div class="mx-auto w-full max-w-4xl space-y-5 px-4 py-7 sm:px-8">
        <Head title="Ask PulseIQ" />
        <header
            class="flex flex-wrap items-end justify-between gap-4 rounded-2xl p-6 workspace-banner sm:p-8"
        >
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">
                    Ask PulseIQ
                </h1>
                <p class="mt-2 text-sm text-muted-foreground">
                    Ask a question about approved documents and check the cited
                    revision.
                </p>
            </div>
            <Button as-child variant="outline"
                ><Link :href="search()">Document search</Link></Button
            >
        </header>

        <form
            v-if="ready"
            class="space-y-3 rounded-xl border bg-card p-5"
            @submit.prevent="submit"
        >
            <label for="question" class="block text-sm font-semibold"
                >Your question</label
            >
            <textarea
                id="question"
                v-model="form.question"
                rows="3"
                minlength="3"
                maxlength="500"
                required
                :disabled="form.processing"
                placeholder="Where do I put a gauge that fails calibration?"
                class="w-full resize-y rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-ring"
            />
            <InputError :message="form.errors.question" />
            <Button
                type="submit"
                :disabled="form.processing || form.question.trim().length < 3"
                ><Send />{{
                    form.processing
                        ? 'Checking approved documents…'
                        : 'Ask PulseIQ'
                }}</Button
            >
        </form>
        <p
            v-else
            class="rounded-xl border bg-card p-5 text-sm text-muted-foreground"
        >
            Ask PulseIQ needs a chat model and an embedding model.
            <Link
                v-if="page.props.auth.user.quality_role === 'manager'"
                :href="aiSettings()"
                class="font-medium text-primary hover:underline"
                >Open AI settings</Link
            >
        </p>

        <p v-if="form.processing" role="status" class="sr-only">
            Checking approved documents…
        </p>
        <p
            v-if="error"
            role="alert"
            class="rounded-xl border bg-card p-5 text-sm text-destructive"
        >
            {{ error }}
        </p>

        <section
            v-if="result"
            aria-live="polite"
            aria-labelledby="answer-heading"
            class="overflow-hidden rounded-xl border bg-card"
        >
            <header class="border-b bg-workspace-heading px-5 py-4">
                <h2 id="answer-heading" class="font-semibold">Answer</h2>
                <p class="mt-1 text-sm break-words text-muted-foreground">
                    {{ result.question }}
                </p>
            </header>
            <p
                v-if="result.points.length === 0"
                class="p-5 text-sm text-muted-foreground"
            >
                I couldn’t find enough evidence in the approved documents you
                can access to answer that.
            </p>
            <ul v-else class="divide-y">
                <li
                    v-for="(point, position) in result.points"
                    :key="position"
                    class="space-y-3 px-5 py-4"
                >
                    <p
                        class="text-sm leading-relaxed break-words whitespace-pre-line"
                    >
                        {{ point.text }}
                    </p>
                    <figure class="rounded-lg border bg-muted/35 px-4 py-3">
                        <blockquote
                            class="text-sm leading-relaxed break-words text-muted-foreground"
                        >
                            {{ point.quote }}
                        </blockquote>
                        <figcaption class="mt-2 text-xs">
                            <a
                                :href="
                                    download.url([
                                        point.source.document_id,
                                        point.source.revision_id,
                                    ])
                                "
                                class="inline-flex items-center gap-1.5 font-medium text-primary hover:underline"
                                :aria-label="
                                    'Download ' +
                                    point.source.title +
                                    ', revision ' +
                                    point.source.number
                                "
                            >
                                <Download class="size-3.5" />
                                {{ point.source.code }} · Revision
                                {{ point.source.number }} · Passage
                                {{ point.source.position }}
                            </a>
                        </figcaption>
                    </figure>
                </li>
            </ul>
        </section>
    </div>
</template>
