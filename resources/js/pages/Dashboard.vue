<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    ArrowUpRight,
    CalendarDays,
    Database,
    Layers3,
    LockKeyhole,
    Search,
} from '@lucide/vue';
import { computed } from 'vue';
import { departmentIcon } from '@/lib/factoryDepartments';
import { formatUkDate } from '@/lib/utils';
import { dashboard } from '@/routes';
import { show } from '@/routes/agents';
import { show as investigate } from '@/routes/investigation';

type Agent = {
    slug: string;
    name: string;
    description: string;
    record_type: string;
    record_count: number | null;
    accessible: boolean;
};

const props = defineProps<{
    factory: {
        code: string;
        name: string;
        history_starts_on: string;
        history_ends_on: string;
    } | null;
    agents: Agent[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Factory overview', href: dashboard() }] },
});

const example = 'Why is JOB-1042 late and over budget?';
const visibleRecords = computed(() =>
    props.agents.reduce((count, agent) => count + (agent.record_count ?? 0), 0),
);
const dateRange = computed(() => {
    if (!props.factory) {
        return '';
    }

    return `${formatUkDate(props.factory.history_starts_on)} – ${formatUkDate(props.factory.history_ends_on)}`;
});
const stats = computed(() => [
    {
        icon: Layers3,
        label: 'Department agents',
        value: props.agents.length.toLocaleString('en-GB'),
    },
    {
        icon: Database,
        label: 'Records you can browse',
        value: visibleRecords.value.toLocaleString('en-GB'),
    },
    {
        icon: CalendarDays,
        label: 'Demo reporting period',
        value: dateRange.value,
    },
]);
</script>

<template>
    <div
        class="@container mx-auto grid w-full max-w-[92rem] gap-6 px-4 py-5 sm:px-7 sm:py-7"
    >
        <Head title="Factory overview" />

        <header class="flex flex-wrap items-end justify-between gap-3">
            <div class="grid gap-1">
                <p
                    class="text-xs font-semibold text-emerald-800 dark:text-emerald-300"
                >
                    Factory overview
                </p>
                <h1
                    class="text-3xl font-semibold tracking-[-0.045em] sm:text-4xl"
                >
                    {{ factory?.name ?? 'Factory workspace' }}
                </h1>
            </div>
            <p
                v-if="factory"
                class="rounded-lg border bg-card px-3 py-1.5 text-xs font-medium text-muted-foreground"
            >
                Fictional factory
                <span class="ml-1 font-mono text-foreground">{{
                    factory.code
                }}</span>
            </p>
        </header>

        <section
            v-if="factory"
            aria-labelledby="investigation-heading"
            class="relative isolate overflow-hidden rounded-2xl bg-[#112e24] text-white"
        >
            <img
                src="/factory-floor.jpg"
                alt=""
                width="1536"
                height="1024"
                class="pointer-events-none absolute inset-y-0 right-0 -z-20 h-full w-full object-cover object-center opacity-45 @min-[42rem]:w-[64%] @min-[42rem]:opacity-80"
            />
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 -z-10 bg-linear-to-r from-[#112e24] via-[#112e24]/95 to-[#112e24]/30 @min-[42rem]:to-transparent"
            ></div>
            <div
                class="grid max-w-lg justify-items-start gap-4 px-5 py-7 sm:px-8 sm:py-8"
            >
                <div
                    class="flex items-center gap-2 text-xs font-semibold text-[#dcfa9e]"
                >
                    <Search class="size-4" aria-hidden="true" /> Job
                    investigation
                </div>
                <h2
                    id="investigation-heading"
                    class="text-3xl leading-tight font-semibold tracking-[-0.05em] text-balance sm:text-4xl"
                >
                    {{ example }}
                </h2>
                <p class="max-w-sm text-sm leading-relaxed text-[#dce8dc]">
                    Trace a job’s schedule and costs through purchase orders,
                    maintenance work and quality records.
                </p>
                <Link
                    :href="investigate({ query: { question: example } })"
                    class="inline-flex items-center gap-2 rounded-lg bg-[#d7f88d] px-4 py-2.5 text-sm font-semibold text-[#172b20] transition-colors hover:bg-[#e3ffa7]"
                >
                    Open investigation
                    <ArrowRight class="size-4" aria-hidden="true" />
                </Link>
            </div>
        </section>
        <p
            v-else
            class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
        >
            Load the demo seed to explore the factory datasets.
        </p>

        <dl v-if="factory" class="grid gap-3 @min-[37rem]:grid-cols-3">
            <div
                v-for="stat in stats"
                :key="stat.label"
                class="flex min-w-0 items-center gap-3 rounded-xl border bg-card p-3.5 shadow-xs"
            >
                <span
                    class="grid size-9 shrink-0 place-items-center rounded-lg bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                >
                    <component
                        :is="stat.icon"
                        class="size-4"
                        aria-hidden="true"
                    />
                </span>
                <div class="grid gap-0.5">
                    <dt class="text-xs text-muted-foreground">
                        {{ stat.label }}
                    </dt>
                    <dd
                        class="text-sm font-semibold tracking-tight sm:text-base"
                    >
                        {{ stat.value }}
                    </dd>
                </div>
            </div>
        </dl>

        <section
            v-if="agents.length"
            aria-labelledby="agents-heading"
            class="grid gap-3"
        >
            <div class="grid gap-0.5">
                <h2
                    id="agents-heading"
                    class="text-xl font-semibold tracking-tight"
                >
                    Department agents
                </h2>
                <p class="text-sm text-muted-foreground">
                    Open a department to ask questions and inspect records.
                </p>
            </div>
            <div
                class="grid gap-3 @min-[30rem]:grid-cols-2 @min-[48rem]:grid-cols-3 @min-[58rem]:grid-cols-4"
            >
                <component
                    :is="agent.accessible ? Link : 'article'"
                    v-for="agent in agents"
                    :key="agent.slug"
                    :href="agent.accessible ? show(agent.slug) : undefined"
                    class="group/agent flex min-h-39 flex-col gap-3 rounded-xl border bg-card p-4 text-card-foreground shadow-xs"
                    :class="
                        agent.accessible
                            ? 'transition-colors hover:border-emerald-600 focus-visible:outline-2 focus-visible:outline-emerald-600'
                            : 'border-dashed'
                    "
                >
                    <div class="flex items-center justify-between gap-2">
                        <span
                            class="grid size-8 place-items-center rounded-lg bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                        >
                            <component
                                :is="departmentIcon(agent.slug)"
                                class="size-4"
                                aria-hidden="true"
                            />
                        </span>
                        <ArrowUpRight
                            v-if="agent.accessible"
                            class="size-4 text-muted-foreground group-hover/agent:text-emerald-700 dark:group-hover/agent:text-emerald-300"
                            aria-hidden="true"
                        />
                        <LockKeyhole
                            v-else
                            class="size-3.5 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </div>
                    <div class="grid gap-1">
                        <h3 class="text-sm font-semibold">{{ agent.name }}</h3>
                        <p
                            class="text-xs leading-relaxed text-muted-foreground"
                        >
                            {{ agent.description }}
                        </p>
                    </div>
                    <p
                        class="mt-auto border-t pt-2 text-xs font-medium text-muted-foreground"
                    >
                        {{
                            agent.accessible
                                ? `${agent.record_count} ${agent.record_type.toLowerCase()}`
                                : 'Manager access required'
                        }}
                    </p>
                </component>
            </div>
        </section>
    </div>
</template>
