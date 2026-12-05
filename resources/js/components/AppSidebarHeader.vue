<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import OllamaModelSwitcher from '@/components/OllamaModelSwitcher.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItem[] }>(), {
    breadcrumbs: () => [],
});

const page = usePage();
</script>

<template>
    <header
        class="sticky top-0 z-20 flex min-h-15 shrink-0 items-center justify-between gap-3 border-b bg-background/95 px-4 backdrop-blur sm:px-6"
    >
        <div class="flex min-w-0 items-center gap-3">
            <SidebarTrigger
                class="size-8 shrink-0 rounded-lg border text-muted-foreground hover:text-foreground"
            />
            <div
                class="hidden h-5 shrink-0 border-l sm:block"
                aria-hidden="true"
            ></div>
            <div v-if="breadcrumbs.length" class="min-w-0">
                <div class="hidden sm:block">
                    <Breadcrumbs :breadcrumbs="breadcrumbs" />
                </div>
                <span class="block truncate text-sm font-semibold sm:hidden">{{
                    breadcrumbs.at(-1)?.title
                }}</span>
            </div>
        </div>
        <OllamaModelSwitcher v-if="page.props.auth.user" />
    </header>
</template>
