<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { workspaceNavigation } from '@/lib/workspaceNavigation';
import { dashboard } from '@/routes';

const page = usePage();
const { currentUrl } = useCurrentUrl();
const navigation = computed(() =>
    workspaceNavigation(page.props.auth.user.quality_role),
);
const activeHref = computed(() => {
    const current = currentUrl.value;
    return navigation.value
        .flatMap(({ items }) => items)
        .map(({ href }) => toUrl(href))
        .filter((path) => current === path || current.startsWith(path + '/'))
        .sort((left, right) => right.length - left.length)[0];
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader class="px-3 py-3 group-data-[collapsible=icon]:px-2">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        size="lg"
                        as-child
                        tooltip="PulseIQ dashboard"
                    >
                        <Link :href="dashboard()"><AppLogo /></Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent class="gap-3 pb-3">
            <NavMain
                v-for="group in navigation"
                :key="group.label"
                :label="group.label"
                :items="group.items"
                :active-href="activeHref"
            />
        </SidebarContent>

        <SidebarFooter class="border-t border-sidebar-border p-2">
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
