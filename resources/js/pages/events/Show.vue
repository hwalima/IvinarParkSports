<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CalendarDays,
    ClipboardList,
    Clock,
    ListOrdered,
    LayoutGrid,
    MapPin,
    Pencil,
    Plus,
    Sparkles,
    Trash2,
    TriangleAlert,
    UsersRound,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/arena/ConfirmDialog.vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import FormDialog from '@/components/arena/FormDialog.vue';
import FormField from '@/components/arena/FormField.vue';
import NativeSelect from '@/components/arena/NativeSelect.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import EventFields from '@/components/events/EventFields.vue';
import EventStatusBadge from '@/components/events/EventStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { eventKindStyle } from '@/lib/eventKinds';
import {
    entries as entriesRoute,
    programme as programmeRoute,
} from '@/routes/events';
import {
    daysUntil,
    formatDate,
    formatDateRange,
    formatTime,
} from '@/lib/format';
import { destroy, index, show, update } from '@/routes/events';
import * as ageGroupRoutes from '@/routes/events/age-groups';
import * as bookingRoutes from '@/routes/events/bookings';
import * as sessionRoutes from '@/routes/events/sessions';
import type {
    AgeGroup,
    ArenaEvent,
    EventOptions,
    EventSession,
    SpaceBooking,
} from '@/types/arena';
import type { RouteDefinition } from '@/wayfinder';

const props = defineProps<{
    event: ArenaEvent;
    sessions: EventSession[];
    ageGroups: AgeGroup[];
    bookings: SpaceBooking[];
    options: EventOptions;
}>();

defineOptions({
    layout: (props: { event: ArenaEvent }) => ({
        breadcrumbs: [
            { title: 'Events', href: index() },
            { title: props.event.name, href: show(props.event.id) },
        ],
    }),
});

type Tab = 'sessions' | 'spaces' | 'age-groups';

const tab = ref<Tab>(props.event.uses_age_groups ? 'sessions' : 'spaces');
const tabs = computed(() => [
    {
        value: 'sessions' as Tab,
        label: 'Sessions',
        count: props.sessions.length,
    },
    {
        value: 'spaces' as Tab,
        label: 'Spaces',
        count: props.bookings.filter((b) => b.status !== 'cancelled').length,
    },
    ...(props.event.uses_age_groups
        ? [
              {
                  value: 'age-groups' as Tab,
                  label: 'Age groups',
                  count: props.ageGroups.length,
              },
          ]
        : []),
]);

const style = computed(() => eventKindStyle[props.event.kind]);
const spaces = computed(() => props.options.spaces ?? []);

/* ---------- event edit ---------- */
const editingEvent = ref(false);
const eventKey = ref(0);

/* ---------- delete (shared) ---------- */
const confirm = ref<{
    title: string;
    description: string;
    action: RouteDefinition<'delete'>;
} | null>(null);
const confirmOpen = ref(false);

function askDelete(
    title: string,
    description: string,
    action: RouteDefinition<'delete'>,
): void {
    confirm.value = { title, description, action };
    confirmOpen.value = true;
}

/* ---------- sessions ---------- */
const sessionOpen = ref(false);
const sessionKey = ref(0);
const editingSession = ref<EventSession | null>(null);

function openSession(session: EventSession | null): void {
    editingSession.value = session;
    sessionKey.value++;
    sessionOpen.value = true;
}

const sessionForm = computed(() =>
    editingSession.value
        ? sessionRoutes.update.form([props.event.id, editingSession.value.id])
        : sessionRoutes.store.form(props.event.id),
);

function byDay<T>(items: T[], at: (item: T) => string): [string, T[]][] {
    const days = new Map<string, T[]>();

    for (const item of items) {
        const day = at(item).slice(0, 10);
        days.set(day, [...(days.get(day) ?? []), item]);
    }

    return [...days.entries()];
}

const sessionsByDay = computed(() => byDay(props.sessions, (s) => s.starts_at));

/* ---------- space bookings ---------- */
const bookingOpen = ref(false);
const bookingKey = ref(0);
const editingBooking = ref<SpaceBooking | null>(null);
const bulkOpen = ref(false);
const bulkKey = ref(0);
const bulkSelected = ref<string[]>([]);

function openBooking(booking: SpaceBooking | null): void {
    editingBooking.value = booking;
    bookingKey.value++;
    bookingOpen.value = true;
}

const bookedSpaceIds = computed(
    () =>
        new Set(
            props.bookings
                .filter((b) => b.status !== 'cancelled')
                .map((b) => String(b.space_id)),
        ),
);

function openBulk(): void {
    const athleticsTypes = [
        'track',
        'lj_tj',
        'hj',
        'pv',
        'sp',
        'dt_ht',
        'jt',
        'call_room',
    ];
    const crowdTypes = ['pitch', 'stand', 'parking'];
    const suggested = spaces.value.filter((s) =>
        props.event.kind === 'athletics_meet'
            ? athleticsTypes.includes(s.type)
            : props.event.kind === 'football_tournament' ||
                props.event.kind === 'ticketed_show'
              ? crowdTypes.includes(s.type)
              : false,
    );

    bulkSelected.value = suggested
        .map((s) => s.value)
        .filter((id) => !bookedSpaceIds.value.has(id));
    bulkKey.value++;
    bulkOpen.value = true;
}

function toggleAll(): void {
    bulkSelected.value =
        bulkSelected.value.length === spaces.value.length
            ? []
            : spaces.value.map((s) => s.value);
}

const bookingForm = computed(() =>
    editingBooking.value
        ? bookingRoutes.update.form([props.event.id, editingBooking.value.id])
        : bookingRoutes.store.form(props.event.id),
);

const bookingsByDay = computed(() => byDay(props.bookings, (b) => b.starts_at));

const clashCount = computed(
    () => props.bookings.filter((b) => b.clashes.length > 0).length,
);

function minutes(n: number): string {
    if (n % 60 === 0) {
        return `${n / 60} h`;
    }

    return n > 60 ? `${Math.floor(n / 60)} h ${n % 60} min` : `${n} min`;
}

function timeRange(from: string, to: string): string {
    return from.slice(0, 10) === to.slice(0, 10)
        ? `${formatTime(from)} – ${formatTime(to)}`
        : `${formatTime(from)} – ${formatDate(to, 'short')} ${formatTime(to)}`;
}

/* ---------- age groups ---------- */
const groupOpen = ref(false);
const groupKey = ref(0);
const editingGroup = ref<AgeGroup | null>(null);
const addingStandard = ref(false);

function openGroup(group: AgeGroup | null): void {
    editingGroup.value = group;
    groupKey.value++;
    groupOpen.value = true;
}

const groupForm = computed(() =>
    editingGroup.value
        ? ageGroupRoutes.update.form([props.event.id, editingGroup.value.id])
        : ageGroupRoutes.store.form(props.event.id),
);

const groupsByGender = computed(() =>
    props.options.genders.map((gender) => ({
        ...gender,
        groups: props.ageGroups.filter(
            (group) => group.gender === gender.value,
        ),
    })),
);

function addStandard(): void {
    router.post(
        ageGroupRoutes.standard(props.event.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (addingStandard.value = true),
            onFinish: () => (addingStandard.value = false),
        },
    );
}

/** Age on 31 December of the competition year. */
function ageOn31Dec(dob: string): number {
    return props.event.competition_year - Number(dob.slice(0, 4));
}

const countdown = computed(() => {
    if (props.event.status === 'cancelled') {
        return { value: '✕', label: 'cancelled' };
    }

    const days = daysUntil(props.event.starts_on);

    if (days > 0) {
        return { value: days, label: days === 1 ? 'day to go' : 'days to go' };
    }

    return daysUntil(props.event.ends_on) >= 0
        ? { value: 'Live', label: 'happening now' }
        : { value: '✓', label: 'finished' };
});

const eyebrow = computed(() =>
    [
        props.event.level_label
            ? `${props.event.level_label} meet`
            : props.event.kind_label,
        props.event.competition_year,
    ].join(' · '),
);
</script>

<template>
    <Head :title="event.name" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader :eyebrow="eyebrow" :title="event.name">
            <template #meta>
                <div
                    class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground"
                >
                    <span class="chip" :class="style.soft">
                        <component :is="style.icon" class="size-3.5" />
                        {{ event.kind_label }}
                    </span>
                    <EventStatusBadge
                        :status="event.status"
                        :label="event.status_label"
                    />
                    <span class="inline-flex items-center gap-1.5"
                        ><CalendarDays class="size-4" />
                        {{
                            formatDateRange(event.starts_on, event.ends_on)
                        }}</span
                    >
                    <span class="inline-flex items-center gap-1.5"
                        ><MapPin class="size-4" /> {{ event.venue_name }}</span
                    >
                    <span
                        v-if="event.organiser"
                        class="inline-flex items-center gap-1.5"
                        ><UsersRound class="size-4" />
                        {{ event.organiser }}</span
                    >
                </div>
            </template>
            <template #actions>
                <template v-if="event.kind === 'athletics_meet'">
                    <Button as-child>
                        <Link :href="programmeRoute(event.id)">
                            <ListOrdered class="size-4" /> Programme
                        </Link>
                    </Button>
                    <Button variant="outline" as-child>
                        <Link :href="entriesRoute(event.id)">
                            <ClipboardList class="size-4" /> Entries
                        </Link>
                    </Button>
                </template>
                <Button
                    variant="outline"
                    @click="
                        eventKey++;
                        editingEvent = true;
                    "
                >
                    <Pencil class="size-4" /> Edit
                </Button>
                <Button
                    variant="ghost"
                    class="text-destructive hover:bg-destructive/10 hover:text-destructive"
                    @click="
                        askDelete(
                            `Delete ${event.name}?`,
                            'Its sessions, space bookings and age groups go with it.',
                            destroy(event.id),
                        )
                    "
                >
                    <Trash2 class="size-4" /> Delete
                </Button>
            </template>
        </PageHeader>

        <!-- Stat strip -->
        <div class="grid animate-rise grid-cols-2 gap-3 [--i:1] lg:grid-cols-4">
            <div
                class="relative overflow-hidden rounded-2xl bg-ink track-lines p-4 text-white ring-1 ring-gold/40"
            >
                <div class="font-display text-4xl font-bold text-gold tabular">
                    {{ countdown.value }}
                </div>
                <div class="text-sm text-white/70">{{ countdown.label }}</div>
            </div>
            <div class="rounded-2xl border p-4">
                <div class="font-display text-4xl font-bold tabular">
                    {{ sessions.length }}
                </div>
                <div class="text-sm text-muted-foreground">sessions</div>
            </div>
            <div
                class="rounded-2xl border p-4 transition-colors"
                :class="{ 'border-warning/60 bg-warning/5': clashCount > 0 }"
            >
                <div class="font-display text-4xl font-bold tabular">
                    {{ tabs[1].count }}
                </div>
                <div
                    class="flex items-center gap-1.5 text-sm text-muted-foreground"
                >
                    spaces booked
                    <span
                        v-if="clashCount"
                        class="inline-flex items-center gap-1 font-medium text-warning"
                        ><TriangleAlert class="size-3.5" />
                        {{ clashCount }} overlap</span
                    >
                </div>
            </div>
            <div v-if="event.uses_entries" class="rounded-2xl border p-4">
                <div class="font-display text-xl leading-9 font-bold">
                    {{
                        event.entry_deadline
                            ? formatDate(event.entry_deadline, 'short')
                            : 'Not set'
                    }}
                </div>
                <div class="text-sm text-muted-foreground">entries close</div>
            </div>
            <div v-else class="rounded-2xl border p-4">
                <div class="font-display text-4xl font-bold tabular">
                    {{
                        event.expected_attendance
                            ? event.expected_attendance.toLocaleString()
                            : '—'
                    }}
                </div>
                <div class="text-sm text-muted-foreground">expected crowd</div>
            </div>
        </div>

        <div
            class="flex animate-rise flex-wrap items-center justify-between gap-3 [--i:2]"
        >
            <SegmentedControl
                v-model="tab"
                :options="tabs"
                label="Event parts"
            />
            <div class="flex flex-wrap gap-2">
                <template v-if="tab === 'sessions'">
                    <Button @click="openSession(null)">
                        <Plus class="size-4" /> Add session
                    </Button>
                </template>
                <template v-else-if="tab === 'spaces'">
                    <Button
                        variant="outline"
                        :disabled="!spaces.length"
                        @click="openBulk"
                    >
                        <LayoutGrid class="size-4" /> Book several
                    </Button>
                    <Button
                        :disabled="!spaces.length"
                        @click="openBooking(null)"
                    >
                        <Plus class="size-4" /> Book a space
                    </Button>
                </template>
                <template v-else>
                    <Button
                        variant="outline"
                        :disabled="addingStandard"
                        @click="addStandard"
                    >
                        <Spinner v-if="addingStandard" />
                        <Sparkles v-else class="size-4" />
                        Add standard groups
                    </Button>
                    <Button @click="openGroup(null)">
                        <Plus class="size-4" /> Add age group
                    </Button>
                </template>
            </div>
        </div>

        <Transition
            mode="out-in"
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="opacity-0 translate-y-2"
            leave-active-class="transition duration-150"
            leave-to-class="opacity-0"
        >
            <!-- Sessions -->
            <div v-if="tab === 'sessions'" key="sessions">
                <div v-if="sessions.length" class="grid gap-6">
                    <section
                        v-for="([day, daySessions], d) in sessionsByDay"
                        :key="day"
                        class="animate-rise"
                        :style="{ '--i': d }"
                    >
                        <h3
                            class="mb-3 text-xs font-semibold tracking-[0.2em] text-muted-foreground uppercase"
                        >
                            {{ formatDate(day) }}
                        </h3>
                        <ol
                            class="relative grid gap-3 border-l-2 border-gold/40 pl-5"
                        >
                            <li
                                v-for="session in daySessions"
                                :key="session.id"
                                class="group relative flex items-center justify-between gap-3 rounded-xl border bg-card p-3 pl-4 transition hover:border-gold/60 hover:shadow-md"
                            >
                                <span
                                    class="absolute top-1/2 -left-[27px] size-3 -translate-y-1/2 rounded-full border-2 border-background bg-gold"
                                />
                                <div class="min-w-0">
                                    <div class="font-medium">
                                        {{ session.name }}
                                    </div>
                                    <div
                                        class="flex items-center gap-1.5 text-sm text-muted-foreground tabular"
                                    >
                                        <Clock class="size-3.5" />
                                        {{ formatTime(session.starts_at) }} –
                                        {{ formatTime(session.ends_at) }}
                                    </div>
                                </div>
                                <div
                                    class="flex shrink-0 gap-1 transition-opacity sm:opacity-0 sm:group-hover:opacity-100 sm:focus-within:opacity-100"
                                >
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Edit ${session.name}`"
                                        @click="openSession(session)"
                                    >
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="text-destructive hover:text-destructive"
                                        :aria-label="`Delete ${session.name}`"
                                        @click="
                                            askDelete(
                                                `Delete ${session.name}?`,
                                                'The session is removed from this event.',
                                                sessionRoutes.destroy([
                                                    event.id,
                                                    session.id,
                                                ]),
                                            )
                                        "
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </div>
                            </li>
                        </ol>
                    </section>
                </div>
                <EmptyState
                    v-else
                    :icon="Clock"
                    title="No sessions yet"
                    :description="
                        event.uses_age_groups
                            ? 'Split each day into sessions (for example Day 1 Morning). The timetable is built inside them.'
                            : 'Optional: split the day into parts (for example Doors open, Main programme) for the run-sheet.'
                    "
                >
                    <Button @click="openSession(null)">
                        <Plus class="size-4" /> Add session
                    </Button>
                </EmptyState>
            </div>

            <!-- Spaces -->
            <div v-else-if="tab === 'spaces'" key="spaces">
                <div v-if="bookings.length" class="grid gap-6">
                    <section
                        v-for="([day, dayBookings], d) in bookingsByDay"
                        :key="day"
                        class="animate-rise"
                        :style="{ '--i': d }"
                    >
                        <h3
                            class="mb-3 text-xs font-semibold tracking-[0.2em] text-muted-foreground uppercase"
                        >
                            {{ formatDate(day) }}
                        </h3>
                        <TransitionGroup
                            tag="ul"
                            class="grid gap-3 md:grid-cols-2"
                            enter-active-class="transition duration-300"
                            enter-from-class="opacity-0 -translate-y-1"
                        >
                            <li
                                v-for="booking in dayBookings"
                                :key="booking.id"
                                class="group relative overflow-hidden rounded-xl border bg-card p-3 pl-4 transition hover:shadow-md"
                                :class="{
                                    'border-dashed border-warning/60':
                                        booking.status === 'hold',
                                    'hover:border-gold/60':
                                        booking.status === 'confirmed',
                                    'opacity-60':
                                        booking.status === 'cancelled',
                                }"
                            >
                                <span
                                    class="absolute inset-y-0 left-0 w-1"
                                    :class="{
                                        'bg-ok': booking.status === 'confirmed',
                                        'bg-warning': booking.status === 'hold',
                                        'bg-muted-foreground/40':
                                            booking.status === 'cancelled',
                                    }"
                                />
                                <div class="flex items-start gap-3">
                                    <div class="min-w-0 flex-1">
                                        <div
                                            class="flex flex-wrap items-center gap-2"
                                        >
                                            <span
                                                class="font-medium"
                                                :class="{
                                                    'line-through':
                                                        booking.status ===
                                                        'cancelled',
                                                }"
                                                >{{ booking.space_name }}</span
                                            >
                                            <span class="chip">{{
                                                booking.space_type_label
                                            }}</span>
                                            <span
                                                class="chip"
                                                :class="{
                                                    'bg-ok/10! text-ok!':
                                                        booking.status ===
                                                        'confirmed',
                                                    'bg-warning/15! text-warning!':
                                                        booking.status ===
                                                        'hold',
                                                }"
                                                >{{
                                                    booking.status_label
                                                }}</span
                                            >
                                        </div>
                                        <div
                                            class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground tabular"
                                        >
                                            <span
                                                class="inline-flex items-center gap-1.5"
                                            >
                                                <Clock class="size-3.5" />
                                                {{
                                                    timeRange(
                                                        booking.starts_at,
                                                        booking.ends_at,
                                                    )
                                                }}
                                            </span>
                                            <span
                                                v-if="booking.setup_minutes"
                                                class="text-xs"
                                                >+{{
                                                    minutes(
                                                        booking.setup_minutes,
                                                    )
                                                }}
                                                setup</span
                                            >
                                            <span
                                                v-if="booking.teardown_minutes"
                                                class="text-xs"
                                                >+{{
                                                    minutes(
                                                        booking.teardown_minutes,
                                                    )
                                                }}
                                                teardown</span
                                            >
                                        </div>
                                        <p
                                            v-if="booking.notes"
                                            class="mt-1 text-sm"
                                        >
                                            {{ booking.notes }}
                                        </p>
                                        <div
                                            v-if="booking.clashes.length"
                                            class="mt-2 flex gap-2 rounded-lg bg-warning/10 p-2 text-xs text-warning"
                                        >
                                            <TriangleAlert
                                                class="size-4 shrink-0"
                                            />
                                            <span
                                                >Overlaps
                                                {{
                                                    booking.clashes.join('; ')
                                                }}</span
                                            >
                                        </div>
                                    </div>
                                    <div
                                        class="flex shrink-0 gap-1 transition-opacity sm:opacity-0 sm:group-hover:opacity-100 sm:focus-within:opacity-100"
                                    >
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            :aria-label="`Edit ${booking.space_name} booking`"
                                            @click="openBooking(booking)"
                                        >
                                            <Pencil class="size-4" />
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            class="text-destructive hover:text-destructive"
                                            :aria-label="`Remove ${booking.space_name} booking`"
                                            @click="
                                                askDelete(
                                                    `Remove the ${booking.space_name} booking?`,
                                                    'The space is freed for other events at that time.',
                                                    bookingRoutes.destroy([
                                                        event.id,
                                                        booking.id,
                                                    ]),
                                                )
                                            "
                                        >
                                            <Trash2 class="size-4" />
                                        </Button>
                                    </div>
                                </div>
                            </li>
                        </TransitionGroup>
                    </section>
                </div>
                <EmptyState
                    v-else
                    :icon="LayoutGrid"
                    title="No spaces booked yet"
                    description="Book the parts of the venue this event uses, so nothing else can be scheduled there at the same time."
                >
                    <Button :disabled="!spaces.length" @click="openBulk">
                        <LayoutGrid class="size-4" /> Book several
                    </Button>
                    <Button
                        variant="outline"
                        :disabled="!spaces.length"
                        @click="openBooking(null)"
                    >
                        <Plus class="size-4" /> Book one
                    </Button>
                </EmptyState>
            </div>

            <!-- Age groups -->
            <div v-else key="age-groups">
                <div v-if="ageGroups.length" class="grid gap-4 md:grid-cols-2">
                    <section
                        v-for="(gender, g) in groupsByGender"
                        :key="gender.value"
                        class="animate-rise rounded-2xl border p-4"
                        :style="{ '--i': g }"
                    >
                        <h3
                            class="mb-3 flex items-center gap-2 font-display text-lg font-bold tracking-wide uppercase"
                        >
                            <UsersRound class="size-5 text-gold" />
                            {{ gender.label }}
                        </h3>
                        <TransitionGroup
                            tag="ul"
                            class="grid gap-2"
                            enter-active-class="transition duration-300"
                            enter-from-class="opacity-0 -translate-x-2"
                        >
                            <li
                                v-for="group in gender.groups"
                                :key="group.id"
                                class="group flex items-center gap-3 rounded-xl bg-muted/50 p-3 transition hover:bg-muted"
                            >
                                <span
                                    class="grid h-11 min-w-14 place-items-center rounded-lg bg-ink px-2 font-display text-lg font-bold text-gold"
                                    >{{ group.code }}</span
                                >
                                <div class="min-w-0 flex-1 text-sm">
                                    <div
                                        class="font-medium"
                                        title="Age on 31 December"
                                    >
                                        Ages
                                        {{ ageOn31Dec(group.dob_to) }}–{{
                                            ageOn31Dec(group.dob_from)
                                        }}
                                    </div>
                                    <div class="text-muted-foreground tabular">
                                        Born
                                        {{
                                            formatDate(group.dob_from, 'short')
                                        }}
                                        –
                                        {{ formatDate(group.dob_to, 'short') }}
                                    </div>
                                </div>
                                <div
                                    class="flex shrink-0 gap-1 transition-opacity sm:opacity-0 sm:group-hover:opacity-100 sm:focus-within:opacity-100"
                                >
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Edit ${group.label}`"
                                        @click="openGroup(group)"
                                    >
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="text-destructive hover:text-destructive"
                                        :aria-label="`Delete ${group.label}`"
                                        @click="
                                            askDelete(
                                                `Delete ${group.label}?`,
                                                'Athletes will no longer be placed in this group for this event.',
                                                ageGroupRoutes.destroy([
                                                    event.id,
                                                    group.id,
                                                ]),
                                            )
                                        "
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </div>
                            </li>
                            <li
                                v-if="gender.groups.length === 0"
                                key="none"
                                class="rounded-xl border border-dashed p-4 text-center text-sm text-muted-foreground"
                            >
                                No {{ gender.label.toLowerCase() }} groups yet.
                            </li>
                        </TransitionGroup>
                    </section>
                </div>
                <EmptyState
                    v-else
                    :icon="UsersRound"
                    title="No age groups yet"
                    :description="`Add the usual U14, U17 and U20 groups for ${event.competition_year} in one click, then adjust them if NASH's rules differ.`"
                >
                    <Button :disabled="addingStandard" @click="addStandard">
                        <Spinner v-if="addingStandard" />
                        <Sparkles v-else class="size-4" />
                        Add standard groups
                    </Button>
                    <Button variant="outline" @click="openGroup(null)">
                        <Plus class="size-4" /> Add one
                    </Button>
                </EmptyState>
            </div>
        </Transition>
    </div>

    <!-- Edit event -->
    <FormDialog
        v-model:open="editingEvent"
        title="Edit event"
        :form="update.form(event.id)"
        :form-key="eventKey"
        size="lg"
    >
        <template #default="{ errors }">
            <EventFields :options="options" :errors="errors" :event="event" />
        </template>
    </FormDialog>

    <!-- Session -->
    <FormDialog
        v-model:open="sessionOpen"
        :title="editingSession ? 'Edit session' : 'Add session'"
        :description="`Between ${formatDateRange(event.starts_on, event.ends_on)}.`"
        :form="sessionForm"
        :form-key="sessionKey"
        :submit-label="editingSession ? 'Save' : 'Add session'"
    >
        <template #default="{ errors }">
            <FormField label="Name" for="session-name" :error="errors.name">
                <Input
                    id="session-name"
                    name="name"
                    :default-value="editingSession?.name"
                    placeholder="Day 1 Morning"
                    required
                    autofocus
                />
            </FormField>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="Starts"
                    for="session-start"
                    :error="errors.starts_at"
                >
                    <Input
                        id="session-start"
                        type="datetime-local"
                        name="starts_at"
                        :default-value="
                            editingSession?.starts_at ??
                            `${event.starts_on}T08:00`
                        "
                        required
                    />
                </FormField>
                <FormField
                    label="Ends"
                    for="session-end"
                    :error="errors.ends_at"
                >
                    <Input
                        id="session-end"
                        type="datetime-local"
                        name="ends_at"
                        :default-value="
                            editingSession?.ends_at ??
                            `${event.starts_on}T12:30`
                        "
                        required
                    />
                </FormField>
            </div>
        </template>
    </FormDialog>

    <!-- Booking -->
    <FormDialog
        v-model:open="bookingOpen"
        :title="
            editingBooking
                ? `Edit ${editingBooking.space_name} booking`
                : 'Book a space'
        "
        description="Two confirmed bookings of a space can never overlap. Save as a hold to pencil it in."
        :form="bookingForm"
        :form-key="bookingKey"
        :submit-label="editingBooking ? 'Save' : 'Book'"
    >
        <template #default="{ errors }">
            <FormField
                label="Space"
                for="booking-space"
                :error="errors.space_id"
            >
                <NativeSelect
                    id="booking-space"
                    name="space_id"
                    :options="
                        spaces.map((s) => ({
                            value: s.value,
                            label: s.capacity
                                ? `${s.label} · ${s.type_label} · ${s.capacity.toLocaleString()} people`
                                : `${s.label} · ${s.type_label}`,
                        }))
                    "
                    :default-value="editingBooking?.space_id"
                />
            </FormField>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="From"
                    for="booking-start"
                    :error="errors.starts_at"
                >
                    <Input
                        id="booking-start"
                        type="datetime-local"
                        name="starts_at"
                        :default-value="
                            editingBooking?.starts_at ??
                            `${event.starts_on}T07:00`
                        "
                        required
                    />
                </FormField>
                <FormField
                    label="Until"
                    for="booking-end"
                    :error="errors.ends_at"
                >
                    <Input
                        id="booking-end"
                        type="datetime-local"
                        name="ends_at"
                        :default-value="
                            editingBooking?.ends_at ?? `${event.ends_on}T18:00`
                        "
                        required
                    />
                </FormField>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <FormField
                    label="Setup before"
                    for="booking-setup"
                    hint="Minutes"
                    :error="errors.setup_minutes"
                >
                    <Input
                        id="booking-setup"
                        type="number"
                        name="setup_minutes"
                        min="0"
                        max="2880"
                        step="15"
                        :default-value="editingBooking?.setup_minutes ?? 0"
                    />
                </FormField>
                <FormField
                    label="Teardown after"
                    for="booking-teardown"
                    hint="Minutes"
                    :error="errors.teardown_minutes"
                >
                    <Input
                        id="booking-teardown"
                        type="number"
                        name="teardown_minutes"
                        min="0"
                        max="2880"
                        step="15"
                        :default-value="editingBooking?.teardown_minutes ?? 0"
                    />
                </FormField>
                <FormField
                    label="Status"
                    for="booking-status"
                    :error="errors.status"
                >
                    <NativeSelect
                        id="booking-status"
                        name="status"
                        :options="options.bookingStatuses"
                        :default-value="editingBooking?.status ?? 'confirmed'"
                    />
                </FormField>
            </div>
            <FormField
                label="Notes"
                for="booking-notes"
                optional
                :error="errors.notes"
            >
                <Input
                    id="booking-notes"
                    name="notes"
                    :default-value="editingBooking?.notes ?? ''"
                    placeholder="e.g. Marquee on the infield, PA from 06:00"
                />
            </FormField>
        </template>
    </FormDialog>

    <!-- Book several -->
    <FormDialog
        v-model:open="bulkOpen"
        title="Book several spaces"
        description="Same window for each. Spaces with a confirmed clash are skipped and listed afterwards."
        :form="bookingRoutes.bulk.form(event.id)"
        :form-key="bulkKey"
        :submit-label="`Book ${bulkSelected.length || ''} ${bulkSelected.length === 1 ? 'space' : 'spaces'}`"
        size="lg"
    >
        <template #default="{ errors }">
            <fieldset class="grid gap-2">
                <div class="flex items-center justify-between">
                    <legend class="text-sm font-medium">Spaces</legend>
                    <button
                        type="button"
                        class="text-xs font-medium text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                        @click="toggleAll"
                    >
                        {{
                            bulkSelected.length === spaces.length
                                ? 'Clear all'
                                : 'Select all'
                        }}
                    </button>
                </div>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label
                        v-for="space in spaces"
                        :key="space.value"
                        class="flex cursor-pointer items-center gap-3 rounded-lg border p-2.5 text-sm transition-all duration-200 hover:border-gold/60 has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50"
                        :class="
                            bulkSelected.includes(space.value)
                                ? 'border-gold bg-gold/10'
                                : 'bg-card'
                        "
                    >
                        <input
                            v-model="bulkSelected"
                            type="checkbox"
                            name="space_ids[]"
                            :value="space.value"
                            class="size-4 accent-[var(--color-gold)]"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium">{{
                                space.label
                            }}</span>
                            <span class="block text-xs text-muted-foreground"
                                >{{ space.type_label
                                }}<template
                                    v-if="bookedSpaceIds.has(space.value)"
                                >
                                    · already booked</template
                                ></span
                            >
                        </span>
                    </label>
                </div>
                <p
                    v-if="errors.space_ids || errors['space_ids.0']"
                    class="text-sm text-destructive"
                >
                    {{ errors.space_ids ?? errors['space_ids.0'] }}
                </p>
            </fieldset>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="From"
                    for="bulk-start"
                    :error="errors.starts_at"
                >
                    <Input
                        id="bulk-start"
                        type="datetime-local"
                        name="starts_at"
                        :default-value="`${event.starts_on}T07:00`"
                        required
                    />
                </FormField>
                <FormField label="Until" for="bulk-end" :error="errors.ends_at">
                    <Input
                        id="bulk-end"
                        type="datetime-local"
                        name="ends_at"
                        :default-value="`${event.ends_on}T18:00`"
                        required
                    />
                </FormField>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <FormField
                    label="Setup before"
                    for="bulk-setup"
                    hint="Minutes"
                    :error="errors.setup_minutes"
                >
                    <Input
                        id="bulk-setup"
                        type="number"
                        name="setup_minutes"
                        min="0"
                        max="2880"
                        step="15"
                        :default-value="60"
                    />
                </FormField>
                <FormField
                    label="Teardown after"
                    for="bulk-teardown"
                    hint="Minutes"
                    :error="errors.teardown_minutes"
                >
                    <Input
                        id="bulk-teardown"
                        type="number"
                        name="teardown_minutes"
                        min="0"
                        max="2880"
                        step="15"
                        :default-value="60"
                    />
                </FormField>
                <FormField
                    label="Status"
                    for="bulk-status"
                    :error="errors.status"
                >
                    <NativeSelect
                        id="bulk-status"
                        name="status"
                        :options="
                            options.bookingStatuses.filter(
                                (s) => s.value !== 'cancelled',
                            )
                        "
                        default-value="confirmed"
                    />
                </FormField>
            </div>
        </template>
    </FormDialog>

    <!-- Age group -->
    <FormDialog
        v-model:open="groupOpen"
        :title="editingGroup ? `Edit ${editingGroup.label}` : 'Add age group'"
        description="Athletes born between these dates (inclusive) are in this group."
        :form="groupForm"
        :form-key="groupKey"
        :submit-label="editingGroup ? 'Save' : 'Add group'"
    >
        <template #default="{ errors }">
            <div class="grid gap-4 sm:grid-cols-3">
                <FormField
                    label="Code"
                    for="group-code"
                    :error="errors.code"
                    class="sm:col-span-1"
                >
                    <Input
                        id="group-code"
                        name="code"
                        :default-value="editingGroup?.code"
                        placeholder="U17"
                        class="uppercase"
                        required
                        autofocus
                    />
                </FormField>
                <FormField
                    label="Gender"
                    for="group-gender"
                    :error="errors.gender"
                    class="sm:col-span-2"
                >
                    <NativeSelect
                        id="group-gender"
                        name="gender"
                        :options="options.genders"
                        :default-value="editingGroup?.gender ?? 'female'"
                    />
                </FormField>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="Born on or after"
                    for="group-from"
                    :error="errors.dob_from"
                >
                    <Input
                        id="group-from"
                        type="date"
                        name="dob_from"
                        :default-value="editingGroup?.dob_from"
                        required
                    />
                </FormField>
                <FormField
                    label="Born on or before"
                    for="group-to"
                    :error="errors.dob_to"
                >
                    <Input
                        id="group-to"
                        type="date"
                        name="dob_to"
                        :default-value="editingGroup?.dob_to"
                        required
                    />
                </FormField>
            </div>
            <FormField
                label="Sort order"
                for="group-sort"
                optional
                hint="Lower numbers are listed first."
                :error="errors.sort"
            >
                <Input
                    id="group-sort"
                    type="number"
                    name="sort"
                    min="0"
                    max="999"
                    :default-value="editingGroup?.sort ?? ''"
                />
            </FormField>
        </template>
    </FormDialog>

    <ConfirmDialog
        v-model:open="confirmOpen"
        :title="confirm?.title ?? ''"
        :description="confirm?.description"
        :action="confirm?.action ?? null"
    />
</template>
