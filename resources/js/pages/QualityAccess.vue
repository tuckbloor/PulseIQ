<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index, update } from '@/routes/quality-access';

type Member = {
    id: number;
    name: string;
    email: string;
    quality_role: string | null;
};

defineProps<{
    members: { data: Member[]; current_page: number; last_page: number };
    roles: string[];
}>();

const page = usePage();
const roleLabels: Record<string, string> = {
    manager: 'Admin',
    author: 'Author',
    reviewer: 'Reviewer',
    reader: 'Reader',
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Users and roles', href: index() },
        ],
    },
});
</script>

<template>
    <div class="mx-auto w-full max-w-5xl space-y-6 px-4 py-8 sm:px-8">
        <Head title="Users and roles" />
        <header>
            <h1 class="text-3xl font-semibold tracking-tight">
                Users and roles
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                Assign a role after a team member creates their PulseIQ account.
            </p>
        </header>

        <ul class="divide-y rounded-xl border bg-card">
            <li
                v-for="member in members.data"
                :key="member.id"
                class="flex flex-wrap items-center justify-between gap-4 p-4 sm:p-5"
            >
                <div class="min-w-0">
                    <p class="font-medium">
                        {{ member.name
                        }}<span
                            v-if="member.id === page.props.auth.user.id"
                            class="text-sm text-muted-foreground"
                        >
                            (you)</span
                        >
                    </p>
                    <p class="text-sm break-all text-muted-foreground">
                        {{ member.email }}
                    </p>
                </div>
                <span
                    v-if="member.id === page.props.auth.user.id"
                    class="text-sm text-muted-foreground"
                    >Admin</span
                >
                <Form
                    v-else
                    v-bind="update.form(member.id)"
                    v-slot="{ errors, processing }"
                    class="flex flex-wrap items-center gap-2"
                >
                    <label :for="'role-' + member.id" class="sr-only"
                        >Role for {{ member.name }}</label
                    >
                    <select
                        :id="'role-' + member.id"
                        :key="member.quality_role ?? 'none'"
                        name="role"
                        :value="member.quality_role ?? ''"
                        class="h-9 rounded-md border bg-background px-3 text-sm"
                    >
                        <option value="">No access</option>
                        <option v-for="role in roles" :key="role" :value="role">
                            {{ roleLabels[role] ?? role }}
                        </option>
                    </select>
                    <Button
                        type="submit"
                        variant="outline"
                        :disabled="processing"
                        >Save</Button
                    >
                    <InputError class="basis-full" :message="errors.role" />
                </Form>
            </li>
        </ul>

        <nav
            v-if="members.last_page > 1"
            aria-label="User pages"
            class="flex gap-2"
        >
            <Button v-if="members.current_page > 1" as-child variant="outline"
                ><Link
                    :href="index({ query: { page: members.current_page - 1 } })"
                    >Previous</Link
                ></Button
            >
            <Button
                v-if="members.current_page < members.last_page"
                as-child
                variant="outline"
                ><Link
                    :href="index({ query: { page: members.current_page + 1 } })"
                    >Next</Link
                ></Button
            >
        </nav>
    </div>
</template>
