<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Clock, MapPin, Wind } from '@lucide/vue';
import { computed, ref } from 'vue';
import LiveBadge from '@/components/live/LiveBadge.vue';
import StageChip from '@/components/live/StageChip.vue';
import { clockTime, formatTime } from '@/lib/format';
import { raceClock, useServerNow } from '@/lib/live/clock';
import type { PublicRow, PublicUnit } from '@/lib/live/types';
import { getJson, useLive } from '@/lib/live/useLive';
import { event as eventRoute } from '@/routes/live';
import { data as unitData } from '@/routes/live/unit';

const props = defineProps<{ unit: PublicUnit; reverb: boolean }>();

const data = ref<PublicUnit>(props.unit);
const flashed = ref<Set<number>>(new Set());

const refresh = async () => {
    const body = await getJson<PublicUnit | { unchanged: true }>(
        unitData.url(data.value.unit.id, {
            query: { seq: data.value.unit.seq },
        }),
    );
    if ('unchanged' in body) {
        return;
    }
    // Highlight the athletes whose mark or place just changed.
    const before = new Map(
        data.value.rows.map((r) => [r.key, `${r.mark}|${r.place}|${r.status}`]),
    );
    flashed.value = new Set(
        body.rows
            .filter(
                (r) => before.get(r.key) !== `${r.mark}|${r.place}|${r.status}`,
            )
            .map((r) => r.key),
    );
    data.value = body;
    setTimeout(() => (flashed.value = new Set()), 2500);
};

const u = computed(() => data.value.unit);
const live = computed(() => u.value.stage === 'live');
const field = computed(() => u.value.kind === 'field');

const { status } = useLive({
    refresh,
    socket: props.reverb,
    channels: () => [`unit.${u.value.id}`],
    events: ['unit.updated'],
    pollMs: () => (live.value ? 3000 : 15000),
});

const now = useServerNow(100);
const clock = computed(() =>
    data.value.start ? raceClock(now.value - data.value.start.at) : null,
);

const protestOpen = computed(() =>
    u.value.protest_until
        ? Date.parse(u.value.protest_until) > now.value
        : false,
);

const maxSeries = computed(() =>
    Math.max(0, ...data.value.rows.map((r) => r.series.length)),
);
const statusText = (row: PublicRow) =>
    row.status !== 'ok' ? row.status.toUpperCase() : null;
const wind = computed(() => {
    const w = data.value.wind;
    if (w === null || w === '') {
        return null;
    }
    const n = Number(w);

    return `${n > 0 ? '+' : ''}${n.toFixed(1)} m/s`;
});
</script>

<template>
    <Head :title="`${u.title} · ${u.label}`" />

    <Link
        :href="eventRoute(u.event.id)"
        class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-muted-foreground transition hover:text-foreground"
    >
        <ArrowLeft class="size-4" /> {{ u.event.name }}
    </Link>

    <header
        class="relative mb-5 animate-rise overflow-hidden rounded-2xl bg-ink track-lines p-5 text-white sm:p-7"
    >
        <div
            v-if="live"
            class="absolute inset-0 gold-sheen opacity-50"
            aria-hidden="true"
        />
        <div class="relative flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <p
                    class="text-xs font-semibold tracking-[0.2em] text-gold uppercase"
                >
                    {{ u.label }}
                </p>
                <h1
                    class="mt-1 font-display text-3xl leading-[0.95] font-extrabold uppercase sm:text-5xl"
                >
                    {{ u.title }}
                </h1>
                <p
                    class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-white/70"
                >
                    <span
                        v-if="u.scheduled_at"
                        class="inline-flex items-center gap-1"
                    >
                        <Clock class="size-3.5" />
                        {{ formatTime(u.scheduled_at) }}
                    </span>
                    <span v-if="u.space" class="inline-flex items-center gap-1">
                        <MapPin class="size-3.5" /> {{ u.space }}
                    </span>
                    <span
                        v-if="wind"
                        class="inline-flex items-center gap-1"
                        :class="{ 'text-gold': data.wind_assisted }"
                    >
                        <Wind class="size-3.5" /> {{ wind
                        }}{{ data.wind_assisted ? ' · wind-assisted' : '' }}
                    </span>
                </p>
            </div>
            <div class="flex flex-col items-end gap-2">
                <StageChip :stage="u.stage" :label="u.status_label" />
                <span
                    v-if="clock"
                    class="font-display text-5xl leading-none font-extrabold text-gold tabular sm:text-6xl"
                    aria-live="off"
                    >{{ clock }}</span
                >
            </div>
        </div>
    </header>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <LiveBadge :status="status" />
        <p
            v-if="protestOpen && u.protest_until"
            class="text-xs text-muted-foreground"
        >
            Protest window open until
            {{ clockTime(Date.parse(u.protest_until)) }}
        </p>
        <p v-else-if="u.stage === 'provisional'" class="text-xs text-warning">
            Provisional: waiting for the referee's sign-off.
        </p>
    </div>

    <Transition name="fade">
        <div
            v-if="data.current"
            :key="`${data.current.key}-${data.current.round}`"
            class="mb-4 flex items-center gap-3 rounded-xl bg-gold p-3.5 text-ink"
        >
            <span
                class="rounded-md bg-ink px-2 py-1 text-[11px] font-bold tracking-wider text-gold uppercase"
            >
                Up now · R{{ data.current.round }}
            </span>
            <span
                class="min-w-0 flex-1 truncate font-display text-xl font-bold uppercase"
                >{{ data.current.name }}</span
            >
            <span class="hidden text-sm font-semibold sm:block">{{
                data.current.school
            }}</span>
        </div>
    </Transition>

    <div class="overflow-hidden rounded-xl border bg-card">
        <div
            class="flex items-center gap-3 border-b bg-muted/40 px-3 py-2 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase sm:px-4"
        >
            <span class="w-8 text-center">{{
                data.has_results ? 'Pl' : field ? 'Ord' : 'Ln'
            }}</span>
            <span class="flex-1">Athlete</span>
            <span v-if="field && maxSeries" class="hidden md:block"
                >Series</span
            >
            <span class="w-20 text-right">{{ field ? 'Best' : 'Time' }}</span>
        </div>
        <TransitionGroup tag="ol" name="rank">
            <li
                v-for="(row, i) in data.rows"
                :key="row.key"
                class="flex items-center gap-3 border-b px-3 py-3 transition-colors duration-700 last:border-b-0 sm:px-4"
                :class="[
                    flashed.has(row.key) ? 'bg-gold/15' : '',
                    row.status !== 'ok' ? 'opacity-60' : '',
                ]"
                :style="{ '--i': i }"
            >
                <span
                    class="grid size-8 shrink-0 place-items-center rounded-md font-display text-lg font-extrabold tabular"
                    :class="
                        data.has_results && row.place === 1
                            ? 'bg-gold text-ink'
                            : 'bg-muted'
                    "
                >
                    <template v-if="data.has_results">{{
                        row.place ?? '–'
                    }}</template>
                    <template v-else>{{
                        field ? row.order : (row.lane ?? row.order)
                    }}</template>
                </span>
                <span
                    class="w-1 self-stretch rounded-full"
                    :style="{
                        background: row.colour ?? 'var(--color-ink-500)',
                    }"
                />
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-semibold">{{
                        row.name
                    }}</span>
                    <span class="block truncate text-xs text-muted-foreground">
                        {{ row.school }}
                        <template v-if="data.has_results && !field && row.lane">
                            · Lane {{ row.lane }}</template
                        >
                        <template v-if="row.bib"> · #{{ row.bib }}</template>
                    </span>
                    <span
                        v-if="field && row.series.length"
                        class="mt-1 flex flex-wrap gap-1 md:hidden"
                    >
                        <span
                            v-for="s in row.series"
                            :key="s.label"
                            class="rounded bg-muted px-1.5 py-0.5 font-mono text-[11px] tabular"
                        >
                            {{ s.label }} {{ s.value ?? '–' }}
                        </span>
                    </span>
                </span>
                <span v-if="field && maxSeries" class="hidden gap-1 md:flex">
                    <span
                        v-for="s in row.series"
                        :key="s.label"
                        class="rounded bg-muted px-1.5 py-0.5 font-mono text-xs tabular"
                    >
                        <span class="text-muted-foreground">{{ s.label }}</span>
                        {{ s.value ?? '–' }}
                    </span>
                </span>
                <Transition name="flip" mode="out-in">
                    <span
                        :key="`${row.mark}${row.status}`"
                        class="w-20 shrink-0 text-right font-display text-xl font-bold tabular"
                    >
                        {{ statusText(row) ?? row.mark ?? '' }}
                    </span>
                </Transition>
            </li>
        </TransitionGroup>
    </div>
</template>

<style scoped>
.rank-move {
    transition: transform 0.6s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.flip-enter-active,
.flip-leave-active {
    transition:
        transform 0.25s ease,
        opacity 0.25s ease;
}
.flip-enter-from {
    transform: translateY(-50%);
    opacity: 0;
}
.flip-leave-to {
    transform: translateY(50%);
    opacity: 0;
}
.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.3s ease;
}
.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}
</style>
