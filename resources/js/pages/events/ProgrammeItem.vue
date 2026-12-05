<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    CalendarClock,
    CircleSlash,
    ClipboardCheck,
    Clock,
    FileDown,
    Flag,
    MapPin,
    Pencil,
    Plus,
    RotateCcw,
    Ruler,
    Settings2,
    Shuffle,
    Timer,
    Trash2,
    Trophy,
    UserPlus,
    UsersRound,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/arena/ConfirmDialog.vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import FormDialog from '@/components/arena/FormDialog.vue';
import FormField from '@/components/arena/FormField.vue';
import NativeSelect from '@/components/arena/NativeSelect.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import SwitchField from '@/components/arena/SwitchField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatTime } from '@/lib/format';
import { index, programme, show } from '@/routes/events';
import * as entryRoutes from '@/routes/events/entries';
import * as programmeRoutes from '@/routes/events/programme';
import * as heatRoutes from '@/routes/events/programme/heats';
import { pad as judgePad } from '@/routes/judge';
import { pad as trackPad } from '@/routes/track';
import type {
    CompetitionEvent,
    CompetitionRound,
    DrawMode,
    DrawSettings,
    EligibleAthlete,
    ItemEntry,
    Option,
    ProgrammeItem,
} from '@/types/arena';
import type { RouteDefinition } from '@/wayfinder';

const props = defineProps<{
    event: CompetitionEvent;
    item: ProgrammeItem;
    can: { entries: boolean; competition: boolean };
    entries: ItemEntry[];
    eligible: EligibleAthlete[];
    squadPool: { id: number; name: string; organisation_id: number }[];
    schools: Option[];
    round: CompetitionRound | null;
    draw: DrawSettings;
    field: FieldRules | null;
    track: TrackRules | null;
}>();

type FieldRules = {
    kind: 'horizontal' | 'vertical';
    rounds: number;
    cut: number;
    finalists: number;
    start_height: number;
    increment: number;
    jump_off: boolean;
};

type TrackRules = { mode: 'lane' | 'place' | null; watches: number };

const page = usePage();
const canJudge = computed(
    () => page.props.auth.can?.['results.enter-field'] === true,
);
const canStart = computed(
    () => page.props.auth.can?.['results.start'] === true,
);
const canTime = computed(
    () => page.props.auth.can?.['results.enter-track'] === true,
);
const trackOpen = ref(false);
const trackKey = ref(0);

function openTrackRules(): void {
    trackKey.value++;
    trackOpen.value = true;
}
const fieldOpen = ref(false);
const fieldKey = ref(0);

function openFieldRules(): void {
    fieldKey.value++;
    fieldOpen.value = true;
}

defineOptions({
    layout: (props: { event: CompetitionEvent; item: ProgrammeItem }) => ({
        breadcrumbs: [
            { title: 'Events', href: index() },
            { title: props.event.name, href: show(props.event.id) },
            { title: 'Programme', href: programme(props.event.id) },
            {
                title: props.item.title,
                href: programmeRoutes.show([props.event.id, props.item.id]),
            },
        ],
    }),
});

type Tab = 'entries' | 'start-list';
const tab = ref<Tab>(props.round ? 'start-list' : 'entries');

const active = computed(() =>
    props.entries.filter((e) => e.status === 'entered'),
);

const tabs = computed(() => [
    {
        value: 'entries' as Tab,
        label: props.item.is_relay ? 'Teams' : 'Entries',
        count: active.value.length,
    },
    {
        value: 'start-list' as Tab,
        label: props.draw.mode === 'flights' ? 'Order' : 'Heats',
        count: props.round?.units.length ?? null,
    },
]);

const isField = computed(() => props.draw.mode === 'flights');
const markHint = computed(() =>
    props.item.unit === 'time'
        ? 'Like 12.45 or 2:05.30'
        : 'In metres, like 5.42',
);

/* ---------- entries list ---------- */
const search = ref('');
const shown = computed(() => {
    const q = search.value.trim().toLowerCase();

    return q === ''
        ? props.entries
        : props.entries.filter((e) =>
              [e.name, e.school, e.athlete_number ?? '', String(e.bib ?? '')]
                  .join(' ')
                  .toLowerCase()
                  .includes(q),
          );
});

function placementLabel(entry: ItemEntry): string | null {
    if (!entry.placement || !props.round) {
        return null;
    }

    const unit = props.round.units.find(
        (u) => u.number === entry.placement?.unit,
    );
    const where = entry.placement.lane
        ? `Lane ${entry.placement.lane}`
        : `#${entry.placement.position}`;

    return `${unit?.label ?? ''} · ${where}`;
}

/* ---------- add athletes ---------- */
const addOpen = ref(false);
const addKey = ref(0);
const addSearch = ref('');
const picked = ref<number[]>([]);

const eligibleShown = computed(() => {
    const q = addSearch.value.trim().toLowerCase();

    return props.eligible.filter(
        (a) =>
            q === '' ||
            `${a.name} ${a.school} ${a.athlete_number ?? ''}`
                .toLowerCase()
                .includes(q),
    );
});

function openAdd(): void {
    picked.value = [];
    addSearch.value = '';
    addKey.value++;
    addOpen.value = true;
}

function togglePick(id: number): void {
    picked.value = picked.value.includes(id)
        ? picked.value.filter((x) => x !== id)
        : [...picked.value, id];
}

/* ---------- edit one entry ---------- */
const editOpen = ref(false);
const editKey = ref(0);
const editing = ref<ItemEntry | null>(null);

function openEdit(entry: ItemEntry): void {
    editing.value = entry;
    editKey.value++;

    if (entry.athlete_id === null) {
        openTeam(entry);

        return;
    }

    editOpen.value = true;
}

const statusOptions: Option[] = [
    { value: 'entered', label: 'Entered' },
    { value: 'withdrawn', label: 'Withdrawn (non-starter)' },
];

/* ---------- relay teams ---------- */
const teamOpen = ref(false);
const teamKey = ref(0);
const teamEntry = ref<ItemEntry | null>(null);
const teamSchool = ref('');
const teamMembers = ref<number[]>([]);

const maxSquad = computed(
    () => (props.item.relay_legs ?? 4) + props.event.rules.relay_reserves,
);

const squad = computed(() =>
    props.squadPool.filter(
        (a) => String(a.organisation_id) === teamSchool.value,
    ),
);

function openTeam(entry: ItemEntry | null): void {
    teamEntry.value = entry;
    teamSchool.value = entry
        ? String(entry.organisation_id)
        : (props.schools[0]?.value ?? '');
    teamMembers.value = entry ? [...entry.members] : [];
    teamKey.value++;
    teamOpen.value = true;
}

function toggleMember(id: number): void {
    if (teamMembers.value.includes(id)) {
        teamMembers.value = teamMembers.value.filter((x) => x !== id);
    } else if (teamMembers.value.length < maxSquad.value) {
        teamMembers.value = [...teamMembers.value, id];
    }
}

const teamForm = computed(() =>
    teamEntry.value
        ? entryRoutes.update.form([props.event.id, teamEntry.value.id])
        : entryRoutes.relay.form(props.event.id),
);

/* ---------- remove / withdraw ---------- */
const confirmOpen = ref(false);
const confirmTitle = ref('');
const confirmText = ref('');
const confirmLabel = ref('Remove');
const confirmAction = ref<RouteDefinition<'delete'> | null>(null);

function askRemove(entry: ItemEntry): void {
    const placed = entry.placement !== null;
    confirmTitle.value = placed
        ? `Withdraw ${entry.name}?`
        : `Remove ${entry.name}?`;
    confirmText.value = placed
        ? 'They are already in the start list, so they stay there marked as a non-starter.'
        : 'The entry is deleted. You can enter them again later.';
    confirmLabel.value = placed ? 'Withdraw' : 'Remove';
    confirmAction.value = entryRoutes.destroy([props.event.id, entry.id]);
    confirmOpen.value = true;
}

function askClear(): void {
    confirmTitle.value = 'Clear the start list?';
    confirmText.value =
        'Every heat or flight is removed. Entries stay; draw again when ready.';
    confirmLabel.value = 'Clear';
    confirmAction.value = heatRoutes.clear([props.event.id, props.item.id]);
    confirmOpen.value = true;
}

/* ---------- draw ---------- */
const drawOpen = ref(false);
const drawKey = ref(0);
const mode = ref<DrawMode>(props.draw.mode);
const laneFrom = ref('1');
const laneTo = ref('8');
const perUnit = ref(12);

const modeOptions = [
    { value: 'lanes' as DrawMode, label: 'Lanes' },
    { value: 'waterfall' as DrawMode, label: 'Waterfall' },
    { value: 'flights' as DrawMode, label: 'Flights' },
];

const laneOptions = computed(() =>
    Array.from({ length: props.draw.lane_count }, (_, i) => ({
        value: String(i + 1),
        label: `Lane ${i + 1}`,
    })),
);

function openDraw(): void {
    mode.value = props.draw.mode;
    laneFrom.value = String(props.draw.lanes[0] ?? 1);
    laneTo.value = String(
        props.draw.lanes[props.draw.lanes.length - 1] ?? props.draw.lane_count,
    );
    perUnit.value = props.draw.max_per_unit;
    drawKey.value++;
    drawOpen.value = true;
}

const capacity = computed(() =>
    mode.value === 'lanes'
        ? Math.max(0, Number(laneTo.value) - Number(laneFrom.value) + 1)
        : Math.max(1, perUnit.value || 1),
);

const drawPreview = computed(() => {
    const n = active.value.length;
    const units = capacity.value > 0 ? Math.ceil(n / capacity.value) : 0;
    const noun =
        mode.value === 'flights'
            ? units === 1
                ? 'flight'
                : 'flights'
            : units === 1
              ? 'final'
              : 'heats';

    return { n, units, noun };
});

const modeHelp: Record<DrawMode, string> = {
    lanes: 'Sprints and hurdles: one athlete per lane, fastest in the middle lanes.',
    waterfall:
        'Middle and long distance: a curved start line, no lanes, up to the number you set.',
    flights:
        'Field events: athletes take turns in a random order, best seeds in the last flight.',
};
</script>

<template>
    <Head :title="`${item.title} · ${event.name}`" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            :eyebrow="`${item.discipline_type_label} · ${item.age_group.label}`"
            :title="item.title"
        >
            <template #meta>
                <div
                    class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground"
                >
                    <span class="inline-flex items-center gap-1.5 tabular">
                        <CalendarClock class="size-4" />
                        {{
                            item.scheduled_at
                                ? `${formatDate(item.scheduled_at, 'short')} · ${formatTime(item.scheduled_at)}`
                                : 'No time set'
                        }}
                    </span>
                    <span
                        v-if="item.space_name"
                        class="inline-flex items-center gap-1.5"
                        ><MapPin class="size-4" /> {{ item.space_name }}</span
                    >
                    <span
                        v-if="item.session_name"
                        class="inline-flex items-center gap-1.5"
                        ><Clock class="size-4" /> {{ item.session_name }}</span
                    >
                    <span class="inline-flex items-center gap-1.5"
                        ><UsersRound class="size-4" />
                        {{ item.entry_limit }} per school</span
                    >
                    <span
                        v-if="event.entries_locked"
                        class="chip bg-warning/10 text-warning"
                        >Entries closed · late changes only</span
                    >
                </div>
            </template>
            <template #actions>
                <Button v-if="round" variant="outline" as-child>
                    <a
                        :href="
                            programmeRoutes.startList([event.id, item.id]).url
                        "
                        target="_blank"
                    >
                        <FileDown class="size-4" /> Start list PDF
                    </a>
                </Button>
            </template>
        </PageHeader>

        <div
            class="flex animate-rise flex-wrap items-center justify-between gap-3 [--i:1]"
        >
            <SegmentedControl
                v-model="tab"
                :options="tabs"
                label="Item parts"
            />
            <div class="flex flex-wrap gap-2">
                <template v-if="tab === 'entries' && can.entries">
                    <Button v-if="item.is_relay" @click="openTeam(null)">
                        <Plus class="size-4" /> Add team
                    </Button>
                    <Button
                        v-else
                        :disabled="!eligible.length"
                        @click="openAdd"
                    >
                        <UserPlus class="size-4" /> Add athletes
                    </Button>
                </template>
                <template
                    v-else-if="
                        tab === 'start-list' && can.competition && !draw.started
                    "
                >
                    <Button v-if="round" variant="ghost" @click="askClear">
                        <Trash2 class="size-4" /> Clear
                    </Button>
                    <Button
                        :variant="round ? 'outline' : 'default'"
                        :disabled="!active.length"
                        @click="openDraw"
                    >
                        <RotateCcw v-if="round" class="size-4" />
                        <Shuffle v-else class="size-4" />
                        {{ round ? 'Redraw' : 'Draw start list' }}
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
            <!-- Entries -->
            <div v-if="tab === 'entries'" key="entries" class="grid gap-4">
                <template v-if="entries.length">
                    <SearchInput
                        v-model="search"
                        :placeholder="
                            item.is_relay ? 'Find a team…' : 'Find an athlete…'
                        "
                    />

                    <div class="overflow-hidden rounded-2xl border">
                        <div
                            class="hidden grid-cols-[4rem_minmax(0,2fr)_minmax(0,1.3fr)_6rem_minmax(0,1.2fr)_5.5rem] gap-3 border-b bg-muted/40 px-4 py-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase md:grid"
                        >
                            <span>Bib</span>
                            <span>{{
                                item.is_relay ? 'Team' : 'Athlete'
                            }}</span>
                            <span>School</span>
                            <span>Seed</span>
                            <span>Status</span>
                            <span />
                        </div>
                        <TransitionGroup
                            tag="ul"
                            class="divide-y"
                            enter-active-class="transition duration-300"
                            enter-from-class="opacity-0 -translate-x-2"
                            leave-active-class="transition duration-200 absolute"
                            leave-to-class="opacity-0"
                        >
                            <li
                                v-for="entry in shown"
                                :key="entry.id"
                                class="group grid grid-cols-[3rem_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 px-4 py-3 transition hover:bg-muted/30 md:grid-cols-[4rem_minmax(0,2fr)_minmax(0,1.3fr)_6rem_minmax(0,1.2fr)_5.5rem]"
                                :class="{
                                    'opacity-60': entry.status === 'withdrawn',
                                }"
                            >
                                <span
                                    class="font-display text-lg font-bold tabular"
                                    :class="
                                        entry.bib
                                            ? 'text-foreground'
                                            : 'text-muted-foreground/50'
                                    "
                                    >{{ entry.bib ?? '—' }}</span
                                >
                                <div class="min-w-0">
                                    <div
                                        class="truncate font-medium"
                                        :class="{
                                            'line-through':
                                                entry.status === 'withdrawn',
                                        }"
                                    >
                                        {{ entry.name }}
                                    </div>
                                    <div
                                        class="truncate text-xs text-muted-foreground"
                                    >
                                        <template v-if="entry.athlete_id">{{
                                            entry.athlete_number
                                        }}</template>
                                        <template v-else>{{
                                            entry.member_names.length
                                                ? entry.member_names.join(', ')
                                                : 'No squad named yet'
                                        }}</template>
                                        <span class="md:hidden">
                                            · {{ entry.school }}</span
                                        >
                                    </div>
                                </div>
                                <span
                                    class="hidden truncate text-sm md:block"
                                    >{{ entry.school }}</span
                                >
                                <span
                                    class="col-start-2 text-sm tabular md:col-start-auto"
                                    :class="{
                                        'text-muted-foreground':
                                            !entry.seed_mark,
                                    }"
                                    >{{ entry.seed_mark ?? 'No mark' }}</span
                                >
                                <div
                                    class="col-start-2 flex flex-wrap gap-1 md:col-start-auto"
                                >
                                    <span
                                        v-if="entry.status === 'withdrawn'"
                                        class="chip bg-destructive/10 text-destructive"
                                        ><CircleSlash class="size-3" />
                                        Withdrawn</span
                                    >
                                    <span
                                        v-if="entry.is_late"
                                        class="chip bg-warning/10 text-warning"
                                        >Late</span
                                    >
                                    <span
                                        v-if="placementLabel(entry)"
                                        class="chip bg-gold/15 text-foreground"
                                        >{{ placementLabel(entry) }}</span
                                    >
                                </div>
                                <div
                                    v-if="can.entries"
                                    class="col-start-3 row-span-2 row-start-1 flex justify-end gap-0.5 transition-opacity sm:opacity-0 sm:group-hover:opacity-100 sm:focus-within:opacity-100 md:col-start-auto md:row-span-1"
                                >
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Edit ${entry.name}`"
                                        @click="openEdit(entry)"
                                    >
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button
                                        v-if="entry.status === 'entered'"
                                        variant="ghost"
                                        size="icon"
                                        class="text-destructive hover:text-destructive"
                                        :aria-label="`Remove ${entry.name}`"
                                        @click="askRemove(entry)"
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </div>
                            </li>
                        </TransitionGroup>
                        <p
                            v-if="!shown.length"
                            class="px-4 py-8 text-center text-sm text-muted-foreground"
                        >
                            Nobody matches that search.
                        </p>
                    </div>
                </template>
                <EmptyState
                    v-else
                    :icon="UsersRound"
                    :title="item.is_relay ? 'No teams yet' : 'No entries yet'"
                    :description="
                        item.is_relay
                            ? 'Schools enter relay teams from the Entries page, or add one here.'
                            : 'Schools enter athletes from the Entries page, or add them here.'
                    "
                >
                    <template v-if="can.entries">
                        <Button v-if="item.is_relay" @click="openTeam(null)">
                            <Plus class="size-4" /> Add team
                        </Button>
                        <Button
                            v-else
                            :disabled="!eligible.length"
                            @click="openAdd"
                        >
                            <UserPlus class="size-4" /> Add athletes
                        </Button>
                    </template>
                </EmptyState>
            </div>

            <!-- Start list -->
            <div v-else key="start-list" class="grid gap-4">
                <template v-if="round">
                    <div
                        class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground"
                    >
                        <span class="chip bg-ink text-gold">{{
                            round.type_label
                        }}</span>
                        <span
                            v-if="
                                round.qualify_by_place || round.qualify_by_time
                            "
                        >
                            Qualify:
                            <template v-if="round.qualify_by_place"
                                >first {{ round.qualify_by_place }} in each
                                heat</template
                            >
                            <template
                                v-if="
                                    round.qualify_by_place &&
                                    round.qualify_by_time
                                "
                            >
                                +
                            </template>
                            <template v-if="round.qualify_by_time"
                                >next
                                {{ round.qualify_by_time }} fastest</template
                            >
                        </span>
                        <span v-if="draw.started" class="chip"
                            >Started · draw locked</span
                        >
                    </div>

                    <div
                        v-if="field"
                        class="flex animate-rise flex-wrap items-center gap-3 rounded-2xl border bg-card p-3 pl-4"
                    >
                        <Ruler class="size-5 text-gold" />
                        <span class="text-sm">
                            <template v-if="field.kind === 'horizontal'">
                                <b>{{ field.rounds }}</b> attempts each
                                <template v-if="field.rounds > field.cut">
                                    · top <b>{{ field.finalists }}</b> get
                                    {{ field.rounds - field.cut }} more after
                                    round {{ field.cut }}
                                </template>
                            </template>
                            <template v-else>
                                Bar starts at
                                <b class="tabular"
                                    >{{
                                        (field.start_height / 1000).toFixed(2)
                                    }}
                                    m</b
                                >
                                · raised
                                <b>{{ field.increment / 10 }} cm</b> at a time
                                <template v-if="field.jump_off">
                                    · jump-off for first</template
                                >
                            </template>
                        </span>
                        <Button
                            v-if="can.competition"
                            variant="ghost"
                            size="sm"
                            class="ml-auto"
                            @click="openFieldRules"
                        >
                            <Settings2 class="size-4" /> Field rules
                        </Button>
                    </div>

                    <div
                        v-if="track"
                        class="flex animate-rise flex-wrap items-center gap-3 rounded-2xl border bg-card p-3 pl-4"
                    >
                        <Timer class="size-5 text-gold" />
                        <span class="text-sm">
                            Hand timing by
                            <b>{{
                                track.mode === 'place'
                                    ? 'finishing place'
                                    : track.mode === 'lane'
                                      ? 'lane'
                                      : 'lane when every athlete has one'
                            }}</b>
                            ·
                            <b>{{ track.watches }}</b>
                            {{ track.watches === 1 ? 'watch' : 'watches' }}
                            each
                        </span>
                        <Button
                            v-if="can.competition && !draw.started"
                            variant="ghost"
                            size="sm"
                            class="ml-auto"
                            @click="openTrackRules"
                        >
                            <Settings2 class="size-4" /> Timing rules
                        </Button>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-2 2xl:grid-cols-3">
                        <article
                            v-for="(unit, u) in round.units"
                            :key="unit.id"
                            class="animate-rise overflow-hidden rounded-2xl border bg-card"
                            :style="{ '--i': u }"
                        >
                            <header
                                class="flex items-center justify-between bg-ink track-lines px-4 py-3 text-white"
                            >
                                <h3
                                    class="font-display text-xl font-bold tracking-wide text-gold uppercase"
                                >
                                    {{ unit.label }}
                                </h3>
                                <span
                                    class="flex items-center gap-3 text-xs text-white/70"
                                >
                                    <span
                                        >{{ unit.positions.length }} ·
                                        {{ unit.status_label }}</span
                                    >
                                    <Link
                                        v-if="field && canJudge"
                                        :href="judgePad(unit.id)"
                                        class="inline-flex h-8 items-center gap-1.5 rounded-full bg-gold px-3 font-semibold text-ink transition hover:brightness-110 active:scale-95"
                                    >
                                        <Ruler class="size-3.5" /> Judge
                                    </Link>
                                    <template v-if="track">
                                        <Link
                                            v-if="canStart"
                                            :href="
                                                trackPad([unit.id, 'starter'])
                                            "
                                            class="inline-flex size-8 items-center justify-center rounded-full bg-white/10 transition hover:bg-gold hover:text-ink active:scale-95"
                                            title="Starter"
                                            aria-label="Starter pad"
                                        >
                                            <Flag class="size-3.5" />
                                        </Link>
                                        <Link
                                            v-if="canTime"
                                            :href="
                                                trackPad([
                                                    unit.id,
                                                    'timekeeper',
                                                ])
                                            "
                                            class="inline-flex size-8 items-center justify-center rounded-full bg-white/10 transition hover:bg-gold hover:text-ink active:scale-95"
                                            title="Timekeeper"
                                            aria-label="Timekeeper pad"
                                        >
                                            <Timer class="size-3.5" />
                                        </Link>
                                        <Link
                                            v-if="canTime"
                                            :href="trackPad([unit.id, 'desk'])"
                                            class="inline-flex h-8 items-center gap-1.5 rounded-full bg-gold px-3 font-semibold text-ink transition hover:brightness-110 active:scale-95"
                                        >
                                            <ClipboardCheck class="size-3.5" />
                                            Desk
                                        </Link>
                                    </template>
                                </span>
                            </header>
                            <ol class="divide-y">
                                <li
                                    v-for="position in unit.positions"
                                    :key="position.entry_id"
                                    class="grid grid-cols-[2.5rem_3rem_minmax(0,1fr)_auto] items-center gap-3 px-4 py-2 text-sm"
                                    :class="{
                                        'text-muted-foreground line-through':
                                            position.withdrawn,
                                    }"
                                >
                                    <span
                                        class="grid size-8 place-items-center rounded-lg bg-muted font-display font-bold tabular"
                                        :title="
                                            position.lane
                                                ? `Lane ${position.lane}`
                                                : `Order ${position.position}`
                                        "
                                        >{{
                                            position.lane ?? position.position
                                        }}</span
                                    >
                                    <span class="font-semibold tabular">{{
                                        position.bib ?? '—'
                                    }}</span>
                                    <div class="min-w-0">
                                        <div class="truncate font-medium">
                                            {{ position.name }}
                                        </div>
                                        <div
                                            class="truncate text-xs text-muted-foreground"
                                        >
                                            {{ position.school }}
                                        </div>
                                    </div>
                                    <span
                                        class="text-muted-foreground tabular"
                                        >{{ position.seed_mark ?? '' }}</span
                                    >
                                </li>
                            </ol>
                        </article>
                    </div>
                </template>
                <EmptyState
                    v-else
                    :icon="isField ? Flag : Trophy"
                    title="Not drawn yet"
                    :description="
                        active.length
                            ? `${active.length} entries are waiting. Drawing seeds them by their marks into ${isField ? 'flights' : 'heats and lanes'}.`
                            : 'Once athletes are entered you can seed them into heats or flights.'
                    "
                >
                    <Button
                        v-if="can.competition"
                        :disabled="!active.length"
                        @click="openDraw"
                    >
                        <Shuffle class="size-4" /> Draw start list
                    </Button>
                </EmptyState>
            </div>
        </Transition>
    </div>

    <!-- Add athletes -->
    <FormDialog
        v-model:open="addOpen"
        :form-key="addKey"
        title="Add athletes"
        :description="`Eligible for ${item.age_group.label}. Anyone breaking a rule is skipped and named.`"
        size="lg"
        :form="entryRoutes.store.form(event.id)"
        :submit-label="
            picked.length ? `Enter ${picked.length}` : 'Enter athletes'
        "
    >
        <template #default="{ errors }">
            <input type="hidden" name="programme_item_id" :value="item.id" />
            <input
                v-for="id in picked"
                :key="id"
                type="hidden"
                name="athlete_ids[]"
                :value="id"
            />
            <SearchInput
                v-model="addSearch"
                placeholder="Name, school or number…"
                class="sm:max-w-none"
            />
            <ul
                class="max-h-[45dvh] divide-y overflow-y-auto rounded-xl border"
            >
                <li v-for="athlete in eligibleShown" :key="athlete.id">
                    <button
                        type="button"
                        class="flex w-full items-center gap-3 px-3 py-2 text-left transition hover:bg-muted/40"
                        :class="{
                            'bg-gold/10': picked.includes(athlete.id),
                        }"
                        @click="togglePick(athlete.id)"
                    >
                        <span
                            class="grid size-5 shrink-0 place-items-center rounded border transition"
                            :class="
                                picked.includes(athlete.id)
                                    ? 'border-gold bg-gold text-ink'
                                    : ''
                            "
                        >
                            <svg
                                v-if="picked.includes(athlete.id)"
                                viewBox="0 0 16 16"
                                class="size-3.5 animate-in zoom-in-50"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2.5"
                            >
                                <path d="M3 8.5 6.5 12 13 4.5" />
                            </svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium">
                                {{ athlete.name }}
                            </div>
                            <div class="truncate text-xs text-muted-foreground">
                                {{ athlete.school }} ·
                                {{ athlete.athlete_number }} · born
                                {{ formatDate(athlete.dob, 'short') }}
                            </div>
                        </div>
                    </button>
                </li>
                <li
                    v-if="!eligibleShown.length"
                    class="px-3 py-6 text-center text-sm text-muted-foreground"
                >
                    No eligible athletes match.
                </li>
            </ul>
            <p
                v-if="errors.athlete_ids || errors.entries"
                class="text-sm text-destructive"
            >
                {{ errors.athlete_ids ?? errors.entries }}
            </p>
        </template>
    </FormDialog>

    <!-- Field rules -->
    <FormDialog
        v-if="field"
        v-model:open="fieldOpen"
        :form-key="fieldKey"
        title="Field rules"
        :description="
            field.kind === 'horizontal'
                ? 'Attempts per athlete and the cut to the final rounds.'
                : 'Where the bar starts and how far it goes up each time. Judges can still set any height on the pad.'
        "
        :form="programmeRoutes.fieldRules.form([event.id, item.id])"
    >
        <template #default="{ errors }">
            <template v-if="field.kind === 'horizontal'">
                <div class="grid grid-cols-3 gap-3">
                    <FormField
                        label="Attempts"
                        for="field-rounds"
                        :error="errors.rounds"
                    >
                        <NativeSelect
                            id="field-rounds"
                            name="rounds"
                            :options="
                                [1, 2, 3, 4, 5, 6].map((n) => ({
                                    value: String(n),
                                    label: String(n),
                                }))
                            "
                            :default-value="String(field.rounds)"
                        />
                    </FormField>
                    <FormField
                        label="Cut after round"
                        for="field-cut"
                        :error="errors.cut"
                    >
                        <NativeSelect
                            id="field-cut"
                            name="cut"
                            :options="
                                [1, 2, 3, 4, 5, 6].map((n) => ({
                                    value: String(n),
                                    label: String(n),
                                }))
                            "
                            :default-value="String(field.cut)"
                        />
                    </FormField>
                    <FormField
                        label="Finalists"
                        for="field-finalists"
                        :error="errors.finalists"
                    >
                        <Input
                            id="field-finalists"
                            name="finalists"
                            type="number"
                            min="1"
                            max="12"
                            :default-value="field.finalists"
                            class="tabular"
                        />
                    </FormField>
                </div>
                <p class="text-xs text-muted-foreground">
                    With the cut on the last round everyone gets every attempt.
                    After the cut the order is reversed: the leader jumps last.
                </p>
            </template>
            <template v-else>
                <div class="grid grid-cols-2 gap-3">
                    <FormField
                        label="Start height (m)"
                        for="field-start"
                        :error="errors.start_height"
                    >
                        <Input
                            id="field-start"
                            name="start_height"
                            inputmode="decimal"
                            :default-value="
                                (field.start_height / 1000).toFixed(2)
                            "
                            class="tabular"
                        />
                    </FormField>
                    <FormField
                        label="Raise by (cm)"
                        for="field-increment"
                        :error="errors.increment"
                    >
                        <Input
                            id="field-increment"
                            name="increment"
                            type="number"
                            min="1"
                            max="50"
                            :default-value="field.increment / 10"
                            class="tabular"
                        />
                    </FormField>
                </div>
                <SwitchField
                    name="jump_off"
                    label="Jump-off for first place"
                    description="When athletes tie for first after count-back, mark them for a jump-off."
                    :default-value="field.jump_off"
                />
            </template>
        </template>
    </FormDialog>

    <!-- Track timing rules -->
    <FormDialog
        v-if="track"
        v-model:open="trackOpen"
        :form-key="trackKey"
        title="Timing rules"
        description="How the timekeepers share the work. Locked once the first heat starts."
        :form="programmeRoutes.trackRules.form([event.id, item.id])"
    >
        <template #default="{ errors }">
            <div class="grid grid-cols-2 gap-3">
                <FormField
                    label="Time by"
                    for="track-mode"
                    :error="errors.mode"
                >
                    <NativeSelect
                        id="track-mode"
                        name="mode"
                        :options="[
                            { value: '', label: 'Automatic' },
                            { value: 'lane', label: 'Lane' },
                            { value: 'place', label: 'Finishing place' },
                        ]"
                        :default-value="track.mode ?? ''"
                    />
                </FormField>
                <FormField
                    label="Watches each"
                    for="track-watches"
                    :error="errors.watches"
                >
                    <NativeSelect
                        id="track-watches"
                        name="watches"
                        :options="
                            [1, 2, 3].map((n) => ({
                                value: String(n),
                                label: String(n),
                            }))
                        "
                        :default-value="String(track.watches)"
                    />
                </FormField>
            </div>
            <p class="text-xs text-muted-foreground">
                Automatic times by lane when every athlete has one, otherwise by
                finishing place (distance races). With three watches the middle
                time counts; with two, the slower one.
            </p>
        </template>
    </FormDialog>

    <!-- Edit an individual entry -->
    <FormDialog
        v-if="editing && editing.athlete_id"
        v-model:open="editOpen"
        :form-key="editKey"
        :title="editing.name"
        description="Seed mark and status for this event."
        :form="entryRoutes.update.form([event.id, editing.id])"
    >
        <template #default="{ errors }">
            <FormField
                label="Seed mark"
                for="entry-seed"
                optional
                :hint="markHint"
                :error="errors.seed_mark"
            >
                <Input
                    id="entry-seed"
                    name="seed_mark"
                    :default-value="editing.seed_mark ?? ''"
                    class="w-40 tabular"
                    autocomplete="off"
                />
            </FormField>
            <FormField label="Status" for="entry-status" :error="errors.status">
                <NativeSelect
                    id="entry-status"
                    name="status"
                    :options="statusOptions"
                    :default-value="editing.status"
                />
            </FormField>
            <p v-if="errors.entries" class="text-sm text-destructive">
                {{ errors.entries }}
            </p>
        </template>
    </FormDialog>

    <!-- Relay team -->
    <FormDialog
        v-model:open="teamOpen"
        :form-key="teamKey"
        :title="teamEntry ? `Edit ${teamEntry.name}` : 'Add relay team'"
        :description="`${item.relay_legs ?? 4} runners plus up to ${event.rules.relay_reserves} reserves.`"
        size="lg"
        :form="teamForm"
    >
        <template #default="{ errors }">
            <input type="hidden" name="programme_item_id" :value="item.id" />
            <input
                v-for="id in teamMembers"
                :key="id"
                type="hidden"
                name="members[]"
                :value="id"
            />
            <input
                v-if="teamEntry"
                type="hidden"
                name="status"
                :value="teamEntry.status"
            />
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="School"
                    for="team-school"
                    :error="errors.organisation_id"
                >
                    <NativeSelect
                        id="team-school"
                        v-model="teamSchool"
                        name="organisation_id"
                        :options="schools"
                        @change="teamMembers = []"
                    />
                </FormField>
                <FormField
                    label="Team name"
                    for="team-name"
                    optional
                    hint="Defaults to the school's short name."
                    :error="errors.team_name"
                >
                    <Input
                        id="team-name"
                        name="team_name"
                        :default-value="teamEntry?.team_name ?? ''"
                    />
                </FormField>
            </div>
            <FormField
                :label="`Squad (${teamMembers.length}/${maxSquad})`"
                optional
                :error="errors.members ?? errors['members.0']"
            >
                <div v-if="squad.length" class="flex flex-wrap gap-2">
                    <button
                        v-for="athlete in squad"
                        :key="athlete.id"
                        type="button"
                        class="pick"
                        :data-on="teamMembers.includes(athlete.id) || undefined"
                        :disabled="
                            !teamMembers.includes(athlete.id) &&
                            teamMembers.length >= maxSquad
                        "
                        @click="toggleMember(athlete.id)"
                    >
                        {{ athlete.name }}
                    </button>
                </div>
                <p v-else class="text-sm text-muted-foreground">
                    No eligible athletes from this school.
                </p>
            </FormField>
            <FormField
                label="Seed time"
                for="team-seed"
                optional
                :hint="markHint"
                :error="errors.seed_mark"
            >
                <Input
                    id="team-seed"
                    name="seed_mark"
                    :default-value="teamEntry?.seed_mark ?? ''"
                    class="w-40 tabular"
                    autocomplete="off"
                />
            </FormField>
            <p v-if="errors.entries" class="text-sm text-destructive">
                {{ errors.entries }}
            </p>
        </template>
    </FormDialog>

    <!-- Draw -->
    <FormDialog
        v-model:open="drawOpen"
        :form-key="drawKey"
        :title="round ? 'Redraw the start list' : 'Draw the start list'"
        description="Athletes are ranked by seed mark; those without a mark are drawn at random after them."
        size="lg"
        :form="programmeRoutes.heats.form([event.id, item.id])"
        :submit-label="round ? 'Redraw' : 'Draw'"
    >
        <template #default="{ errors }">
            <input type="hidden" name="mode" :value="mode" />
            <div class="grid gap-2">
                <SegmentedControl
                    v-model="mode"
                    :options="modeOptions"
                    label="Draw type"
                />
                <p class="text-sm text-muted-foreground">
                    {{ modeHelp[mode] }}
                </p>
                <p v-if="errors.mode" class="text-sm text-destructive">
                    {{ errors.mode }}
                </p>
            </div>

            <div v-if="mode === 'lanes'" class="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="First lane"
                    for="lane-from"
                    :error="errors.lane_from"
                >
                    <NativeSelect
                        id="lane-from"
                        v-model="laneFrom"
                        name="lane_from"
                        :options="laneOptions"
                    />
                </FormField>
                <FormField
                    label="Last lane"
                    for="lane-to"
                    :error="errors.lane_to"
                >
                    <NativeSelect
                        id="lane-to"
                        v-model="laneTo"
                        name="lane_to"
                        :options="laneOptions"
                    />
                </FormField>
            </div>
            <FormField
                v-else
                :label="
                    mode === 'flights'
                        ? 'Athletes per flight'
                        : 'Athletes per race'
                "
                for="per-unit"
                :error="errors.max_per_unit"
            >
                <Input
                    id="per-unit"
                    v-model.number="perUnit"
                    type="number"
                    min="2"
                    max="40"
                    name="max_per_unit"
                    class="w-32"
                />
            </FormField>

            <div v-if="mode !== 'flights'" class="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="Qualify by place"
                    for="q-place"
                    optional
                    hint="Top N in each heat go through."
                    :error="errors.qualify_by_place"
                >
                    <Input
                        id="q-place"
                        type="number"
                        min="0"
                        max="8"
                        name="qualify_by_place"
                        :default-value="draw.qualify_by_place ?? ''"
                    />
                </FormField>
                <FormField
                    label="Plus fastest losers"
                    for="q-time"
                    optional
                    :error="errors.qualify_by_time"
                >
                    <Input
                        id="q-time"
                        type="number"
                        min="0"
                        max="16"
                        name="qualify_by_time"
                        :default-value="draw.qualify_by_time ?? ''"
                    />
                </FormField>
            </div>

            <div
                class="flex items-center gap-3 rounded-xl border border-gold/40 bg-gold/5 p-3 text-sm"
            >
                <Shuffle class="size-5 shrink-0 text-gold" />
                <span>
                    <strong class="tabular">{{ drawPreview.n }}</strong>
                    entries →
                    <strong class="tabular">{{ drawPreview.units }}</strong>
                    {{ drawPreview.noun }} of up to {{ capacity }}
                </span>
            </div>
        </template>
    </FormDialog>

    <ConfirmDialog
        v-model:open="confirmOpen"
        :title="confirmTitle"
        :description="confirmText"
        :confirm-label="confirmLabel"
        :action="confirmAction"
    />
</template>
