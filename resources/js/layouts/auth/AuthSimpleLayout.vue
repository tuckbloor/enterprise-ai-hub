<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, Factory } from '@lucide/vue';
import { computed } from 'vue';
import { home } from '@/routes';

const props = withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        illustration?: 'login' | 'register' | 'forgot' | 'reset';
    }>(),
    { illustration: 'login' },
);

const photos = {
    login: '/auth-login.jpg',
    register: '/auth-register.jpg',
    forgot: '/auth-forgot.jpg',
    reset: '/auth-reset.jpg',
};

const image = computed(() => photos[props.illustration]);
</script>

<template>
    <main
        class="grid min-h-svh bg-[#f4f6ee] text-[#172c22] lg:grid-cols-[1.03fr_1fr] dark:bg-[#101d17] dark:text-[#eef5e9]"
    >
        <figure
            class="relative isolate order-last mx-4 mb-4 min-h-36 overflow-hidden rounded-2xl bg-[#173b31] sm:mx-7 sm:mb-7 lg:sticky lg:top-0 lg:order-first lg:m-0 lg:h-svh lg:rounded-none"
        >
            <img
                :src="image"
                alt=""
                fetchpriority="high"
                class="absolute inset-0 size-full object-cover object-center lg:object-[50%_45%]"
            />
            <div
                aria-hidden="true"
                class="absolute inset-0 bg-linear-to-t from-[#0b2118]/95 via-[#0b2118]/10 to-transparent"
            ></div>
            <figcaption
                class="relative flex min-h-36 flex-col justify-end gap-1 px-5 pb-4 text-white sm:px-8 sm:pb-6 lg:h-full lg:px-10 lg:pb-10"
            >
                <span class="w-fit text-xs font-medium text-[#d7f88d]"
                    >Fictional factory</span
                >
                <span class="text-lg font-semibold tracking-tight lg:text-3xl"
                    >Alder Span Engineering</span
                >
            </figcaption>
        </figure>

        <div class="flex min-w-0 flex-col px-5 sm:px-9 lg:min-h-svh lg:px-12">
            <header
                class="flex min-h-18 flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-[#dbe3d7] py-3 dark:border-[#304639]"
            >
                <Link
                    :href="home()"
                    class="inline-flex items-center gap-2.5 text-sm font-semibold tracking-tight"
                >
                    <span
                        class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#173b31] text-[#d7f88d] dark:bg-[#d7f88d] dark:text-[#173b31]"
                    >
                        <Factory class="size-4" aria-hidden="true" />
                    </span>
                    Enterprise AI Hub
                </Link>
                <Link
                    :href="home()"
                    class="inline-flex items-center gap-1.5 text-xs font-medium text-[#496153] underline-offset-4 hover:underline dark:text-[#b8cdbd]"
                >
                    <ArrowLeft class="size-3.5" aria-hidden="true" /> Back to
                    home
                </Link>
            </header>

            <section
                aria-labelledby="auth-heading"
                class="mx-auto grid w-full max-w-md flex-1 content-center py-8 sm:py-10"
            >
                <div
                    class="auth-card grid gap-6 rounded-[1.5rem] border border-[#dbe3d7] bg-card p-5 shadow-[0_16px_48px_-34px_#173b3170] sm:p-8 dark:border-[#304639] dark:bg-[#182a20]"
                >
                    <div class="grid gap-2">
                        <h1
                            id="auth-heading"
                            class="text-3xl leading-tight font-semibold tracking-[-0.05em] text-balance sm:text-[2.15rem]"
                        >
                            {{ title }}
                        </h1>
                        <p
                            v-if="description"
                            class="text-sm leading-relaxed text-muted-foreground"
                        >
                            {{ description }}
                        </p>
                    </div>
                    <slot />
                </div>
            </section>
        </div>
    </main>
</template>

<style scoped>
.auth-card {
    --input: #bdccbe;
    --ring: #79a569;
}

:global(.dark .auth-card) {
    --input: #516b58;
    --ring: #b3d982;
}

.auth-card :deep([data-slot='input']) {
    min-height: 2.75rem;
    border-radius: 0.65rem;
}

.auth-card :deep([data-slot='button'][type='submit']) {
    min-height: 2.75rem;
    border-radius: 0.65rem;
    background-color: #d7f88d;
    color: #172c22;
    font-weight: 650;
}

.auth-card :deep([data-slot='button'][type='submit']:not(:disabled):hover) {
    background-color: #c5ed70;
}
</style>
