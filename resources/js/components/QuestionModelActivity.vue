<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { useIntervalFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import OllamaModelSwitcher from '@/components/OllamaModelSwitcher.vue';

const props = defineProps<{ processing: boolean }>();
const page = usePage();
const startedAt = ref(0);
const elapsed = ref(0);
const modelAtStart = ref<string | null>(null);

const { pause, resume } = useIntervalFn(
    () => {
        elapsed.value = Math.floor((Date.now() - startedAt.value) / 1000);
    },
    1000,
    { immediate: false },
);

watch(
    () => props.processing,
    (processing) => {
        if (processing) {
            startedAt.value = Date.now();
            elapsed.value = 0;
            modelAtStart.value = page.props.activeOllamaModel;
            resume();
        } else {
            pause();
        }
    },
);
</script>

<template>
    <div class="grid gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <OllamaModelSwitcher :disabled="processing" />
            <span v-if="!processing" class="text-xs text-muted-foreground"
                >Click to choose the model for your questions.</span
            >
        </div>
        <div
            v-if="processing"
            class="grid gap-2 rounded-lg border bg-muted/40 p-3"
        >
            <div class="flex flex-wrap items-baseline justify-between gap-1">
                <p role="status" class="text-sm font-medium">
                    Waiting for an answer
                </p>
                <span
                    aria-hidden="true"
                    class="font-mono text-xs text-muted-foreground"
                    >{{ elapsed }}s elapsed</span
                >
            </div>
            <progress
                aria-label="Question in progress"
                class="h-2 w-full accent-emerald-600"
            />
            <p v-if="modelAtStart" class="text-xs text-muted-foreground">
                Selected model:
                <span class="font-mono">{{ modelAtStart }}</span>. The first
                question can take longer while Ollama loads the model.
            </p>
        </div>
    </div>
</template>
