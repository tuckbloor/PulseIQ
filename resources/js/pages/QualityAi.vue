<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Download, RefreshCw } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { edit, pull, test, update } from '@/routes/quality-ai';

const props = defineProps<{
    selection: { chat_model: string; embedding_model: string } | null;
    models: string[];
    connectionError: string | null;
}>();

const settings = useForm({
    chat_model: props.selection?.chat_model ?? '',
    embedding_model: props.selection?.embedding_model ?? '',
});
const download = useForm({ name: '' });
const testModel = useForm({
    model: '',
    purpose: 'chat' as 'chat' | 'embedding',
});
const refreshing = ref(false);
const busy = computed(
    () =>
        settings.processing ||
        download.processing ||
        testModel.processing ||
        refreshing.value,
);
const fields = [
    {
        key: 'chat_model',
        purpose: 'chat',
        title: 'Chat model',
        description: 'Writes answers using the passages PulseIQ provides.',
    },
    {
        key: 'embedding_model',
        purpose: 'embedding',
        title: 'Embedding model',
        description: 'Finds passages that are relevant to a question.',
    },
] as const;

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'AI settings', href: edit() },
        ],
    },
});

function refresh() {
    router.reload({
        only: ['models', 'connectionError'],
        onStart: () => (refreshing.value = true),
        onFinish: () => (refreshing.value = false),
    });
}

function runTest(field: (typeof fields)[number]) {
    testModel.model = settings[field.key];
    testModel.purpose = field.purpose;
    testModel.submit(test(), { preserveScroll: true });
}
</script>

<template>
    <div class="mx-auto w-full max-w-5xl space-y-5 px-4 py-7 sm:px-8">
        <Head title="AI settings" />
        <header
            class="flex flex-wrap items-center justify-between gap-4 rounded-2xl p-6 workspace-banner sm:p-8"
        >
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">
                    AI settings
                </h1>
                <p class="mt-2 text-sm text-muted-foreground">
                    Choose and test the local Ollama models PulseIQ will use.
                </p>
            </div>
            <Button
                type="button"
                variant="outline"
                :disabled="busy"
                @click="refresh"
                ><RefreshCw /> Refresh models</Button
            >
        </header>

        <p
            v-if="connectionError"
            role="alert"
            class="rounded-xl border bg-card p-4 text-sm text-destructive"
        >
            {{ connectionError }}
        </p>
        <p
            v-else-if="models.length === 0"
            class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
        >
            Download a model to start.
        </p>

        <form
            class="space-y-4"
            @submit.prevent="
                settings.submit(update(), { preserveScroll: true })
            "
        >
            <div class="grid gap-4 md:grid-cols-2">
                <section
                    v-for="field in fields"
                    :key="field.key"
                    class="space-y-3 rounded-xl border bg-card p-5"
                >
                    <label :for="field.key" class="font-semibold">{{
                        field.title
                    }}</label>
                    <p
                        :id="field.key + '-description'"
                        class="text-sm text-muted-foreground"
                    >
                        {{ field.description }}
                    </p>
                    <select
                        :id="field.key"
                        v-model="settings[field.key]"
                        :aria-describedby="field.key + '-description'"
                        class="h-9 w-full rounded-md border bg-background px-3 text-sm"
                        :disabled="busy || !!connectionError"
                        required
                    >
                        <option value="" disabled>Choose a model</option>
                        <option
                            v-if="
                                settings[field.key] &&
                                !models.includes(settings[field.key])
                            "
                            :value="settings[field.key]"
                            disabled
                        >
                            {{ settings[field.key] }} (unavailable)
                        </option>
                        <option
                            v-for="model in models"
                            :key="model"
                            :value="model"
                        >
                            {{ model }}
                        </option>
                    </select>
                    <InputError :message="settings.errors[field.key]" />
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="
                            busy || !models.includes(settings[field.key])
                        "
                        @click="runTest(field)"
                    >
                        {{
                            testModel.processing &&
                            testModel.purpose === field.purpose
                                ? 'Testing…'
                                : 'Test ' + field.title.toLowerCase()
                        }}
                    </Button>
                    <InputError
                        v-if="testModel.purpose === field.purpose"
                        :message="testModel.errors.model"
                    />
                </section>
            </div>
            <Button
                type="submit"
                :disabled="
                    busy ||
                    !models.includes(settings.chat_model) ||
                    !models.includes(settings.embedding_model)
                "
                >Save models</Button
            >
        </form>

        <section
            class="space-y-3 rounded-xl border bg-card p-5"
            aria-labelledby="download-model"
        >
            <h2 id="download-model" class="font-semibold">Download a model</h2>
            <p class="text-sm text-muted-foreground">
                Enter an Ollama model name with its tag, such as
                <code>gemma4:e2b</code>. Downloads can take several minutes.
            </p>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="
                    download.submit(pull(), {
                        preserveScroll: true,
                        onSuccess: () => download.reset(),
                    })
                "
            >
                <label class="grid grow gap-1.5 text-sm font-medium">
                    Model name
                    <Input
                        v-model="download.name"
                        placeholder="model:tag"
                        maxlength="160"
                        :disabled="busy || !!connectionError"
                        required
                    />
                </label>
                <Button
                    type="submit"
                    variant="outline"
                    :disabled="busy || !!connectionError"
                    ><Download />
                    {{
                        download.processing ? 'Downloading…' : 'Download model'
                    }}</Button
                >
                <InputError
                    class="basis-full"
                    :message="download.errors.name"
                />
            </form>
        </section>
    </div>
</template>
