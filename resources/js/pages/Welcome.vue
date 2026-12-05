<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    BookOpen,
    Check,
    FileText,
    GitPullRequest,
    Send,
} from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { dashboard, home, login, register } from '@/routes';

const page = usePage();
const steps = [
    {
        icon: FileText,
        title: 'Revision control',
        description:
            'Maintain a revision history and make the current version available to authorised users.',
    },
    {
        icon: GitPullRequest,
        title: 'Review and approval',
        description:
            'Assign an independent reviewer and record the decision before publication.',
    },
    {
        icon: Send,
        title: 'Distribution and acknowledgment',
        description:
            'Distribute controlled copies and record who has acknowledged receipt.',
    },
];
const history = [
    { title: 'Draft created', detail: 'Inspection intervals updated' },
    { title: 'Revision approved', detail: 'Review decision recorded' },
    { title: 'Revision published', detail: 'Acknowledgment assigned' },
];
</script>

<template>
    <div class="min-h-screen bg-background text-foreground">
        <Head title="Quality management system" />
        <header class="border-b bg-card">
            <div
                class="mx-auto flex min-h-18 max-w-7xl flex-wrap items-center justify-between gap-3 px-5 py-3 sm:px-10"
            >
                <Link
                    :href="home()"
                    class="inline-flex items-center gap-3 text-xl font-semibold tracking-tight"
                >
                    <span
                        class="grid size-9 place-items-center rounded-lg bg-primary text-primary-foreground"
                        ><AppLogoIcon class="size-5"
                    /></span>
                    PulseIQ
                </Link>
                <Button as-child variant="outline" class="bg-card">
                    <Link
                        :href="page.props.auth.user ? dashboard() : login()"
                        >{{
                            page.props.auth.user ? 'Open workspace' : 'Sign in'
                        }}</Link
                    >
                </Button>
            </div>
        </header>

        <main>
            <section class="border-x-0 border-t-0 workspace-banner">
                <div
                    class="mx-auto grid max-w-7xl items-center gap-10 px-5 py-12 sm:px-10 sm:py-17 lg:grid-cols-[0.95fr_1.05fr] lg:gap-13 lg:py-20"
                >
                    <div>
                        <h1
                            class="mt-4 max-w-2xl text-[clamp(2.5rem,5.4vw,4.6rem)] leading-[1.03] font-semibold tracking-[-0.055em] text-balance"
                        >
                            Quality management system
                        </h1>
                        <p
                            class="mt-6 max-w-lg text-base leading-7 text-muted-foreground sm:text-lg"
                        >
                            Manage controlled documents, non-conformances,
                            audits, and training records. Track approvals,
                            assigned actions, and evidence through to closure.
                        </p>
                        <div class="mt-7 flex flex-wrap gap-3">
                            <Button
                                as-child
                                size="lg"
                                class="bg-primary text-primary-foreground hover:bg-primary/90"
                            >
                                <Link
                                    :href="
                                        page.props.auth.user
                                            ? dashboard()
                                            : login()
                                    "
                                    >{{
                                        page.props.auth.user
                                            ? 'Open workspace'
                                            : 'Sign in'
                                    }}
                                    <ArrowRight
                                /></Link>
                            </Button>
                            <Button
                                v-if="!page.props.auth.user"
                                as-child
                                size="lg"
                                variant="outline"
                                class="bg-card"
                            >
                                <Link :href="register()">Create account</Link>
                            </Button>
                        </div>
                    </div>

                    <figure
                        class="min-w-0 rounded-xl border bg-card p-4 shadow-sm sm:p-5"
                    >
                        <figcaption
                            class="mb-3 text-xs font-semibold tracking-[0.11em] text-muted-foreground uppercase"
                        >
                            Example controlled document
                        </figcaption>
                        <div
                            class="grid min-w-0 overflow-hidden rounded-lg border bg-card sm:grid-cols-[0.88fr_1.12fr]"
                        >
                            <div
                                class="flex min-w-0 flex-col justify-between gap-4 border-b border-l-4 border-l-primary bg-workspace-heading p-4 sm:border-r sm:border-b-0 sm:p-5"
                            >
                                <BookOpen
                                    class="size-6 text-primary"
                                    aria-hidden="true"
                                />
                                <div>
                                    <p class="font-mono text-xs text-primary">
                                        SOP-017
                                    </p>
                                    <p
                                        class="mt-2 text-xl leading-tight font-semibold tracking-tight sm:text-2xl"
                                    >
                                        Equipment inspection
                                    </p>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs text-muted-foreground"
                                        >Revision 03</span
                                    >
                                    <span
                                        class="rounded-sm bg-card px-2 py-1 text-xs font-semibold text-primary"
                                        >Controlled copy</span
                                    >
                                </div>
                            </div>
                            <div class="p-4 sm:p-5">
                                <h2 class="text-sm font-semibold">
                                    Revision history
                                </h2>
                                <ol class="mt-3 divide-y">
                                    <li
                                        v-for="event in history"
                                        :key="event.title"
                                        class="flex items-start gap-2.5 py-2.5"
                                    >
                                        <Check
                                            class="mt-0.5 size-4 shrink-0 text-primary"
                                            aria-hidden="true"
                                        />
                                        <div>
                                            <p class="text-sm font-semibold">
                                                {{ event.title }}
                                            </p>
                                            <p
                                                class="mt-0.5 text-xs leading-5 text-muted-foreground"
                                            >
                                                {{ event.detail }}
                                            </p>
                                        </div>
                                    </li>
                                </ol>
                            </div>
                        </div>
                    </figure>
                </div>
            </section>

            <section
                class="mx-auto max-w-7xl px-5 py-8 sm:px-10 sm:py-10"
                aria-labelledby="workflow-heading"
            >
                <h2
                    id="workflow-heading"
                    class="text-2xl font-semibold tracking-tight"
                >
                    Document control workflow
                </h2>
                <ol class="mt-5 grid gap-3 md:grid-cols-3">
                    <li
                        v-for="step in steps"
                        :key="step.title"
                        class="flex items-start gap-3 rounded-xl border bg-card p-4 sm:p-5"
                    >
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-lg bg-secondary text-primary"
                            ><component
                                :is="step.icon"
                                class="size-4"
                                aria-hidden="true"
                        /></span>
                        <div>
                            <h3 class="font-semibold">{{ step.title }}</h3>
                            <p
                                class="mt-1 text-sm leading-6 text-muted-foreground"
                            >
                                {{ step.description }}
                            </p>
                        </div>
                    </li>
                </ol>
            </section>
        </main>
    </div>
</template>
