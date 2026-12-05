<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarDays,
    CalendarRange,
    Clock,
    Layers,
    MapPin,
    Plus,
    UsersRound,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import FormDialog from '@/components/arena/FormDialog.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import EventFields from '@/components/events/EventFields.vue';
import EventStatusBadge from '@/components/events/EventStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFilters } from '@/composables/useFilters';
import { eventKindStyle } from '@/lib/eventKinds';
import { daysUntil, formatDateRange } from '@/lib/format';
import { index, show, store } from '@/routes/events';
import type { ArenaEvent, EventKind, EventOptions } from '@/types/arena';

const props = defineProps<{
    events: ArenaEvent[];
    counts: Record<string, number>;
    filters: { search: string; kind: string; when: 'upcoming' | 'past' };
    options: EventOptions;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Events', href: index() }],
    },
});

const filters = useFilters(() => index().url, {
    search: props.filters.search,
    kind: props.filters.kind,
    when: props.filters.when,
});

const total = computed(() =>
    Object.values(props.counts).reduce((sum, n) => sum + Number(n), 0),
);

const kindTabs = computed(() => [
    { value: '', label: 'All', count: total.value },
    ...props.options.kinds.map((k) => ({
        value: k.value as string,
        label: k.label,
        count: props.counts[k.value] ?? 0,
    })),
]);

const whenTabs = [
    { value: 'upcoming' as const, label: 'Upcoming' },
    { value: 'past' as const, label: 'Past' },
];

const creating = ref(false);
const createKey = ref(0);

const initialKind = computed<EventKind | undefined>(() =>
    filters.kind ? (filters.kind as EventKind) : undefined,
);

function openCreate(): void {
    createKey.value++;
    creating.value = true;
}

function countdown(event: ArenaEvent): string {
    const days = daysUntil(event.starts_on);
    const end = daysUntil(event.ends_on);

    if (days > 1) {
        return `In ${days} days`;
    }

    if (days === 1) {
        return 'Tomorrow';
    }

    if (days <= 0 && end >= 0) {
        return 'On now';
    }

    return 'Finished';
}

function partsLine(event: ArenaEvent): string {
    const parts = [
        `${event.sessions_count} sessions`,
        `${event.bookings_count} spaces booked`,
    ];

    if (event.uses_age_groups) {
        parts.push(`${event.age_groups_count} age groups`);
    }

    return parts.join(' · ');
}
</script>

<template>
    <Head title="Events" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Venue programme"
            title="Events"
            description="Everything happening at the arena: athletics meets, football, hires, shows and meetings. Each event books the spaces it uses."
        >
            <template #actions>
                <Button @click="openCreate">
                    <Plus class="size-4" />
                    New event
                </Button>
            </template>
        </PageHeader>

        <div
            class="flex animate-rise flex-col gap-3 [--i:1] xl:flex-row xl:items-center xl:justify-between"
        >
            <div
                class="-mx-4 [scrollbar-width:none] overflow-x-auto px-4 xl:mx-0 xl:px-0 [&::-webkit-scrollbar]:hidden"
            >
                <SegmentedControl
                    v-model="filters.kind"
                    :options="kindTabs"
                    label="Filter by kind"
                />
            </div>
            <div class="flex items-center gap-2">
                <SegmentedControl
                    v-model="filters.when"
                    :options="whenTabs"
                    label="Upcoming or past"
                />
                <SearchInput
                    v-model="filters.search"
                    class="min-w-0 flex-1 xl:w-64 xl:flex-none"
                    placeholder="Search events"
                />
            </div>
        </div>

        <TransitionGroup
            v-if="events.length"
            tag="div"
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
            move-class="transition duration-500"
            enter-active-class="transition duration-500"
            enter-from-class="opacity-0 translate-y-3"
            leave-active-class="absolute opacity-0 transition duration-200"
        >
            <Link
                v-for="(event, i) in events"
                :key="event.id"
                prefetch
                :href="show(event.id)"
                class="group relative flex card-lift animate-rise flex-col overflow-hidden rounded-2xl border bg-card"
                :class="{ 'opacity-60': event.status === 'cancelled' }"
                :style="{ '--i': i + 2 }"
            >
                <div
                    class="relative h-24 overflow-hidden bg-gradient-to-br"
                    :class="eventKindStyle[event.kind].gradient"
                >
                    <span
                        class="absolute inset-0 track-lines"
                        aria-hidden="true"
                    />
                    <component
                        :is="eventKindStyle[event.kind].icon"
                        class="absolute -right-3 -bottom-4 size-24 text-white/10 transition-transform duration-500 group-hover:scale-110 group-hover:-rotate-6"
                    />
                    <div
                        class="absolute inset-x-4 top-3 flex items-center justify-between gap-2"
                    >
                        <span
                            class="truncate rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-semibold tracking-wider text-white uppercase backdrop-blur"
                            >{{ event.kind_label
                            }}<template v-if="event.level_label">
                                · {{ event.level_label }}</template
                            ></span
                        >
                        <EventStatusBadge
                            :status="event.status"
                            :label="event.status_label"
                        />
                    </div>
                    <span
                        class="absolute bottom-2 left-4 font-display text-4xl font-bold text-white/90 tabular"
                        >{{ event.competition_year }}</span
                    >
                </div>

                <div class="flex flex-1 flex-col gap-3 p-4">
                    <div>
                        <h2
                            class="font-display text-xl leading-tight font-bold tracking-wide uppercase"
                        >
                            {{ event.name }}
                        </h2>
                        <p
                            v-if="event.organiser"
                            class="mt-0.5 truncate text-sm text-muted-foreground"
                        >
                            {{ event.organiser }}
                        </p>
                    </div>
                    <dl class="grid gap-1.5 text-sm text-muted-foreground">
                        <div class="flex items-center gap-2">
                            <CalendarDays class="size-4 shrink-0" />
                            {{
                                formatDateRange(event.starts_on, event.ends_on)
                            }}
                        </div>
                        <div class="flex items-center gap-2">
                            <MapPin class="size-4 shrink-0" />
                            <span class="truncate">{{ event.venue_name }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <Layers class="size-4 shrink-0" />
                            {{ partsLine(event) }}
                        </div>
                        <div
                            v-if="event.expected_attendance"
                            class="flex items-center gap-2"
                        >
                            <UsersRound class="size-4 shrink-0" />
                            ~{{ event.expected_attendance.toLocaleString() }}
                            expected
                        </div>
                    </dl>
                    <div
                        class="mt-auto flex items-center justify-between border-t pt-3 text-sm"
                    >
                        <span
                            class="inline-flex items-center gap-1.5 font-medium"
                        >
                            <Clock class="size-4 text-gold" />
                            {{ countdown(event) }}
                        </span>
                        <span
                            class="inline-flex items-center gap-1 text-muted-foreground transition-all group-hover:gap-2 group-hover:text-foreground"
                        >
                            Open <ArrowRight class="size-4" />
                        </span>
                    </div>
                </div>
            </Link>
        </TransitionGroup>

        <EmptyState
            v-else
            :icon="CalendarRange"
            :title="
                filters.search || filters.kind
                    ? 'No events match'
                    : filters.when === 'past'
                      ? 'No past events'
                      : 'Nothing booked yet'
            "
            :description="
                filters.search || filters.kind
                    ? 'Try another search or kind.'
                    : 'Create an event, then book the spaces it needs.'
            "
        >
            <Button v-if="!filters.search" @click="openCreate">
                <Plus class="size-4" /> New event
            </Button>
        </EmptyState>
    </div>

    <FormDialog
        v-model:open="creating"
        title="New event"
        description="Pick the kind first: the form shows only what that kind needs. You can change any of this later."
        :form="store.form()"
        :form-key="createKey"
        submit-label="Create event"
        size="lg"
    >
        <template #default="{ errors }">
            <EventFields
                :options="options"
                :errors="errors"
                :initial-kind="initialKind"
            />
        </template>
    </FormDialog>
</template>
