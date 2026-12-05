<script setup lang="ts">
import { Link, router, useHttp, usePage } from '@inertiajs/vue3';
import { ChevronDown, Cpu, Settings2 } from '@lucide/vue';
import {
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import { computed, ref, useId, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { catalog, edit, preference } from '@/routes/ollama';

defineProps<{ disabled?: boolean }>();

type Catalog = {
    preferredModel: string | null;
    defaultModel: string;
    models: { name: string }[];
};
const page = usePage();
const modelSelectId = useId();
const open = ref(false);
const loaded = ref<Catalog | null>(null);
const message = ref('');
const error = ref('');
const activeModel = computed(() => page.props.activeOllamaModel);
const list = useHttp<Record<string, never>, Catalog>({});
const selection = useHttp<{ model: string | null }, { activeModel: string }>({
    model: null,
});

async function loadModels() {
    if (list.processing || selection.processing) {
        return;
    }

    loaded.value = null;
    error.value = '';
    selection.clearErrors();

    try {
        loaded.value = await list.submit(catalog());
        selection.model = loaded.value.preferredModel;
    } catch {
        error.value = 'Could not load installed models from Ollama.';
    }
}

watch(open, (visible) => {
    if (visible) {
        void loadModels();
    }
});

async function save() {
    error.value = '';
    message.value = '';
    selection.clearErrors();

    try {
        await selection.submit(preference(), {
            onSuccess: ({ activeModel }) => {
                message.value = `${activeModel} is now active.`;
                open.value = false;
                router.reload({ only: ['activeOllamaModel'] });
            },
        });
    } catch {
        error.value =
            'The model could not be selected. Check that Ollama is running and try again.';
    }
}
</script>

<template>
    <PopoverRoot v-model:open="open">
        <PopoverTrigger as-child>
            <button
                type="button"
                :disabled="disabled"
                aria-label="Choose Ollama model"
                class="flex max-w-48 min-w-0 items-center gap-2 rounded-lg border bg-card px-2.5 py-2 text-sm font-medium shadow-xs transition-colors enabled:hover:border-emerald-600 disabled:opacity-70 sm:max-w-72 sm:px-3"
            >
                <Cpu
                    class="size-4 shrink-0 text-emerald-700 dark:text-emerald-400"
                    aria-hidden="true"
                />
                <span class="grid min-w-0 gap-0.5 text-left">
                    <span class="text-[11px] font-semibold">Ollama model</span>
                    <span
                        class="truncate font-mono text-xs text-muted-foreground"
                        >{{ activeModel ?? 'Choose model' }}</span
                    >
                </span>
                <ChevronDown
                    class="size-3.5 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
            </button>
        </PopoverTrigger>
        <PopoverPortal>
            <PopoverContent
                align="end"
                :side-offset="8"
                :collision-padding="12"
                aria-label="Switch Ollama model"
                class="z-50 grid w-80 max-w-[calc(100vw-1.5rem)] gap-3 rounded-xl border bg-popover p-4 text-popover-foreground shadow-lg"
            >
                <div>
                    <h2 class="text-sm font-semibold">
                        Choose your Ollama model
                    </h2>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Applies to your questions across all departments.
                    </p>
                </div>
                <p
                    v-if="list.processing"
                    role="status"
                    class="text-sm text-muted-foreground"
                >
                    Loading installed models…
                </p>
                <p
                    v-if="error || selection.errors.model"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ error || selection.errors.model }}
                </p>
                <p
                    v-if="loaded && !loaded.models.length"
                    class="text-sm text-muted-foreground"
                >
                    No models are installed. Ask a factory manager to import
                    one.
                </p>
                <form
                    v-if="
                        loaded &&
                        (loaded.models.length || loaded.preferredModel)
                    "
                    class="grid gap-2"
                    @submit.prevent="save"
                >
                    <label :for="modelSelectId" class="text-xs font-medium"
                        >Installed models</label
                    >
                    <select
                        :id="modelSelectId"
                        v-model="selection.model"
                        :disabled="selection.processing"
                        class="w-full min-w-0 rounded-md border bg-background p-2 text-sm"
                    >
                        <option :value="null">
                            Factory default ({{ loaded.defaultModel }})
                        </option>
                        <option
                            v-if="
                                loaded.preferredModel &&
                                !loaded.models.some(
                                    (model) =>
                                        model.name === loaded?.preferredModel,
                                )
                            "
                            :value="loaded.preferredModel"
                            disabled
                        >
                            {{ loaded.preferredModel }} (unavailable)
                        </option>
                        <option
                            v-for="model in loaded.models"
                            :key="model.name"
                            :value="model.name"
                        >
                            {{ model.name }}
                        </option>
                    </select>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="
                            selection.processing ||
                            selection.model === loaded.preferredModel
                        "
                    >
                        {{
                            selection.processing
                                ? 'Checking model…'
                                : 'Use this model'
                        }}
                    </Button>
                </form>
                <Link
                    v-if="page.props.auth.canManageOllama"
                    :href="edit()"
                    class="inline-flex items-center gap-2 border-t pt-3 text-xs font-semibold text-emerald-800 hover:underline dark:text-emerald-300"
                    @click="open = false"
                >
                    <Settings2 class="size-3.5" aria-hidden="true" /> Manage and
                    import models
                </Link>
            </PopoverContent>
        </PopoverPortal>
        <span class="sr-only" role="status">{{ message }}</span>
    </PopoverRoot>
</template>
