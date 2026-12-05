<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowUpFromLine,
    ChevronRight,
    Clock,
    MoveHorizontal,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import { formatDate } from '@/lib/format';
import { index as judgeIndex, pad } from '@/routes/judge';

type Flight = {
    id: number;
    label: string;
    flights: number;
    title: string;
    code: string;
    kind: 'horizontal' | 'vertical';
    event: { id: number; name: string };
    scheduled_at: string | null;
    status: string;
    status_label: string;
    athletes: number;
    seq: number;
};

const props = defineProps<{ units: Flight[] }>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Judge pad', href: judgeIndex() }],
    },
});

const OPEN = ['scheduled', 'call_room_open', 'call_room_closed', 'in_progress'];

type Tab = 'open' | 'done';
const tab = ref<Tab>('open');
const search = ref('');

const tabs = computed(() => [
    {
        value: 'open' as Tab,
        label: 'To judge',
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
    const shown = props.units
        .filter((u) => OPEN.includes(u.status) === (tab.value === 'open'))
        .filter(
            (u) =>
                term === '' ||
                `${u.title} ${u.event.name} ${u.code}`
                    .toLowerCase()
                    .includes(term),
        );

    const byEvent = new Map<number, { name: string; units: Flight[] }>();
    for (const unit of shown) {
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

const tone: Record<string, string> = {
    in_progress: 'bg-gold text-ink',
    provisional: 'bg-info/15 text-info',
    official: 'bg-ok/15 text-ok',
    final: 'bg-ok/15 text-ok',
    published: 'bg-ok/15 text-ok',
};
</script>

<template>
    <Head title="Judge pad" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Field events"
            title="Judge pad"
            description="Pick your flight. Attempts are saved on this device first, so a weak signal never loses a mark."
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
                    :href="pad(unit.id)"
                    class="group relative flex animate-rise flex-col overflow-hidden rounded-2xl border bg-card transition duration-300 hover:-translate-y-0.5 hover:border-gold/60 hover:shadow-lg"
                    :style="{ '--i': Math.min(g + i + 2, 10) }"
                >
                    <div
                        class="flex items-center gap-3 bg-ink track-lines p-4 text-white"
                    >
                        <div
                            class="grid size-12 shrink-0 place-items-center rounded-xl bg-gold text-ink"
                        >
                            <ArrowUpFromLine
                                v-if="unit.kind === 'vertical'"
                                class="size-6"
                            />
                            <MoveHorizontal v-else class="size-6" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <div
                                class="truncate font-display text-xl leading-tight font-bold"
                            >
                                {{ unit.title }}
                            </div>
                            <div class="text-xs text-gold">
                                {{ unit.label }}
                            </div>
                        </div>
                        <ChevronRight
                            class="size-5 shrink-0 text-white/50 transition group-hover:translate-x-1 group-hover:text-gold"
                        />
                    </div>
                    <div
                        class="flex items-center gap-4 p-4 text-sm text-muted-foreground"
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
                </Link>
            </div>
        </section>

        <EmptyState
            v-if="groups.length === 0"
            :icon="MoveHorizontal"
            :title="
                tab === 'open' ? 'No flights to judge' : 'Nothing finished yet'
            "
            :description="
                tab === 'open'
                    ? 'Field events appear here once their competition order is drawn.'
                    : 'Flights move here when the judge finishes them.'
            "
        />
    </div>
</template>
