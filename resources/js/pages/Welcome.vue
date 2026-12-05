<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowDownRight,
    ArrowRight,
    Factory,
    FileSearch,
    Layers,
    ShieldCheck,
} from '@lucide/vue';
import { computed } from 'vue';
import { dashboard, login, register } from '@/routes';
import { show as investigate } from '@/routes/investigation';

const page = usePage();
const signedIn = computed(() => Boolean(page.props.auth.user));
const example = 'Why is JOB-1042 late and over budget?';
const features = [
    {
        icon: Layers,
        title: 'Eight department agents',
        text: 'Ask about purchasing, maintenance, quality, production, finance, HR, IT or documents.',
    },
    {
        icon: FileSearch,
        title: 'Evidence you can open',
        text: 'Trace the answer back to the relevant purchase order, work order, cost report or approved document.',
    },
    {
        icon: ShieldCheck,
        title: 'Department access',
        text: 'Managers can review Finance and HR records. Staff see answers based on the records they can access.',
    },
];
</script>

<template>
    <div class="min-h-screen bg-[#f7f8f3] text-[#142720]">
        <Head title="Factory intelligence" />

        <header class="border-b border-[#dce3d9]">
            <nav
                aria-label="Main navigation"
                class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-5 py-4 sm:px-9"
            >
                <span
                    class="inline-flex items-center gap-2.5 text-sm font-semibold tracking-tight"
                >
                    <span
                        class="grid size-9 place-items-center rounded-full bg-[#173b31] text-[#caf677]"
                    >
                        <Factory class="size-4" aria-hidden="true" />
                    </span>
                    Enterprise AI Hub
                </span>
                <div class="flex items-center gap-4 text-sm sm:gap-7">
                    <a
                        href="#workflow"
                        class="hidden font-medium text-[#4a5c52] hover:text-[#142720] sm:inline"
                        >How it works</a
                    >
                    <Link
                        :href="signedIn ? dashboard() : login()"
                        class="inline-flex items-center gap-2 rounded-full border border-[#b6c4b8] px-4 py-2 font-semibold hover:bg-[#e4ecde]"
                    >
                        {{ signedIn ? 'Dashboard' : 'Sign in' }}
                        <ArrowRight class="size-4" aria-hidden="true" />
                    </Link>
                </div>
            </nav>
        </header>

        <main>
            <section
                aria-labelledby="hero-title"
                class="mx-auto grid max-w-7xl items-center gap-8 px-5 pt-9 pb-10 sm:px-9 sm:pt-14 lg:grid-cols-[0.9fr_1.1fr] lg:gap-12 lg:pt-18 lg:pb-14"
            >
                <div class="grid justify-items-start gap-5 lg:gap-6">
                    <p class="text-sm font-semibold text-[#466351]">
                        Alder Span Engineering · Fictional factory
                    </p>
                    <h1
                        id="hero-title"
                        class="max-w-xl text-[clamp(2.8rem,6.9vw,5.4rem)] leading-[0.94] font-semibold tracking-[-0.075em]"
                    >
                        Ask your factory<span class="text-[#4c7457]">.</span>
                    </h1>
                    <p
                        class="max-w-md text-base leading-relaxed text-[#4a5c52] sm:text-lg"
                    >
                        Find out what held up a job, which machine stopped or
                        what drove a cost overrun. Ask in plain English and open
                        the factory records behind the answer.
                    </p>
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
                        <Link
                            :href="
                                signedIn
                                    ? investigate({
                                          query: { question: example },
                                      })
                                    : login()
                            "
                            class="inline-flex items-center gap-3 rounded-full bg-[#caf677] px-5 py-3 text-sm font-semibold text-[#172620] ring-1 ring-[#bedf86] transition-colors hover:bg-[#b8ed59]"
                        >
                            {{
                                signedIn
                                    ? 'Investigate a job'
                                    : 'Sign in to the demo'
                            }}
                            <ArrowRight class="size-4" aria-hidden="true" />
                        </Link>
                        <Link
                            v-if="!signedIn && page.props.auth.canRegister"
                            :href="register()"
                            class="text-sm font-semibold text-[#3f5b4a] underline-offset-4 hover:underline"
                            >Create an account</Link
                        >
                    </div>
                </div>

                <figure
                    class="relative isolate overflow-hidden rounded-[1.5rem] bg-[#19362c] sm:rounded-[2rem]"
                >
                    <img
                        src="/factory-floor.jpg"
                        width="1536"
                        height="1024"
                        fetchpriority="high"
                        alt="A fictional precision engineering workshop with CNC machines and a robotic arm"
                        class="aspect-[6/5] w-full object-cover sm:aspect-[3/2] lg:aspect-[6/5]"
                    />
                    <figcaption
                        class="absolute inset-x-0 bottom-0 flex justify-between gap-3 bg-linear-to-t from-black/85 to-transparent px-5 pt-10 pb-5 text-sm font-medium text-white sm:px-7"
                    >
                        <span>Alder Span Engineering</span>
                        <span class="text-[#d4e9d3]">Demo factory</span>
                    </figcaption>
                </figure>
            </section>

            <section
                id="workflow"
                aria-labelledby="workflow-title"
                class="border-y border-[#dce3d9] bg-[#eaf0e5]"
            >
                <div
                    class="mx-auto grid max-w-7xl gap-6 px-5 py-9 sm:px-9 sm:py-12"
                >
                    <h2
                        id="workflow-title"
                        class="text-2xl font-semibold tracking-tight sm:text-3xl"
                    >
                        From question to source records
                    </h2>
                    <div class="grid gap-6 sm:grid-cols-3 sm:gap-8">
                        <article
                            v-for="feature in features"
                            :key="feature.title"
                            class="grid content-start gap-2 border-t border-[#bdccbb] pt-4"
                        >
                            <component
                                :is="feature.icon"
                                class="size-5 text-[#4c7457]"
                                aria-hidden="true"
                            />
                            <h3 class="font-semibold">{{ feature.title }}</h3>
                            <p
                                class="max-w-sm text-sm leading-relaxed text-[#4a5c52]"
                            >
                                {{ feature.text }}
                            </p>
                        </article>
                    </div>
                </div>
            </section>

            <section
                aria-labelledby="example-title"
                class="mx-auto max-w-7xl px-5 py-10 sm:px-9 sm:py-14"
            >
                <div
                    class="grid gap-5 rounded-[1.5rem] bg-[#173b31] p-6 text-white sm:p-9 lg:grid-cols-[1fr_auto] lg:items-center"
                >
                    <div class="grid max-w-2xl gap-2">
                        <p class="text-sm font-medium text-[#caf677]">
                            Example investigation
                        </p>
                        <h2
                            id="example-title"
                            class="text-2xl font-semibold tracking-tight sm:text-3xl"
                        >
                            {{ example }}
                        </h2>
                        <p class="text-sm leading-relaxed text-[#d6e6d9]">
                            Follow the purchase order, machine stoppage and
                            rework report to see how the job finished five days
                            late and £9,800 over budget.
                        </p>
                    </div>
                    <Link
                        :href="
                            signedIn
                                ? investigate({ query: { question: example } })
                                : login()
                        "
                        class="inline-flex w-fit items-center gap-2 rounded-full border border-[#779587] px-4 py-2.5 text-sm font-semibold hover:bg-white/10"
                    >
                        {{
                            signedIn
                                ? 'Open the investigation'
                                : 'Sign in to try it'
                        }}
                        <ArrowDownRight class="size-4" aria-hidden="true" />
                    </Link>
                </div>
            </section>
        </main>
    </div>
</template>
