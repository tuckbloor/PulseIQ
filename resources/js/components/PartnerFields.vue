<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';

defineProps<{
    nameLabel: string;
    includeScope?: boolean;
    values?: {
        code: string;
        name: string;
        scope?: string;
        contact_name: string | null;
        contact_email: string | null;
    };
    errors: {
        code?: string;
        name?: string;
        scope?: string;
        contact_name?: string;
        contact_email?: string;
    };
}>();
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <label class="grid gap-2 text-sm font-medium"
            >Code
            <Input
                name="code"
                :default-value="values?.code"
                maxlength="40"
                required
            /><InputError :message="errors.code" />
        </label>
        <label class="grid gap-2 text-sm font-medium"
            >{{ nameLabel }}
            <Input
                name="name"
                :default-value="values?.name"
                maxlength="180"
                required
            /><InputError :message="errors.name" />
        </label>
        <label
            v-if="includeScope"
            class="grid gap-2 text-sm font-medium sm:col-span-2"
            >Products or services supplied
            <textarea
                name="scope"
                :value="values?.scope ?? ''"
                rows="3"
                maxlength="3000"
                required
                class="rounded-md border bg-background p-3"
            /><InputError :message="errors.scope" />
        </label>
        <label class="grid gap-2 text-sm font-medium"
            >Contact name (optional)
            <Input
                name="contact_name"
                :default-value="values?.contact_name ?? undefined"
                maxlength="180"
            /><InputError :message="errors.contact_name" />
        </label>
        <label class="grid gap-2 text-sm font-medium"
            >Contact email (optional)
            <Input
                name="contact_email"
                :default-value="values?.contact_email ?? undefined"
                type="email"
                maxlength="254"
            /><InputError :message="errors.contact_email" />
        </label>
    </div>
</template>
