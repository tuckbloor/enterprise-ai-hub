<script setup lang="ts">
import { Link, useHttp } from '@inertiajs/vue3';
import { ArrowUpRight, MessageSquare } from '@lucide/vue';
import { ref } from 'vue';
import QuestionModelActivity from '@/components/QuestionModelActivity.vue';
import { Button } from '@/components/ui/button';
import { formatUkDate } from '@/lib/utils';
import { show } from '@/routes/agents';
import { store } from '@/routes/purchasing/questions';

type Answer = {
    mode: 'orders' | 'late' | 'value';
    reference: string | null;
    from: string | null;
    to: string | null;
    order_count: number;
    late_count: number;
    order_value_gbp: number;
    evidence_count: number;
    evidence: {
        code: string;
        supplier_name: string;
        received_on: string;
        days_late: number;
        value_gbp: number;
    }[];
    suppliers: { code: string; name: string; late_orders: number }[];
};

const props = defineProps<{ starterQuestion: string }>();
const examples = [
    'Was the material for JOB-1042 delivered late?',
    props.starterQuestion,
    'What was the total purchase order value for SUP-014?',
];

const form = useHttp<{ question: string }, Answer>({ question: '' });
const answer = ref<Answer | null>(null);
const error = ref('');
const currency = new Intl.NumberFormat('en-GB', {
    style: 'currency',
    currency: 'GBP',
    maximumFractionDigits: 0,
});

async function ask() {
    if (!form.question.trim() || form.processing) {
        return;
    }

    answer.value = null;
    error.value = '';
    form.clearErrors();

    try {
        await form.submit(store(), {
            onSuccess: (result) => {
                answer.value = result;
            },
            onHttpException: (response) => {
                if (response.status === 503) {
                    error.value =
                        'The local AI model is unavailable. Try again in a moment.';
                } else if (response.status === 429) {
                    error.value =
                        'Too many questions in a short time. Try again in a minute.';
                } else if ([401, 419].includes(response.status)) {
                    error.value =
                        'Your session expired. Refresh the page and sign in again.';
                }
            },
        });
    } catch {
        error.value ||= 'Purchasing could not answer the question. Try again.';
    }
}
</script>

<template>
    <section
        aria-labelledby="purchasing-question"
        class="grid gap-4 rounded-xl border bg-card p-4 sm:p-6"
    >
        <div class="flex gap-3">
            <MessageSquare
                class="mt-0.5 size-5 shrink-0 text-teal-600"
                aria-hidden="true"
            />
            <div>
                <h2 id="purchasing-question" class="font-semibold">
                    Ask Purchasing
                </h2>
                <p class="text-sm text-muted-foreground">
                    Ask about orders, late deliveries or purchase order value.
                    Answers use the factory’s demo records.
                </p>
            </div>
        </div>

        <form class="grid gap-3" @submit.prevent="ask">
            <label for="purchase-question" class="sr-only"
                >Purchasing question</label
            >
            <textarea
                id="purchase-question"
                v-model="form.question"
                :disabled="form.processing"
                :aria-invalid="Boolean(form.errors.question)"
                maxlength="500"
                rows="2"
                placeholder="Enter a purchasing question"
                class="w-full resize-y rounded-md border bg-background px-3 py-2 text-sm"
            />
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
                >
                    {{ example }}
                </Button>
            </div>
            <Button
                type="submit"
                class="w-fit"
                :disabled="form.processing || !form.question.trim()"
            >
                {{
                    form.processing
                        ? 'Checking purchase orders…'
                        : 'Ask Purchasing'
                }}
            </Button>
            <QuestionModelActivity :processing="form.processing" />
        </form>

        <p
            v-if="form.errors.question || error"
            role="alert"
            class="text-sm text-destructive"
        >
            {{ form.errors.question || error }}
        </p>

        <div
            v-if="answer"
            aria-live="polite"
            class="grid gap-3 rounded-lg border bg-muted/40 p-4"
        >
            <p class="text-sm font-semibold">
                <template v-if="answer.order_count === 0"
                    >No purchase orders matched.</template
                >
                <template v-else-if="answer.mode === 'value'">
                    {{ currency.format(answer.order_value_gbp) }} in total order
                    value across {{ answer.order_count }} matching orders.
                </template>
                <template
                    v-else-if="
                        answer.order_count === 1 && answer.mode === 'orders'
                    "
                >
                    <template v-if="answer.late_count">
                        {{ answer.evidence[0].code }} arrived
                        {{ answer.evidence[0].days_late }} days late.
                    </template>
                    <template v-else
                        >{{ answer.evidence[0].code }} arrived on
                        time.</template
                    >
                </template>
                <template v-else>
                    {{ answer.late_count }} of {{ answer.order_count }} matching
                    orders arrived late.
                </template>
            </p>
            <p
                v-if="answer.reference || answer.from || answer.to"
                class="text-xs text-muted-foreground"
            >
                <span v-if="answer.reference" class="mr-3">{{
                    answer.reference
                }}</span>
                <span v-if="answer.from"
                    >Received from {{ formatUkDate(answer.from) }}
                </span>
                <span v-if="answer.to"
                    >{{ answer.from ? 'through' : 'Received by' }}
                    {{ formatUkDate(answer.to) }}</span
                >
            </p>
            <ul v-if="answer.suppliers.length" class="grid gap-1 text-sm">
                <li v-for="supplier in answer.suppliers" :key="supplier.code">
                    {{ supplier.name }} ({{ supplier.code }}) ·
                    {{ supplier.late_orders }} late
                </li>
            </ul>
            <div v-if="answer.evidence.length" class="grid gap-2">
                <h3 class="text-xs font-semibold">
                    Purchase records<span
                        v-if="answer.evidence_count > answer.evidence.length"
                    >
                        · Showing {{ answer.evidence.length }} of
                        {{ answer.evidence_count }}</span
                    >
                </h3>
                <ul class="divide-y rounded-md border bg-background px-3">
                    <li
                        v-for="order in answer.evidence"
                        :key="order.code"
                        class="flex flex-wrap items-baseline gap-x-3 gap-y-1 py-2 text-sm"
                    >
                        <Link
                            :href="
                                show('purchasing', {
                                    query: { record: order.code },
                                })
                            "
                            class="inline-flex items-center gap-1 font-medium text-teal-700 underline underline-offset-2 dark:text-teal-300"
                        >
                            {{ order.code }}
                            <ArrowUpRight class="size-3" aria-hidden="true" />
                        </Link>
                        <span>{{ order.supplier_name }}</span>
                        <span class="text-xs text-muted-foreground"
                            >Received {{ formatUkDate(order.received_on) }} ·
                            {{
                                order.days_late
                                    ? `${order.days_late} days late`
                                    : 'On time'
                            }}
                            · {{ currency.format(order.value_gbp) }}</span
                        >
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>
