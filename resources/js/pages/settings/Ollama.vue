<script setup lang="ts">
import { Head, router, useHttp } from '@inertiajs/vue3';
import { Download, RefreshCw, Server } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { edit, importMethod, update } from '@/routes/ollama';

type Model = { name: string; size: number | null; parameters: string | null };
type ImportEvent = {
    status?: string;
    error?: string;
    completed?: number | null;
    total?: number | null;
};

const props = defineProps<{
    activeModel: string;
    models: Model[] | null;
    factoryReady: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Ollama models', href: edit() }] },
});

const active = ref(props.activeModel);
const selection = useHttp<{ model: string }, { activeModel: string }>({
    model: props.activeModel,
});
const modelName = ref('');
const importStatus = ref('');
const importError = ref('');
const selectionStatus = ref('');
const selectionError = ref('');
const progress = ref<number | null>(null);
const importing = ref(false);
let download: AbortController | null = null;
const isCurrentInstalled = computed(() =>
    props.models?.some(({ name }) => name === active.value),
);

watch(
    () => props.activeModel,
    (model) => {
        active.value = model;
        selection.model = model;
    },
);

function modelLabel(model: Model) {
    const size = model.size
        ? `${(model.size / 1_000_000_000).toFixed(1)} GB`
        : '';
    return [model.name, model.parameters, size].filter(Boolean).join(' · ');
}

async function save() {
    selectionStatus.value = '';
    selectionError.value = '';
    selection.clearErrors();
    try {
        await selection.submit(update(), {
            onSuccess: ({ activeModel }) => {
                active.value = activeModel;
                selectionStatus.value = 'Active model updated.';
                router.reload({ only: ['activeOllamaModel'] });
            },
            onHttpException: ({ status }) => {
                if (status === 503) {
                    selectionError.value =
                        'Ollama is unavailable. Refresh the model list and try again.';
                }
            },
        });
    } catch {
        selectionError.value ||= 'The model could not be activated.';
    }
}

function readEvent(line: string) {
    if (!line.trim()) {
        return false;
    }
    const event = JSON.parse(line) as ImportEvent;
    if (event.error) {
        throw new Error(event.error);
    }

    importStatus.value =
        event.status === 'success'
            ? 'Import complete. Choose the model above to activate it.'
            : (event.status ?? '');
    progress.value =
        event.total && typeof event.completed === 'number'
            ? Math.min(100, Math.floor((event.completed / event.total) * 100))
            : null;
    return event.status === 'success';
}

async function importModel() {
    if (!modelName.value.trim() || importing.value) {
        return;
    }

    const cookie = document.cookie
        .split('; ')
        .find((entry) => entry.startsWith('XSRF-TOKEN='));
    if (!cookie) {
        importError.value = 'Refresh this page before starting an import.';
        return;
    }

    importing.value = true;
    importStatus.value = 'Starting import…';
    importError.value = '';
    progress.value = null;
    download = new AbortController();

    try {
        const route = importMethod();
        const response = await fetch(route.url, {
            method: route.method,
            signal: download.signal,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(
                    cookie.slice('XSRF-TOKEN='.length),
                ),
            },
            body: JSON.stringify({ model: modelName.value.trim() }),
        });

        if (!response.ok || !response.body) {
            const failure = await response.json().catch(() => null);
            throw new Error(
                failure?.errors?.model?.[0] ??
                    'The import could not be started. Try again.',
            );
        }

        const reader = response.body
            .pipeThrough(new TextDecoderStream())
            .getReader();
        let buffer = '';
        let finished = false;
        try {
            while (!finished) {
                const { value, done } = await reader.read();
                if (done) {
                    finished = readEvent(buffer);
                    break;
                }
                const lines = (buffer + value).split('\n');
                buffer = lines.pop() ?? '';
                for (const line of lines) {
                    finished = readEvent(line);
                    if (finished) {
                        break;
                    }
                }
            }
        } finally {
            await reader.cancel().catch(() => undefined);
        }

        if (!finished) {
            throw new Error(
                'Ollama did not confirm completion. Refresh the model list before retrying.',
            );
        }

        modelName.value = '';
        router.reload({ only: ['models'] });
    } catch (error) {
        importStatus.value = '';
        importError.value =
            error instanceof Error
                ? error.message
                : 'The import did not finish.';
    } finally {
        importing.value = false;
        download = null;
    }
}

onBeforeUnmount(() => download?.abort());
</script>

<template>
    <main class="grid gap-6">
        <Head title="Ollama models" />
        <Heading
            variant="small"
            title="Ollama models"
            description="Manage installed models and set the factory default. People can choose a different model for their own questions."
        />

        <section
            aria-labelledby="active-model"
            class="grid gap-4 rounded-xl border bg-card p-5"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2
                    id="active-model"
                    class="flex items-center gap-2 font-semibold"
                >
                    <Server class="size-4" aria-hidden="true" /> Factory default
                </h2>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    :disabled="importing || selection.processing"
                    @click="router.reload({ only: ['models'] })"
                >
                    <RefreshCw class="size-4" aria-hidden="true" /> Refresh
                </Button>
            </div>
            <p class="w-fit rounded bg-muted px-2 py-1 font-mono text-sm">
                {{ active }}
            </p>
            <p
                v-if="models === null"
                role="status"
                class="text-sm text-muted-foreground"
            >
                Could not connect to Ollama. Start the local service and refresh
                the list.
            </p>
            <p
                v-else-if="!isCurrentInstalled"
                role="status"
                class="text-sm text-muted-foreground"
            >
                The active model is missing from Ollama. Import it or select an
                installed model.
            </p>
            <p v-if="!factoryReady" class="text-sm text-muted-foreground">
                The factory data must be seeded before a model can be activated.
            </p>
            <form
                v-if="models?.length && factoryReady"
                class="grid gap-2"
                @submit.prevent="save"
            >
                <label for="installed-model" class="text-sm font-medium"
                    >Installed models</label
                >
                <select
                    id="installed-model"
                    v-model="selection.model"
                    class="w-full rounded-md border bg-background px-3 py-2 text-sm"
                    :disabled="selection.processing || importing"
                >
                    <option v-if="!isCurrentInstalled" :value="active" disabled>
                        Choose a model
                    </option>
                    <option
                        v-for="model in models"
                        :key="model.name"
                        :value="model.name"
                    >
                        {{ modelLabel(model) }}
                    </option>
                </select>
                <p
                    v-if="selection.errors.model || selectionError"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ selection.errors.model || selectionError }}
                </p>
                <p
                    v-if="selectionStatus"
                    role="status"
                    class="text-sm text-teal-700 dark:text-teal-300"
                >
                    {{ selectionStatus }}
                </p>
                <Button
                    type="submit"
                    class="w-fit"
                    :disabled="
                        !selection.model ||
                        selection.model === active ||
                        selection.processing ||
                        importing
                    "
                >
                    {{
                        selection.processing
                            ? 'Checking model…'
                            : 'Use this model'
                    }}
                </Button>
            </form>
        </section>

        <section
            aria-labelledby="import-model"
            class="grid gap-4 rounded-xl border bg-card p-5"
        >
            <div class="grid gap-1">
                <h2
                    id="import-model"
                    class="flex items-center gap-2 font-semibold"
                >
                    <Download class="size-4" aria-hidden="true" /> Import a
                    model
                </h2>
                <p class="text-sm text-muted-foreground">
                    Download a model to this Ollama installation by its registry
                    name. Leave this page open until the download finishes.
                </p>
            </div>
            <form class="grid gap-2" @submit.prevent="importModel">
                <label for="model-name" class="text-sm font-medium"
                    >Ollama model name</label
                >
                <input
                    id="model-name"
                    v-model="modelName"
                    type="text"
                    placeholder="e.g. llama3.2:3b"
                    maxlength="160"
                    autocomplete="off"
                    spellcheck="false"
                    :disabled="importing"
                    class="w-full rounded-md border bg-background px-3 py-2 text-sm"
                />
                <p
                    v-if="importError"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ importError }}
                </p>
                <p
                    v-if="importStatus"
                    role="status"
                    class="text-sm break-all text-muted-foreground"
                >
                    {{ importStatus }}
                </p>
                <progress
                    v-if="progress !== null"
                    class="w-full accent-teal-600"
                    :value="progress"
                    max="100"
                    aria-label="Current download layer progress"
                />
                <Button
                    type="submit"
                    variant="outline"
                    class="w-fit"
                    :disabled="
                        importing || selection.processing || !modelName.trim()
                    "
                >
                    {{ importing ? 'Importing…' : 'Import model' }}
                </Button>
            </form>
        </section>
    </main>
</template>
