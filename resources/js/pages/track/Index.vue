<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ClipboardCheck, Clock, Flag, Timer, Users } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import { formatDate } from '@/lib/format';
import { index as trackIndex, pad } from '@/routes/track';

type Heat = {
    id: number;
    label: string;
    heats: number;
    title: string;
    code: string;
    event: { id: number; name: string };
    scheduled_at: string | null;
    status: string;
    status_label: string;
    athletes: number;
};

const props = defineProps<{
    units: Heat[];
    can: { starter: boolean; timekeeper: boolean; desk: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Track pads', href: trackIndex() }],
    },
});

const OPEN = ['scheduled', 'call_room_open', 'call_room_closed', 'in_progress'];

type Tab = 'open' | 'done';
const tab = ref<Tab>('open');
const search = ref('');

const tabs = computed(() => [
    {
        value: 'open' as Tab,
        label: 'To run',
        count: props.units.filter((u) => OPEN.includes(u.status)).length,
    },
    {
        value: 'done' as Tab,
        label: 'Finished',
        count: props.units.filter((u) => !OPEN.includes(u.status)).length,
    },
]);

const groups = computed(() => {
    const term = search.value.trim().toLowerCase();
    const byEvent = new Map<number, { name: string; units: Heat[] }>();
    for (const unit of props.units) {
        if (OPEN.includes(unit.status) !== (tab.value === 'open')) {
            continue;
        }
        if (
            term !== '' &&
            !`${unit.title} ${unit.event.name} ${unit.code}`
                .toLowerCase()
                .includes(term)
        ) {
            continue;
        }
        const group = byEvent.get(unit.event.id) ?? {
            name: unit.event.name,
            units: [],
        };
        group.units.push(unit);
        byEvent.set(unit.event.id, group);
    }

    return [...byEvent.values()];
});

const roles = computed(() =>
    (
        [
            { value: 'starter', label: 'Starter', icon: Flag },
            { value: 'timekeeper', label: 'Timekeeper', icon: Timer },
            { value: 'desk', label: 'Desk', icon: ClipboardCheck },
        ] as const
    ).filter((r) => props.can[r.value]),
);

function time(iso: string | null): string {
    return iso
        ? `${formatDate(iso, 'short')} · ${iso.slice(11, 16)}`
        : 'Time to be set';
}

const tone: Record<string, string> = {
    in_progress: 'bg-gold text-ink',
    awaiting_photo_finish: 'bg-warning/15 text-warning',
    provisional: 'bg-info/15 text-info',
    official: 'bg-ok/15 text-ok',
    final: 'bg-ok/15 text-ok',
    published: 'bg-ok/15 text-ok',
};
</script>

<template>
    <Head title="Track pads" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Track events"
            title="Track pads"
            description="Pick your heat and your job. Every pad shares one clock with ARENA, so the starter's START starts every timekeeper's watch."
        />

        <div
            class="flex animate-rise flex-col gap-3 [--i:1] sm:flex-row sm:items-center sm:justify-between"
        >
            <SegmentedControl v-model="tab" :options="tabs" />
            <SearchInput
                v-model="search"
                placeholder="Search events"
                class="sm:w-72"
            />
        </div>

        <section
            v-for="(group, g) in groups"
            :key="group.name"
            class="flex flex-col gap-3"
        >
            <h2
                class="animate-rise text-xs font-semibold tracking-[0.2em] text-muted-foreground uppercase"
                :style="{ '--i': g + 2 }"
            >
                {{ group.name }}
            </h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <article
                    v-for="(unit, i) in group.units"
                    :key="unit.id"
                    class="flex animate-rise flex-col overflow-hidden rounded-2xl border bg-card transition duration-300 hover:-translate-y-0.5 hover:border-gold/60 hover:shadow-lg"
                    :style="{ '--i': Math.min(g + i + 2, 10) }"
                >
                    <div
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
                            <div class="text-xs text-gold">
                                {{ unit.label }}
                                <template v-if="unit.heats > 1">
                                    of {{ unit.heats }}</template
                                >
                            </div>
                        </div>
                    </div>
                    <div
                        class="flex items-center gap-4 px-4 pt-3 text-sm text-muted-foreground"
                    >
                        <span class="flex items-center gap-1.5"
                            ><Clock class="size-4" />{{
                                time(unit.scheduled_at)
                            }}</span
                        >
                        <span class="flex items-center gap-1.5"
                            ><Users class="size-4" />{{ unit.athletes }}</span
                        >
                        <span
                            class="ml-auto rounded-full px-2.5 py-0.5 text-xs font-semibold"
                            :class="
                                tone[unit.status] ??
                                'bg-muted text-muted-foreground'
                            "
                        >
                            {{ unit.status_label }}
                        </span>
                    </div>
                    <div class="flex gap-2 p-3">
                        <Link
                            v-for="r in roles"
                            :key="r.value"
                            :href="pad([unit.id, r.value])"
                            class="flex h-12 flex-1 items-center justify-center gap-1.5 rounded-xl border text-sm font-semibold transition hover:border-gold hover:bg-gold/10 active:scale-95"
                        >
                            <component :is="r.icon" class="size-4" />
                            {{ r.label }}
                        </Link>
                    </div>
                </article>
            </div>
        </section>

        <EmptyState
            v-if="groups.length === 0"
            :icon="Timer"
            :title="tab === 'open' ? 'No heats to run' : 'Nothing finished yet'"
            :description="
                tab === 'open'
                    ? 'Track events appear here once their heats are seeded.'
                    : 'Heats move here when the Chief Timekeeper confirms the times.'
            "
        />
    </div>
</template>
