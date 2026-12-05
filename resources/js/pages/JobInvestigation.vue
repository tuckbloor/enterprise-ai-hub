<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import JobInvestigationQuestions from '@/components/JobInvestigationQuestions.vue';
import { show } from '@/routes/investigation';

defineProps<{ available: boolean; starterQuestion: string }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Investigate a job', href: show() }] },
});
</script>

<template>
    <main class="mx-auto grid w-full max-w-6xl gap-6 px-4 py-5 sm:px-8 sm:py-8">
        <Head title="Investigate a job" />
        <header
            class="grid gap-3 rounded-2xl bg-[#17382c] px-6 py-7 text-white sm:px-8"
        >
            <span
                class="grid size-10 place-items-center rounded-xl bg-[#d7f88d] text-[#172b20]"
                ><Search class="size-5" aria-hidden="true"
            /></span>
            <h1 class="text-3xl font-semibold tracking-[-0.045em]">
                Investigate a job
            </h1>
            <p class="max-w-2xl text-sm text-[#dce8dc]">
                Ask about the whole job register, compare job schedules, or use
                a job code to investigate a specific job and its source records.
            </p>
        </header>

        <JobInvestigationQuestions
            :available="available"
            :initial-question="starterQuestion"
            starter-question="Why is JOB-1042 late and over budget?"
        />
    </main>
</template>
