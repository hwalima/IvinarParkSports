<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight, Clock, DoorOpen, Users } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import { formatDate } from '@/lib/format';
import { index as callRoomIndex, show } from '@/routes/callroom';

type CallUnit = {
    id: number;
    label: string;
    units: number;
    title: string;
    code: string;
    track: boolean;
    event: { id: number; name: string };
    scheduled_at: string | null;
    status: string;
    status_label: string;
    pending: boolean;
    athletes: number;
    checked_in: number;
};

const props = defineProps<{ units: CallUnit[] }>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Call room', href: callRoomIndex() }],
    },
});

type Tab = 'open' | 'done';
const tab = ref<Tab>('open');
const search = ref('');

const tabs = computed(() => [
    {
        value: 'open' as Tab,
        label: 'Still to call',
        count: props.units.filter((u) => u.pending).length,
    },
    {
        value: 'done' as Tab,
        label: 'Under way or done',
        count: props.units.filter((u) => !u.pending).length,
    },
]);

const groups = computed(() => {
    const term = search.value.trim().toLowerCase();
    const byEvent = new Map<number, { name: string; units: CallUnit[] }>();
    for (const unit of props.units) {
        if (unit.pending !== (tab.value === 'open')) {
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

function time(iso: string | null): string {
    return iso
        ? `${formatDate(iso, 'short')} · ${iso.slice(11, 16)}`
        : 'Time to be set';
}

function share(unit: CallUnit): number {
    return unit.athletes === 0
        ? 0
        : Math.round((unit.checked_in / unit.athletes) * 100);
}

const tone: Record<string, string> = {
    call_room_open: 'bg-gold text-ink',
    call_room_closed: 'bg-info/15 text-info',
    in_progress: 'bg-ink text-white',
    provisional: 'bg-info/15 text-info',
    official: 'bg-ok/15 text-ok',
    final: 'bg-ok/15 text-ok',
    published: 'bg-ok/15 text-ok',
};
</script>

<template>
    <Head title="Call room" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Before each heat or flight"
            title="Call room"
            description="Open the call room, check each athlete in, then close it. Anyone not checked in when you close is marked DNS."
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
                <Link
                    v-for="(unit, i) in group.units"
                    :key="unit.id"
                    :href="show(unit.id)"
                    class="group flex animate-rise flex-col overflow-hidden rounded-2xl border bg-card transition duration-300 hover:-translate-y-0.5 hover:border-gold/60 hover:shadow-lg focus-visible:ring-2 focus-visible:ring-gold focus-visible:outline-none"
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
                                <template v-if="unit.units > 1">
                                    of {{ unit.units }}</template
                                >
                            </div>
                        </div>
                        <ChevronRight
                            class="size-5 text-white/40 transition group-hover:translate-x-1 group-hover:text-gold"
                        />
                    </div>
                    <div
                        class="flex items-center gap-4 px-4 pt-3 text-sm text-muted-foreground"
                    >
                        <span class="flex items-center gap-1.5"
                            ><Clock class="size-4" />{{
                                time(unit.scheduled_at)
                            }}</span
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
                    <div class="flex items-center gap-3 p-4 pt-3">
                        <Users class="size-4 shrink-0 text-muted-foreground" />
                        <div
                            class="h-2 flex-1 overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            :aria-valuenow="unit.checked_in"
                            :aria-valuemax="unit.athletes"
                            :aria-label="`${unit.checked_in} of ${unit.athletes} checked in`"
                        >
                            <div
                                class="h-full rounded-full bg-gold transition-[width] duration-700"
                                :style="{ width: `${share(unit)}%` }"
                            />
                        </div>
                        <span class="text-sm font-semibold tabular-nums">
                            {{ unit.checked_in }}/{{ unit.athletes }}
                        </span>
                    </div>
                </Link>
            </div>
        </section>

        <EmptyState
            v-if="groups.length === 0"
            :icon="DoorOpen"
            :title="
                tab === 'open' ? 'Nothing to call' : 'Nothing under way yet'
            "
            :description="
                tab === 'open'
                    ? 'Heats and flights appear here once they are seeded.'
                    : 'Units move here once they start.'
            "
        />
    </div>
</template>
