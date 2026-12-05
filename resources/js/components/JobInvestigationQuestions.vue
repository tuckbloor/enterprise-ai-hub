<script setup lang="ts">
import { Link, useHttp } from '@inertiajs/vue3';
import { ArrowUpRight, Search } from '@lucide/vue';
import { computed, ref, useId } from 'vue';
import QuestionModelActivity from '@/components/QuestionModelActivity.vue';
import { Button } from '@/components/ui/button';
import { formatUkDate } from '@/lib/utils';
import { show as showRecord } from '@/routes/agents';

import { store } from '@/routes/investigation/questions';

type Evidence = {
    code: string;
    title: string;
    status: string;
    recorded_on: string;
    details: Record<string, string | number>;
};

type Answer = {
    job: string | null;
    scope: string;
    portfolio?: {
        mode: 'count' | 'late' | 'compare';
        total: number;
        missing_jobs: string[];
        records: {
            code: string;
            title: string;
            status: string;
            completed_on: string;
            due_on: string;
            planned_hours: number;
            actual_hours: number;
        }[];
    };
    findings: {
        department: string;
        name: string;
        status: 'available' | 'restricted' | 'unavailable';
        records: Evidence[];
    }[];
};

const props = withDefaults(
    defineProps<{
        available: boolean;
        starterQuestion: string;
        initialQuestion?: string;
        departmentName?: string;
    }>(),
    { initialQuestion: '' },
);
const questionId = useId();

const form = useHttp<{ question: string; previous_job: string | null }, Answer>(
    {
        question: props.initialQuestion,
        previous_job: null,
    },
);
const result = ref<{ question: string; answer: Answer } | null>(null);
const activeJob = ref<string | null>(null);
const examples = computed(() => [
    props.starterQuestion,
    ...(!props.departmentName || props.departmentName === 'Production'
        ? [
              'How many jobs are on the system?',
              'Which jobs finished late?',
              'Compare JOB-1042 and JOB-1100',
          ]
        : []),
    ...(activeJob.value
        ? ['How much did rework cost?', 'Which machine stopped?']
        : []),
]);
const error = ref('');
const currency = new Intl.NumberFormat('en-GB', {
    style: 'currency',
    currency: 'GBP',
    maximumFractionDigits: 0,
});
const headlineFields: Record<string, string[]> = {
    production: ['Days past due', 'Due date', 'Planned hours', 'Actual hours'],
    purchasing: ['Supplier', 'Days late', 'Promised date', 'Order value (GBP)'],
    maintenance: ['Asset', 'Downtime hours', 'Work carried out'],
    quality: ['Parts sent for rework', 'Corrective action'],
    finance: [
        'Variance (GBP)',
        'Budget (GBP)',
        'Actual cost (GBP)',
        'Rework (GBP)',
    ],
};

function formatValue(label: string, value: string | number) {
    return typeof value === 'number' && label.endsWith('(GBP)')
        ? currency.format(value)
        : formatUkDate(value);
}

function summarize(answer: Answer) {
    const production = answer.findings.find(
        ({ department }) => department === 'production',
    )?.records[0];
    const finance = answer.findings.find(
        ({ department }) => department === 'finance',
    )?.records[0];
    const days = production?.details['Days past due'];
    const variance = finance?.details['Variance (GBP)'];
    const schedule =
        typeof days === 'number' && days > 0
            ? `${answer.job} finished ${days} ${days === 1 ? 'day' : 'days'} late.`
            : '';
    const budget =
        typeof variance === 'number' && variance > 0
            ? `The job ended ${currency.format(variance)} over budget.`
            : '';

    return [schedule, production?.details['Schedule note'], budget]
        .filter(Boolean)
        .join(' ');
}

async function ask() {
    const question = form.question.trim();
    if (!question || form.processing) {
        return;
    }

    form.previous_job = activeJob.value;
    result.value = null;
    form.clearErrors();
    error.value = '';
    try {
        await form.submit(store(), {
            onSuccess: (answer) => {
                result.value = { question, answer };
                activeJob.value = answer.job;
                form.question = '';
            },
            onHttpException: ({ status }) => {
                error.value =
                    {
                        404: 'That manufacturing job could not be found.',
                        429: 'Too many questions. Try again in a minute.',
                        503: 'The local AI model is unavailable. Try again in a moment.',
                    }[status] ??
                    'The job investigation could not finish. Try again.';
            },
        });
    } catch {
        error.value ||= 'The job investigation could not finish. Try again.';
    }
}
</script>

<template>
    <div class="grid gap-6">
        <form
            v-if="available"
            class="grid gap-3 rounded-xl border bg-card p-4 sm:p-6"
            @submit.prevent="ask"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <label :for="questionId" class="font-semibold">{{
                    departmentName ? `Ask ${departmentName}` : `Ask the factory`
                }}</label>
                <span
                    v-if="activeJob"
                    class="rounded-full bg-teal-100 px-2.5 py-1 font-mono text-xs text-teal-900 dark:bg-teal-950 dark:text-teal-200"
                    >{{ activeJob }}</span
                >
            </div>
            <textarea
                :id="questionId"
                v-model="form.question"
                :disabled="form.processing"
                :aria-invalid="Boolean(form.errors.question)"
                maxlength="500"
                rows="2"
                class="w-full resize-y rounded-md border bg-background px-3 py-2 text-sm"
                placeholder="Ask about all jobs, or include a job code for a specific investigation"
            />
            <p
                v-if="form.errors.question || error"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ form.errors.question || error }}
            </p>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-for="example in examples"
                    :key="example"
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="form.processing"
                    @click="form.question = example"
                    >{{ example }}</Button
                >
            </div>
            <Button
                type="submit"
                class="w-fit"
                :disabled="form.processing || !form.question.trim()"
            >
                <Search class="size-4" aria-hidden="true" />
                {{
                    form.processing
                        ? 'Checking job records…'
                        : departmentName
                          ? 'Ask question'
                          : 'Investigate'
                }}
            </Button>
            <QuestionModelActivity :processing="form.processing" />
        </form>
        <p v-else class="text-sm text-muted-foreground">
            The factory MCP service is unavailable in this installation.
        </p>

        <div
            v-if="result"
            aria-live="polite"
            aria-label="Latest investigation result"
            class="grid gap-6"
        >
            <article class="grid gap-4 rounded-xl border bg-card p-4 sm:p-6">
                <header class="grid gap-1">
                    <p class="font-mono text-xs text-muted-foreground">
                        {{ result.answer.job ?? 'Production job register' }}
                    </p>
                    <h2 class="text-lg font-semibold">{{ result.question }}</h2>
                </header>
                <section
                    v-if="result.answer.portfolio"
                    aria-label="Production job results"
                    class="grid gap-3"
                >
                    <p
                        v-if="result.answer.portfolio.mode === 'count'"
                        class="text-base"
                    >
                        There
                        {{ result.answer.portfolio.total === 1 ? 'is' : 'are' }}
                        <strong>{{
                            result.answer.portfolio.total.toLocaleString(
                                'en-GB',
                            )
                        }}</strong>
                        manufacturing
                        {{
                            result.answer.portfolio.total === 1 ? 'job' : 'jobs'
                        }}
                        in the system.
                    </p>
                    <p
                        v-else-if="result.answer.portfolio.mode === 'late'"
                        class="text-sm"
                    >
                        <strong>{{
                            result.answer.portfolio.total.toLocaleString(
                                'en-GB',
                            )
                        }}</strong>
                        {{
                            result.answer.portfolio.total === 1
                                ? 'job finished'
                                : 'jobs finished'
                        }}
                        late.
                        <span
                            v-if="
                                result.answer.portfolio.records.length <
                                result.answer.portfolio.total
                            "
                        >
                            Showing the
                            {{ result.answer.portfolio.records.length }} most
                            recently completed.
                        </span>
                    </p>
                    <p
                        v-if="result.answer.portfolio.missing_jobs.length"
                        class="text-sm text-muted-foreground"
                    >
                        No records found for
                        {{ result.answer.portfolio.missing_jobs.join(', ') }}.
                    </p>
                    <div
                        v-if="result.answer.portfolio.records.length"
                        class="overflow-x-auto rounded-lg border"
                    >
                        <table class="w-full min-w-[36rem] text-left text-sm">
                            <thead class="bg-muted/60">
                                <tr>
                                    <th scope="col" class="p-3">Job</th>
                                    <th scope="col" class="p-3">Status</th>
                                    <th scope="col" class="p-3">Due</th>
                                    <th scope="col" class="p-3">Completed</th>
                                    <th scope="col" class="p-3">
                                        Planned hours
                                    </th>
                                    <th scope="col" class="p-3">
                                        Actual hours
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr
                                    v-for="record in result.answer.portfolio
                                        .records"
                                    :key="record.code"
                                >
                                    <td class="p-3">
                                        <Link
                                            :href="
                                                showRecord('production', {
                                                    query: {
                                                        record: record.code,
                                                    },
                                                })
                                            "
                                            class="font-medium text-emerald-800 underline underline-offset-2 dark:text-emerald-300"
                                            >{{ record.code }}</Link
                                        >
                                        <span
                                            class="block text-xs text-muted-foreground"
                                            >{{ record.title }}</span
                                        >
                                    </td>
                                    <td class="p-3">{{ record.status }}</td>
                                    <td class="p-3 whitespace-nowrap">
                                        {{ formatUkDate(record.due_on) }}
                                    </td>
                                    <td class="p-3 whitespace-nowrap">
                                        {{ formatUkDate(record.completed_on) }}
                                    </td>
                                    <td class="p-3">
                                        {{ record.planned_hours }}
                                    </td>
                                    <td class="p-3">
                                        {{ record.actual_hours }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <Link
                        :href="showRecord('production')"
                        class="w-fit text-sm font-medium text-emerald-800 underline underline-offset-2 dark:text-emerald-300"
                        >Browse the production job register</Link
                    >
                </section>
                <p
                    v-if="
                        ['overview', 'schedule'].includes(result.answer.scope)
                    "
                    class="text-sm leading-relaxed"
                >
                    {{ summarize(result.answer) }}
                </p>
                <div
                    v-if="result.answer.findings.length"
                    class="grid gap-3 md:grid-cols-2"
                >
                    <section
                        v-for="finding in result.answer.findings"
                        :key="finding.department"
                        class="grid content-start gap-3 rounded-lg border bg-background p-4"
                    >
                        <h3 class="font-semibold">{{ finding.name }}</h3>
                        <p
                            v-if="finding.status === 'restricted'"
                            class="text-sm text-muted-foreground"
                        >
                            Your account cannot access this department’s
                            records.
                        </p>
                        <p
                            v-else-if="finding.status === 'unavailable'"
                            class="text-sm text-muted-foreground"
                        >
                            This department could not be reached.
                        </p>
                        <p
                            v-else-if="!finding.records.length"
                            class="text-sm text-muted-foreground"
                        >
                            No linked records were found.
                        </p>
                        <div
                            v-for="record in finding.records"
                            :key="record.code"
                            class="grid gap-3 border-t pt-3 text-sm"
                        >
                            <div class="grid gap-1">
                                <span class="font-medium"
                                    >{{ record.title }} ·
                                    {{ record.status }}</span
                                >
                            </div>
                            <dl class="grid gap-2 sm:grid-cols-2">
                                <template
                                    v-for="label in headlineFields[
                                        finding.department
                                    ]"
                                    :key="label"
                                >
                                    <div
                                        v-if="
                                            record.details[label] !== undefined
                                        "
                                    >
                                        <dt
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ label }}
                                        </dt>
                                        <dd>
                                            {{
                                                formatValue(
                                                    label,
                                                    record.details[label],
                                                )
                                            }}
                                        </dd>
                                    </div>
                                </template>
                            </dl>
                            <details
                                v-if="finding.department === 'finance'"
                                class="text-sm"
                            >
                                <summary
                                    class="cursor-pointer text-muted-foreground"
                                >
                                    Cost breakdown
                                </summary>
                                <dl class="mt-2 grid gap-2 sm:grid-cols-2">
                                    <div
                                        v-for="label in [
                                            'Material (GBP)',
                                            'Labour excluding rework (GBP)',
                                            'Rework (GBP)',
                                        ]"
                                        :key="label"
                                    >
                                        <dt
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ label }}
                                        </dt>
                                        <dd>
                                            {{
                                                formatValue(
                                                    label,
                                                    record.details[label],
                                                )
                                            }}
                                        </dd>
                                    </div>
                                </dl>
                            </details>
                            <Link
                                :href="
                                    showRecord(finding.department, {
                                        query: { record: record.code },
                                    })
                                "
                                class="inline-flex w-fit items-center gap-1 font-medium text-teal-700 underline underline-offset-2 dark:text-teal-300"
                            >
                                {{ record.code }}
                                <ArrowUpRight
                                    class="size-3"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>
                    </section>
                </div>
            </article>
        </div>
    </div>
</template>
