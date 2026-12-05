<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, MessageSquare } from '@lucide/vue';
import { watchEffect } from 'vue';
import DepartmentQuestions from '@/components/DepartmentQuestions.vue';
import JobInvestigationQuestions from '@/components/JobInvestigationQuestions.vue';
import PurchasingQuestions from '@/components/PurchasingQuestions.vue';
import { departmentIcon } from '@/lib/factoryDepartments';
import { formatUkDate } from '@/lib/utils';
import { dashboard } from '@/routes';
import { show } from '@/routes/agents';

const props = defineProps<{
    agent: {
        slug: string;
        name: string;
        description: string;
        record_type: string;
        starter_question: string;
        questions_available: boolean;
    };
    selectedRecord: string | null;
    records: {
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
        data: {
            code: string;
            job_code: string | null;
            recorded_on: string;
            title: string;
            status: string;
            details: Record<string, string | number>;
        }[];
    };
}>();

watchEffect(() => {
    setLayoutProps({
        breadcrumbs: [
            { title: 'Factory overview', href: dashboard() },
            { title: props.agent.name, href: show(props.agent.slug) },
        ],
    });
});

function pageLink(page: number) {
    return show(props.agent.slug, { query: { page } });
}

function formatDetail(label: string, value: string | number) {
    if (typeof value === 'number' && label.endsWith('(GBP)')) {
        return new Intl.NumberFormat('en-GB', {
            style: 'currency',
            currency: 'GBP',
            maximumFractionDigits: 0,
        }).format(value);
    }

    return formatUkDate(value);
}
</script>

<template>
    <main
        class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-5 sm:px-8 sm:py-8"
    >
        <Head :title="agent.name" />
        <header class="grid gap-2 rounded-2xl border bg-card px-5 py-5 sm:px-7">
            <Link
                :href="dashboard()"
                class="mb-2 inline-flex w-fit items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="size-4" aria-hidden="true" />
                Factory overview
            </Link>
            <div class="flex items-start gap-3">
                <span
                    class="grid size-11 shrink-0 place-items-center rounded-xl bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                >
                    <component
                        :is="departmentIcon(agent.slug)"
                        class="size-5"
                        aria-hidden="true"
                    />
                </span>
                <div class="grid gap-1">
                    <h1 class="text-3xl font-semibold tracking-[-0.045em]">
                        {{ agent.name }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{ agent.description }}
                    </p>
                </div>
            </div>
        </header>

        <PurchasingQuestions
            v-if="
                agent.slug === 'purchasing' &&
                agent.questions_available &&
                !selectedRecord
            "
            :starter-question="agent.starter_question"
        />
        <DepartmentQuestions
            v-else-if="
                ['hr', 'it', 'documents'].includes(agent.slug) &&
                agent.questions_available &&
                !selectedRecord
            "
            :key="agent.slug"
            :agent="agent.slug"
            :name="agent.name"
            :starter-question="agent.starter_question"
        />
        <JobInvestigationQuestions
            v-else-if="agent.questions_available && !selectedRecord"
            :key="agent.slug"
            :available="agent.questions_available"
            :department-name="agent.name"
            :starter-question="agent.starter_question"
        />
        <aside
            v-else-if="!selectedRecord"
            class="flex gap-3 rounded-xl border border-teal-200 bg-teal-50 p-4 text-teal-950 dark:border-teal-800 dark:bg-teal-950 dark:text-teal-50"
        >
            <MessageSquare class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            <div class="grid gap-1">
                <h2 class="text-xs font-semibold">Example question</h2>
                <p class="text-sm">{{ agent.starter_question }}</p>
            </div>
        </aside>

        <section aria-labelledby="records-heading" class="grid gap-4">
            <Link
                v-if="selectedRecord"
                :href="show(agent.slug)"
                class="w-fit text-sm text-muted-foreground hover:text-foreground"
            >
                Browse all {{ agent.record_type.toLowerCase() }}
            </Link>
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2
                    id="records-heading"
                    class="text-xl font-semibold tracking-tight"
                >
                    {{ agent.record_type }}
                </h2>
                <p
                    v-if="records.from !== null"
                    class="text-sm text-muted-foreground"
                >
                    {{ records.from }}–{{ records.to }} of {{ records.total }}
                </p>
            </div>
            <p
                v-if="!records.data.length"
                class="text-sm text-muted-foreground"
            >
                No records on this page.
            </p>

            <div
                v-else
                class="divide-y overflow-hidden rounded-xl border bg-card"
            >
                <details
                    v-for="record in records.data"
                    :key="record.code"
                    :open="Boolean(selectedRecord)"
                    class="group"
                >
                    <summary
                        class="cursor-pointer px-4 py-3 marker:text-teal-600 hover:bg-muted/50 sm:px-5"
                    >
                        <span
                            class="ml-2 inline-flex flex-wrap items-baseline gap-x-3 gap-y-1"
                        >
                            <span
                                class="font-mono text-xs text-muted-foreground"
                                >{{ record.code }}</span
                            >
                            <span class="text-sm font-medium">{{
                                record.title
                            }}</span>
                            <span class="text-xs text-muted-foreground">{{
                                record.status
                            }}</span>
                        </span>
                    </summary>
                    <dl
                        class="grid gap-x-6 gap-y-4 border-t bg-muted/30 p-4 text-sm sm:grid-cols-2 sm:p-5"
                    >
                        <div>
                            <dt
                                class="text-xs font-medium text-muted-foreground"
                            >
                                Record date
                            </dt>
                            <dd>{{ formatUkDate(record.recorded_on) }}</dd>
                        </div>
                        <div v-if="record.job_code">
                            <dt
                                class="text-xs font-medium text-muted-foreground"
                            >
                                Manufacturing job
                            </dt>
                            <dd class="font-mono">{{ record.job_code }}</dd>
                        </div>
                        <div
                            v-for="(value, label) in record.details"
                            :key="label"
                        >
                            <dt
                                class="text-xs font-medium text-muted-foreground"
                            >
                                {{ label }}
                            </dt>
                            <dd>{{ formatDetail(label, value) }}</dd>
                        </div>
                    </dl>
                </details>
            </div>

            <nav
                v-if="records.last_page > 1"
                aria-label="Record pages"
                class="flex flex-wrap items-center justify-between gap-3 text-sm"
            >
                <Link
                    v-if="records.current_page > 1"
                    :href="
                        pageLink(
                            Math.min(
                                records.current_page - 1,
                                records.last_page,
                            ),
                        )
                    "
                    class="inline-flex items-center gap-2 rounded-md border px-3 py-2 hover:bg-muted"
                >
                    <ArrowLeft class="size-4" aria-hidden="true" /> Previous
                </Link>
                <Link
                    v-if="records.current_page < records.last_page"
                    :href="pageLink(records.current_page + 1)"
                    class="ml-auto inline-flex items-center gap-2 rounded-md border px-3 py-2 hover:bg-muted"
                >
                    Next <ArrowRight class="size-4" aria-hidden="true" />
                </Link>
            </nav>
        </section>
    </main>
</template>
