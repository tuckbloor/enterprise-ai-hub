<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Cpu, Factory, Gauge, Search, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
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
import { departmentIcon } from '@/lib/factoryDepartments';
import { dashboard } from '@/routes';
import { show as department } from '@/routes/agents';
import { show as investigate } from '@/routes/investigation';
import { edit as ollamaSettings } from '@/routes/ollama';
import { index as permissions } from '@/routes/permissions';

const page = usePage();
const workspace = [
    { title: 'Factory overview', href: dashboard(), icon: Gauge },
    { title: 'Investigate a job', href: investigate(), icon: Search },
];
const departments = computed(() =>
    page.props.factoryNavigation.map((agent) => ({
        title: agent.name,
        href: department(agent.slug),
        icon: departmentIcon(agent.slug),
    })),
);
const administration = computed(() => [
    ...(page.props.auth.canManagePermissions
        ? [
              {
                  title: 'Users & permissions',
                  href: permissions(),
                  icon: ShieldCheck,
              },
          ]
        : []),
    ...(page.props.auth.canManageOllama
        ? [{ title: 'Ollama models', href: ollamaSettings(), icon: Cpu }]
        : []),
]);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader
            class="px-3 pt-4 pb-5 group-data-[collapsible=icon]:px-2"
        >
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        tooltip="Enterprise AI Hub"
                        size="lg"
                        as-child
                        class="gap-3 rounded-xl px-2 group-data-[collapsible=icon]:justify-center hover:bg-sidebar-accent"
                    >
                        <Link :href="dashboard()">
                            <span
                                class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#d7f88d] text-[#193820] group-data-[collapsible=icon]:size-7"
                            >
                                <Factory class="size-5" aria-hidden="true" />
                            </span>
                            <span
                                class="grid min-w-0 gap-0.5 group-data-[collapsible=icon]:hidden"
                            >
                                <span class="truncate text-sm font-semibold"
                                    >Enterprise AI Hub</span
                                >
                                <span
                                    class="truncate text-xs text-sidebar-foreground/60"
                                    >Factory workspace</span
                                >
                            </span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent
            class="[scrollbar-width:thin] [scrollbar-color:#4c6a57_transparent] gap-4 px-2 group-data-[collapsible=icon]:px-0"
        >
            <NavMain label="Workspace" :items="workspace" />
            <NavMain
                v-if="departments.length"
                label="Departments"
                :items="departments"
            />
            <NavMain
                v-if="administration.length"
                label="Administration"
                :items="administration"
            />
        </SidebarContent>

        <SidebarFooter
            class="mx-2 mt-2 border-t border-sidebar-border px-1 pt-3 pb-4 group-data-[collapsible=icon]:mx-0 group-data-[collapsible=icon]:px-2"
        >
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
