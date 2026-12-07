<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CalendarDays,
    ChevronRight,
    MapPin,
    SearchX,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import LiveBadge from '@/components/live/LiveBadge.vue';
import StageChip from '@/components/live/StageChip.vue';
import { formatDateRange, formatTime } from '@/lib/format';
import type { ProgrammeEntry } from '@/lib/live/types';
import { getJson, useLive } from '@/lib/live/useLive';
import { index as liveIndex, unit as unitRoute } from '@/routes/live';
import { data as eventData } from '@/routes/live/event';

type EventPayload = {
    id: number;
    name: string;
    status: string;
    status_label: string;
    starts_on: string;
    ends_on: string;
    stamp: string;
    programme: ProgrammeEntry[];
};

const props = defineProps<{ event: EventPayload; reverb: boolean }>();

const event = ref<EventPayload>(props.event);
const changed = ref<Set<number>>(new Set());

const refresh = async () => {
    const body = await getJson<EventPayload | { unchanged: true }>(
        eventData.url(event.value.id, { query: { stamp: event.value.stamp } }),
    );
    if ('unchanged' in body) {
        return;
    }
    // Flash the items whose stage moved.
    const before = new Map(event.value.programme.map((i) => [i.id, i.stage]));
    changed.value = new Set(
        body.programme
            .filter((i) => before.get(i.id) !== i.stage)
            .map((i) => i.id),
    );
    event.value = body;
    setTimeout(() => (changed.value = new Set()), 2500);
};

const anyLive = computed(() =>
    event.value.programme.some((i) => i.stage === 'live'),
);

const { status } = useLive({
    refresh,
    socket: props.reverb,
    channels: () => [`meet.${event.value.id}.public`],
    events: ['unit.updated'],
    pollMs: () => (anyLive.value ? 5000 : 15000),
});

type Filter = 'all' | 'live' | 'results' | 'upcoming';
const filter = ref<Filter>('all');
const search = ref('');

const counts = computed(() => ({
    live: event.value.programme.filter((i) => i.stage === 'live').length,
    results: event.value.programme.filter((i) =>
        ['provisional', 'official', 'final', 'started'].includes(i.stage),
    ).length,
    upcoming: event.value.programme.filter((i) => i.stage === 'upcoming')
        .length,
}));

const options = computed(() => [
    {
        value: 'all' as Filter,
        label: 'All',
        count: event.value.programme.length,
    },
    { value: 'live' as Filter, label: 'Live', count: counts.value.live },
    {
        value: 'results' as Filter,
        label: 'Results',
        count: counts.value.results,
    },
    {
        value: 'upcoming' as Filter,
        label: 'Coming up',
        count: counts.value.upcoming,
    },
]);

const items = computed(() => {
    const q = search.value.trim().toLowerCase();

    return event.value.programme.filter((item) => {
        const stageOk =
            filter.value === 'all' ||
            (filter.value === 'live' && item.stage === 'live') ||
            (filter.value === 'upcoming' && item.stage === 'upcoming') ||
            (filter.value === 'results' &&
                ['provisional', 'official', 'final', 'started'].includes(
                    item.stage,
                ));

        return stageOk && (!q || item.title.toLowerCase().includes(q));
    });
});
</script>

<template>
    <Head :title="event.name" />

    <Link
        :href="liveIndex()"
        class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-muted-foreground transition hover:text-foreground"
    >
        <ArrowLeft class="size-4" /> All meets
    </Link>

    <header class="mb-6 animate-rise">
        <div class="mb-2 flex flex-wrap items-center gap-2">
            <LiveBadge :status="status" />
            <span
                class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
            >
                {{ event.status_label }}
            </span>
        </div>
        <h1
            class="font-display text-4xl leading-[0.95] font-extrabold uppercase sm:text-5xl"
        >
            {{ event.name }}
        </h1>
        <span
            class="mt-3 block h-1 w-14 animate-sweep rounded-full bg-gold"
            aria-hidden="true"
        />
        <p
            class="mt-3 inline-flex items-center gap-1.5 text-sm text-muted-foreground"
        >
            <CalendarDays class="size-4" />
            {{ formatDateRange(event.starts_on, event.ends_on) }}
        </p>
    </header>

    <div
        class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
    >
        <div class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
            <SegmentedControl
                v-model="filter"
                :options="options"
                label="Show"
            />
        </div>
        <SearchInput v-model="search" placeholder="Find an event" />
    </div>

    <EmptyState
        v-if="items.length === 0"
        :icon="SearchX"
        :title="search ? 'Nothing matches' : 'Nothing here yet'"
        :description="
            search
                ? 'Try another name, like 100 or long jump.'
                : 'Check back as the meet goes on.'
        "
    />

    <TransitionGroup v-else tag="ul" name="list" class="space-y-2.5">
        <li
            v-for="(item, i) in items"
            :key="item.id"
            class="animate-rise overflow-hidden rounded-xl border bg-card transition-colors duration-700"
            :class="[
                changed.has(item.id) ? 'border-gold bg-gold/10' : '',
                item.stage === 'live' ? 'border-bad/40' : '',
            ]"
            :style="{ '--i': i }"
        >
            <div class="flex items-start gap-3 p-3.5 sm:items-center sm:p-4">
                <div class="w-14 shrink-0 pt-0.5 text-center sm:pt-0">
                    <p
                        class="font-display text-xl leading-none font-bold tabular"
                    >
                        {{
                            item.scheduled_at
                                ? formatTime(item.scheduled_at)
                                : '—'
                        }}
                    </p>
                </div>
                <div class="min-w-0 flex-1">
                    <p
                        class="font-display text-lg leading-tight font-bold uppercase"
                    >
                        {{ item.title }}
                    </p>
                    <p
                        v-if="item.space"
                        class="mt-0.5 inline-flex items-center gap-1 text-xs text-muted-foreground"
                    >
                        <MapPin class="size-3" /> {{ item.space }}
                    </p>
                </div>
                <StageChip :stage="item.stage" />
            </div>
            <div
                v-if="item.units.length"
                class="flex flex-wrap gap-2 border-t bg-muted/30 px-3.5 py-2.5 sm:px-4"
            >
                <Link
                    v-for="unit in item.units"
                    :key="unit.id"
                    :href="unitRoute(unit.id)"
                    prefetch
                    class="group inline-flex h-11 items-center gap-2 rounded-lg border bg-background px-3 text-sm font-semibold transition hover:border-gold focus-visible:ring-4 focus-visible:ring-gold/40 focus-visible:outline-none"
                >
                    <span
                        class="size-2 rounded-full"
                        :class="{
                            'animate-pulse bg-bad': unit.stage === 'live',
                            'bg-warning': unit.stage === 'provisional',
                            'bg-info': unit.stage === 'official',
                            'bg-ok': unit.stage === 'final',
                            'bg-muted-foreground/40': unit.stage === 'upcoming',
                        }"
                    />
                    {{ unit.label }}
                    <span class="text-xs font-normal text-muted-foreground">{{
                        unit.status_label
                    }}</span>
                    <ChevronRight
                        class="size-4 text-muted-foreground transition group-hover:translate-x-0.5"
                    />
                </Link>
            </div>
        </li>
    </TransitionGroup>
</template>

<style scoped>
.list-move {
    transition: transform 0.4s cubic-bezier(0.2, 0.8, 0.2, 1);
}
</style>
