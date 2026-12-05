<script setup lang="ts">
import { Link, useHttp } from '@inertiajs/vue3';
import { ArrowUpRight, MessageSquare } from '@lucide/vue';
import { computed, ref } from 'vue';
import QuestionModelActivity from '@/components/QuestionModelActivity.vue';
import { Button } from '@/components/ui/button';
import { formatUkDate } from '@/lib/utils';
import { show } from '@/routes/agents';
import { store } from '@/routes/departments/questions';

type Answer = {
    mode: string;
    from: string | null;
    to: string | null;
    total: number;
    groups: { service: string; minutes: number }[];
    records: {
        code: string;
        title: string;
        status: string;
        recorded_on: string;
        details: Record<string, string | number>;
    }[];
};

const props = defineProps<{
    agent: string;
    name: string;
    starterQuestion: string;
}>();
const additionalExamples: Record<string, string> = {
    hr: 'Show the training records for EMP-001.',
    it: 'Which IT incidents are still open?',
    documents: 'Show the approved revision of drawing DRW-8849.',
};
const examples = computed(() => [
    props.starterQuestion,
    additionalExamples[props.agent],
]);
const labels: Record<string, string[]> = {
    hr: ['Employee', 'Shift', 'Expires on'],
    it: ['Service', 'Minutes interrupted', 'Recovery'],
    documents: ['Drawing', 'Current revision', 'Approval', 'Instruction'],
};
const form = useHttp<{ question: string }, Answer>({ question: '' });
const answer = ref<Answer | null>(null);
const error = ref('');

async function ask() {
    if (!form.question.trim() || form.processing) {
        return;
    }

    answer.value = null;
    error.value = '';
    form.clearErrors();

    try {
        await form.submit(store(props.agent), {
            onSuccess: (result) => {
                answer.value = result;
            },
            onHttpException: ({ status }) => {
                if (status === 503) {
                    error.value =
                        'The local AI model is unavailable. Try again in a moment.';
                } else if (status === 429) {
                    error.value = 'Too many questions. Try again in a minute.';
                }
            },
        });
    } catch {
        error.value ||=
            'The department could not answer the question. Try again.';
    }
}
</script>

<template>
    <section
        aria-labelledby="department-questions"
        class="grid gap-4 rounded-xl border bg-card p-4 sm:p-6"
    >
        <h2
            id="department-questions"
            class="flex items-center gap-2 font-semibold"
        >
            <MessageSquare class="size-5 text-teal-600" aria-hidden="true" />
            Ask {{ name }}
        </h2>
        <form class="grid gap-3" @submit.prevent="ask">
            <label for="department-question" class="sr-only"
                >Question for {{ name }}</label
            >
            <textarea
                id="department-question"
                v-model="form.question"
                :disabled="form.processing"
                :aria-invalid="Boolean(form.errors.question)"
                maxlength="500"
                rows="2"
                placeholder="Enter a question or choose a starter"
                class="w-full resize-y rounded-md border bg-background px-3 py-2 text-sm"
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
                    class="h-auto max-w-full text-left whitespace-normal"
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
                {{ form.processing ? 'Checking records…' : `Ask ${name}` }}
            </Button>
            <QuestionModelActivity :processing="form.processing" />
        </form>

        <div
            v-if="answer"
            aria-live="polite"
            class="grid gap-4 rounded-lg border bg-muted/40 p-4"
        >
            <div class="grid gap-1">
                <p class="text-sm font-semibold">
                    <template v-if="answer.total === 0"
                        >No matching records.</template
                    >
                    <template v-else-if="answer.mode === 'expiry'"
                        >{{ answer.total }} training
                        {{
                            answer.total === 1
                                ? 'record expires'
                                : 'records expire'
                        }}
                        in this window.</template
                    >
                    <template v-else-if="answer.mode === 'downtime'"
                        >Recorded downtime by service</template
                    >
                    <template v-else
                        >{{ answer.total }} matching
                        {{
                            answer.total === 1 ? 'record' : 'records'
                        }}.</template
                    >
                </p>
                <p
                    v-if="answer.from && answer.to"
                    class="text-xs text-muted-foreground"
                >
                    {{ formatUkDate(answer.from) }} to
                    {{ formatUkDate(answer.to) }}
                </p>
            </div>
            <ol v-if="answer.groups.length" class="grid gap-1 text-sm">
                <li v-for="group in answer.groups" :key="group.service">
                    {{ group.service }} · {{ group.minutes }} minutes
                </li>
            </ol>
            <div v-if="answer.records.length" class="grid gap-2">
                <h3 class="text-xs font-semibold">
                    Source records<span
                        v-if="answer.records.length < answer.total"
                    >
                        · Showing {{ answer.records.length }} of
                        {{ answer.total }}</span
                    >
                </h3>
                <ul class="divide-y rounded-md border bg-background px-3">
                    <li
                        v-for="record in answer.records"
                        :key="record.code"
                        class="grid gap-2 py-3 text-sm"
                    >
                        <div
                            class="flex flex-wrap items-baseline gap-x-3 gap-y-1"
                        >
                            <Link
                                :href="
                                    show(agent, {
                                        query: { record: record.code },
                                    })
                                "
                                class="inline-flex items-center gap-1 font-medium text-teal-700 underline underline-offset-2 dark:text-teal-300"
                            >
                                {{ record.code }}
                                <ArrowUpRight
                                    class="size-3"
                                    aria-hidden="true"
                                />
                            </Link>
                            <span>{{ record.title }}</span>
                            <span class="text-xs text-muted-foreground"
                                >{{ record.status }} ·
                                {{ formatUkDate(record.recorded_on) }}</span
                            >
                        </div>
                        <dl class="flex flex-wrap gap-x-5 gap-y-2">
                            <template
                                v-for="label in labels[agent]"
                                :key="label"
                            >
                                <div v-if="record.details[label] !== undefined">
                                    <dt class="text-xs text-muted-foreground">
                                        {{ label }}
                                    </dt>
                                    <dd>
                                        {{
                                            formatUkDate(record.details[label])
                                        }}
                                    </dd>
                                </div>
                            </template>
                        </dl>
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>
