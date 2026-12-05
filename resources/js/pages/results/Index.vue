<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ChevronRight,
    FileCheck2,
    Gavel,
    Hourglass,
    Megaphone,
    PenLine,
    Radio,
} from '@lucide/vue';
import { useIntervalFn, useNow } from '@vueuse/core';
import { computed, ref } from 'vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import type { ResultsUnit } from '@/components/results/types';
import { countdown, statusTone } from '@/components/results/types';
import { index as resultsIndex, show, transition } from '@/routes/results';

const props = defineProps<{ units: ResultsUnit[] }>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Results desk', href: resultsIndex() }],
    },
});

const now = useNow({ interval: 1000 });
const search = ref('');

// The protest window closes by itself on the server; keep the list fresh.
useIntervalFn(() => router.reload({ only: ['units'] }), 30_000);

const SECTIONS = [
    {
        key: 'sign',
        title: 'Needs sign-off',
        hint: 'Provisional: check the results and sign.',
        icon: PenLine,
        statuses: ['provisional'],
    },
    {
        key: 'protest',
        title: 'Under protest',
        hint: 'Waiting for the Jury of Appeal.',
        icon: Gavel,
        statuses: ['under_protest'],
    },
    {
        key: 'window',
        title: 'Protest window open',
        hint: 'Official. They become final when the window closes.',
        icon: Hourglass,
        statuses: ['official'],
    },
    {
        key: 'publish',
        title: 'Ready to publish',
        hint: 'Final results, not yet on the scoreboard.',
        icon: Megaphone,
        statuses: ['final'],
    },
    {
        key: 'live',
        title: 'In progress',
        hint: 'Officials are still entering results.',
        icon: Radio,
        statuses: ['in_progress', 'awaiting_photo_finish'],
    },
    {
        key: 'published',
        title: 'Published',
        hint: '',
        icon: FileCheck2,
        statuses: ['published'],
    },
] as const;

const sections = computed(() => {
    const term = search.value.trim().toLowerCase();
    const shown = props.units.filter(
        (u) =>
            term === '' ||
            `${u.title} ${u.event.name} ${u.code} ${u.label}`
                .toLowerCase()
                .includes(term),
    );

    return SECTIONS.map((section) => ({
        ...section,
        units: shown.filter((u) =>
            (section.statuses as readonly string[]).includes(u.status),
        ),
    })).filter((section) => section.units.length > 0);
});

const QUICK: Record<string, string> = {
    sign: 'Sign',
    finalise: 'Close window',
    publish: 'Publish',
};

const busy = ref<number | null>(null);

function quick(unit: ResultsUnit, action: string): void {
    router.post(
        transition.url(unit.id),
        { action },
        {
            preserveScroll: true,
            onStart: () => (busy.value = unit.id),
            onFinish: () => (busy.value = null),
        },
    );
}
</script>

<template>
    <Head title="Results desk" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Referees"
            title="Results desk"
            description="Every heat and flight once it starts: sign the provisional results, handle protests and publish."
        />

        <SearchInput
            v-model="search"
            placeholder="Search events"
            class="animate-rise [--i:1] sm:w-72"
        />

        <section
            v-for="(section, s) in sections"
            :key="section.key"
            class="flex flex-col gap-3"
        >
            <div
                class="flex animate-rise items-center gap-2"
                :style="{ '--i': s + 2 }"
            >
                <component :is="section.icon" class="size-4 text-gold" />
                <h2
                    class="text-xs font-semibold tracking-[0.2em] text-muted-foreground uppercase"
                >
                    {{ section.title }}
                </h2>
                <span
                    class="rounded-full bg-muted px-2 text-xs font-semibold tabular"
                    >{{ section.units.length }}</span
                >
                <span
                    v-if="section.hint"
                    class="hidden text-xs text-muted-foreground sm:inline"
                    >· {{ section.hint }}</span
                >
            </div>
            <TransitionGroup
                tag="div"
                class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                move-class="transition duration-500"
                enter-active-class="transition duration-300"
                enter-from-class="opacity-0 scale-95"
            >
                <div
                    v-for="(unit, i) in section.units"
                    :key="unit.id"
                    class="group relative flex animate-rise flex-col overflow-hidden rounded-2xl border bg-card transition duration-300 hover:-translate-y-0.5 hover:border-gold/60 hover:shadow-lg"
                    :style="{ '--i': Math.min(s + i + 2, 10) }"
                >
                    <Link
                        :href="show(unit.id)"
                        class="flex items-center gap-3 bg-ink track-lines p-4 text-white"
                    >
                        <div
                            class="grid size-12 shrink-0 place-items-center rounded-xl bg-gold font-display text-lg font-bold text-ink"
                        >
                            {{ unit.code }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <div
                                class="truncate font-display text-xl leading-tight font-bold"
                            >
                                {{ unit.title }}
                            </div>
                            <div class="truncate text-xs text-gold">
                                {{ unit.label }} · {{ unit.event.name }}
                            </div>
                        </div>
                        <ChevronRight
                            class="size-5 shrink-0 text-white/50 transition group-hover:translate-x-1 group-hover:text-gold"
                        />
                    </Link>
                    <div class="flex items-center gap-2 p-3 text-sm">
                        <span
                            class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                            :class="statusTone[unit.status] ?? 'bg-muted'"
                        >
                            {{ unit.status_label }}
                        </span>
                        <span
                            v-if="
                                unit.status === 'official' && unit.protest_until
                            "
                            class="flex items-center gap-1 text-xs text-muted-foreground tabular"
                        >
                            <Hourglass class="size-3.5" />
                            {{ countdown(unit.protest_until, now) }}
                        </span>
                        <span
                            v-else-if="unit.signed_by"
                            class="truncate text-xs text-muted-foreground"
                            >Signed by {{ unit.signed_by }}</span
                        >
                        <template
                            v-for="action in unit.actions.filter(
                                (a) => QUICK[a],
                            )"
                            :key="action"
                        >
                            <button
                                type="button"
                                :disabled="busy === unit.id"
                                class="ml-auto h-10 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition hover:opacity-90 active:scale-95 disabled:opacity-50"
                                @click="quick(unit, action)"
                            >
                                {{ QUICK[action] }}
                            </button>
                        </template>
                    </div>
                </div>
            </TransitionGroup>
        </section>

        <EmptyState
            v-if="sections.length === 0"
            :icon="FileCheck2"
            title="No results yet"
            description="Heats and flights show here as soon as they start."
        />
    </div>
</template>
