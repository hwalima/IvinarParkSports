<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    BadgeCheck,
    CalendarClock,
    FileSpreadsheet,
    Hash,
    ListChecks,
    Lock,
    Pencil,
    Plus,
    Printer,
    School,
    Settings2,
    Ticket,
    Trash2,
    UsersRound,
} from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, reactive, ref, watch } from 'vue';
import ConfirmDialog from '@/components/arena/ConfirmDialog.vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import FormDialog from '@/components/arena/FormDialog.vue';
import FormField from '@/components/arena/FormField.vue';
import NativeSelect from '@/components/arena/NativeSelect.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatDate, formatTime, initials } from '@/lib/format';
import {
    entries as entriesPage,
    index,
    programme,
    show,
} from '@/routes/events';
import { index as meetsIndex } from '@/routes/meets';
import * as bibRoutes from '@/routes/events/bibs';
import * as entryRoutes from '@/routes/events/entries';
import * as entryRuleRoutes from '@/routes/events/entry-rules';
import type {
    CompetitionEvent,
    EntryAthlete,
    Option,
    ProgrammeItem,
    RelayEntry,
} from '@/types/arena';
import type { RouteDefinition } from '@/wayfinder';

const props = defineProps<{
    event: CompetitionEvent;
    canManageAll: boolean;
    canManageBibs: boolean;
    schools: Option[];
    filters: { school: string; search: string };
    items: ProgrammeItem[];
    athletes: EntryAthlete[];
    relays: RelayEntry[];
    summary: {
        entries: number;
        athletes: number;
        schools: number;
        bibs: number;
    };
}>();

defineOptions({
    layout: (props: { event: CompetitionEvent; canManageAll: boolean }) => ({
        breadcrumbs: [
            ...(props.canManageAll
                ? [
                      { title: 'Events', href: index() },
                      { title: props.event.name, href: show(props.event.id) },
                  ]
                : [{ title: 'Meets', href: meetsIndex() }]),
            { title: 'Entries', href: entriesPage(props.event.id) },
        ],
    }),
});

/* ---------- school + search ---------- */
const school = ref(props.filters.school);
const search = ref(props.filters.search);

function reload(): void {
    router.get(
        entriesPage(props.event.id).url,
        {
            school: school.value || undefined,
            search: search.value || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watch(school, reload);
watchDebounced(search, reload, { debounce: 300 });

const schoolName = computed(
    () =>
        props.schools.find((s) => s.value === props.filters.school)?.label ??
        '',
);

const itemsById = computed(
    () => new Map(props.items.map((item) => [item.id, item])),
);
const individualItems = computed(() =>
    props.items.filter((item) => !item.is_relay),
);
const relayItems = computed(() => props.items.filter((item) => item.is_relay));

const deadline = computed(() => {
    if (props.event.entries_locked) {
        return { label: 'Entries closed', tone: 'bg-warning/10 text-warning' };
    }

    return props.event.entry_deadline
        ? {
              label: `Open until ${formatDate(props.event.entry_deadline, 'short')} ${formatTime(props.event.entry_deadline)}`,
              tone: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
          }
        : {
              label: 'Open · no deadline set',
              tone: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
          };
});

/** Team Managers cannot change anything once entries close. */
const readOnly = computed(
    () => props.event.entries_locked && !props.canManageAll,
);

/* ---------- per-athlete entry dialog ---------- */
const athleteOpen = ref(false);
const athleteKey = ref(0);
const current = ref<EntryAthlete | null>(null);
const chosen = ref<number[]>([]);
const marks = reactive<Record<number, string>>({});

function fits(item: ProgrammeItem, athlete: EntryAthlete): boolean {
    return (
        item.age_group.gender === athlete.gender &&
        athlete.dob >= item.age_group.dob_from &&
        athlete.dob <= item.age_group.dob_to
    );
}

const options = computed(() =>
    current.value
        ? individualItems.value.filter((item) => fits(item, current.value!))
        : [],
);

function activeEntries(athlete: EntryAthlete) {
    return athlete.entries.filter((e) => e.status === 'entered');
}

function openAthlete(athlete: EntryAthlete): void {
    current.value = athlete;
    const entered = activeEntries(athlete);
    chosen.value = entered.map((e) => e.programme_item_id);

    for (const key of Object.keys(marks)) {
        delete marks[Number(key)];
    }

    for (const e of entered) {
        marks[e.programme_item_id] = e.seed_mark ?? '';
    }

    athleteKey.value++;
    athleteOpen.value = true;
}

function toggleItem(id: number): void {
    if (chosen.value.includes(id)) {
        chosen.value = chosen.value.filter((x) => x !== id);
    } else if (chosen.value.length < props.event.rules.items_per_athlete) {
        chosen.value = [...chosen.value, id];
        marks[id] ??= '';
    }
}

/**
 * How many places the school has left in an item once this dialog is saved:
 * other athletes' entries plus this athlete if ticked.
 */
function placesLeft(item: ProgrammeItem): number {
    const mine = current.value
        ? activeEntries(current.value).some(
              (e) => e.programme_item_id === item.id,
          )
        : false;
    const others = (item.school_count ?? 0) - (mine ? 1 : 0);

    return item.entry_limit - others - (chosen.value.includes(item.id) ? 1 : 0);
}

/* ---------- relays ---------- */
const teamOpen = ref(false);
const teamKey = ref(0);
const teamItem = ref<ProgrammeItem | null>(null);
const teamEntry = ref<RelayEntry | null>(null);
const teamMembers = ref<number[]>([]);

const maxSquad = computed(
    () => (teamItem.value?.relay_legs ?? 4) + props.event.rules.relay_reserves,
);

const squad = computed(() =>
    teamItem.value
        ? props.athletes.filter((a) => fits(teamItem.value!, a))
        : [],
);

const athleteNames = computed(
    () => new Map(props.athletes.map((a) => [a.id, a.name])),
);

function openTeam(item: ProgrammeItem, entry: RelayEntry | null): void {
    teamItem.value = item;
    teamEntry.value = entry;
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

function teamsFor(item: ProgrammeItem): RelayEntry[] {
    return props.relays.filter((r) => r.programme_item_id === item.id);
}

/* ---------- confirm ---------- */
const confirmOpen = ref(false);
const confirmTitle = ref('');
const confirmAction = ref<RouteDefinition<'delete'> | null>(null);

function askRemoveTeam(entry: RelayEntry): void {
    confirmTitle.value = `Remove ${entry.team_name ?? 'this team'}?`;
    confirmAction.value = entryRoutes.destroy([props.event.id, entry.id]);
    confirmOpen.value = true;
}

/* ---------- rules + bibs ---------- */
const rulesOpen = ref(false);
const rulesKey = ref(0);
const bibOpen = ref(false);
const bibKey = ref(0);
const bibAthlete = ref<EntryAthlete | null>(null);
const allocating = ref(false);

function openBib(athlete: EntryAthlete): void {
    bibAthlete.value = athlete;
    bibKey.value++;
    bibOpen.value = true;
}

function allocateBibs(): void {
    router.post(
        bibRoutes.store(props.event.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (allocating.value = true),
            onFinish: () => (allocating.value = false),
        },
    );
}

const printUrl = computed(
    () =>
        bibRoutes.print(props.event.id, {
            query: props.filters.school ? { school: props.filters.school } : {},
        }).url,
);
</script>

<template>
    <Head :title="`Entries · ${event.name}`" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader eyebrow="Entries" :title="event.name">
            <template #meta>
                <div
                    class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground"
                >
                    <span class="chip" :class="deadline.tone">
                        <Lock v-if="event.entries_locked" class="size-3" />
                        <CalendarClock v-else class="size-3" />
                        {{ deadline.label }}
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <ListChecks class="size-4" />
                        {{ event.rules.per_school_per_item }} per school per
                        event · up to {{ event.rules.items_per_athlete }} events
                        each
                    </span>
                </div>
            </template>
            <template #actions>
                <Button v-if="canManageAll" variant="outline" as-child>
                    <Link prefetch :href="programme(event.id)">
                        <ListChecks class="size-4" /> Programme
                    </Link>
                </Button>
                <Button v-if="!readOnly" variant="outline" as-child>
                    <Link :href="entryRoutes.importMethod(event.id)">
                        <FileSpreadsheet class="size-4" /> Import
                    </Link>
                </Button>
                <Button
                    v-if="canManageBibs"
                    variant="outline"
                    @click="
                        rulesKey++;
                        rulesOpen = true;
                    "
                >
                    <Settings2 class="size-4" /> Rules
                </Button>
            </template>
        </PageHeader>

        <!-- Stat strip -->
        <div class="grid animate-rise grid-cols-2 gap-3 [--i:1] lg:grid-cols-4">
            <div
                class="relative overflow-hidden rounded-2xl bg-ink track-lines p-4 text-white ring-1 ring-gold/40"
            >
                <div class="font-display text-4xl font-bold text-gold tabular">
                    {{ summary.entries }}
                </div>
                <div class="text-sm text-white/70">entries in all</div>
            </div>
            <div class="rounded-2xl border p-4">
                <div class="font-display text-4xl font-bold tabular">
                    {{ summary.athletes }}
                </div>
                <div class="text-sm text-muted-foreground">athletes</div>
            </div>
            <div class="rounded-2xl border p-4">
                <div class="font-display text-4xl font-bold tabular">
                    {{ summary.schools }}
                </div>
                <div class="text-sm text-muted-foreground">schools</div>
            </div>
            <div
                class="flex min-w-0 flex-col justify-between gap-2 rounded-2xl border p-4"
            >
                <div class="flex items-baseline justify-between gap-2">
                    <div class="font-display text-4xl font-bold tabular">
                        {{ summary.bibs }}
                    </div>
                    <div
                        v-if="summary.athletes > summary.bibs"
                        class="text-xs font-medium text-warning"
                    >
                        {{ summary.athletes - summary.bibs }} without
                    </div>
                </div>
                <div
                    class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1"
                >
                    <span class="text-sm text-muted-foreground">bibs</span>
                    <div v-if="canManageBibs" class="flex gap-1">
                        <Button
                            size="sm"
                            variant="ghost"
                            :disabled="
                                allocating || summary.athletes === summary.bibs
                            "
                            @click="allocateBibs"
                        >
                            <Spinner v-if="allocating" />
                            <Ticket v-else class="size-4" />
                            Give out
                        </Button>
                        <Button
                            size="icon"
                            variant="ghost"
                            :disabled="!summary.bibs"
                            as-child
                            aria-label="Print bibs"
                        >
                            <a :href="printUrl" target="_blank"
                                ><Printer class="size-4"
                            /></a>
                        </Button>
                    </div>
                </div>
            </div>
        </div>

        <!-- School + search -->
        <div
            class="flex animate-rise flex-col gap-3 [--i:2] sm:flex-row sm:items-center"
        >
            <NativeSelect
                v-if="canManageAll"
                v-model="school"
                :options="schools"
                placeholder="Choose a school…"
                class="sm:w-80"
                aria-label="School"
            />
            <div
                v-else
                class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-sm font-medium"
            >
                <School class="size-4 text-gold" />
                {{ schools[0]?.label }}
            </div>
            <SearchInput
                v-if="filters.school"
                v-model="search"
                placeholder="Find an athlete…"
            />
        </div>

        <EmptyState
            v-if="!filters.school"
            :icon="School"
            title="Choose a school"
            description="Entries are made school by school. Pick one to see its eligible athletes and their events."
        />

        <template v-else>
            <p
                v-if="!items.length"
                class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                The programme has no events yet, so nothing can be entered.
            </p>

            <!-- Individual events -->
            <section v-if="individualItems.length" class="grid gap-3">
                <h2
                    class="font-display text-xl font-bold tracking-wide uppercase"
                >
                    Athletes
                    <span class="text-base text-muted-foreground tabular"
                        >· {{ athletes.length }}</span
                    >
                </h2>

                <TransitionGroup
                    v-if="athletes.length"
                    tag="ul"
                    class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
                    enter-active-class="transition duration-300 ease-out"
                    enter-from-class="opacity-0 translate-y-2"
                >
                    <li
                        v-for="(athlete, a) in athletes"
                        :key="athlete.id"
                        class="group flex animate-rise flex-col gap-3 rounded-2xl border bg-card p-4 transition hover:border-gold/60 hover:shadow-md"
                        :style="{ '--i': Math.min(a, 12) }"
                    >
                        <div class="flex items-center gap-3">
                            <img
                                v-if="athlete.photo_url"
                                :src="athlete.photo_url"
                                alt=""
                                class="size-11 rounded-full object-cover"
                                loading="lazy"
                            />
                            <div
                                v-else
                                class="grid size-11 shrink-0 place-items-center rounded-full bg-ink font-display font-bold text-gold"
                            >
                                {{ initials(athlete.name) }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium">
                                    {{ athlete.name }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ athlete.athlete_number }} · age
                                    {{ athlete.age }} ·
                                    {{
                                        athlete.gender === 'female'
                                            ? 'Girl'
                                            : 'Boy'
                                    }}
                                </div>
                            </div>
                            <button
                                type="button"
                                class="flex shrink-0 items-center gap-1 rounded-lg border px-2 py-1 font-display text-lg font-bold tabular transition enabled:hover:border-gold"
                                :class="
                                    athlete.bib
                                        ? ''
                                        : 'border-dashed text-muted-foreground/60'
                                "
                                :disabled="!canManageBibs"
                                :title="canManageBibs ? 'Set bib' : 'Bib'"
                                @click="openBib(athlete)"
                            >
                                <Hash class="size-3.5" />{{
                                    athlete.bib ?? '—'
                                }}
                            </button>
                        </div>

                        <div class="flex min-h-7 flex-wrap gap-1.5">
                            <span
                                v-for="entry in athlete.entries"
                                :key="entry.id"
                                class="chip text-xs"
                                :class="
                                    entry.status === 'withdrawn'
                                        ? 'line-through opacity-60'
                                        : 'bg-gold/15 text-foreground'
                                "
                            >
                                {{
                                    itemsById.get(entry.programme_item_id)
                                        ?.discipline_name
                                }}
                                <span
                                    v-if="entry.seed_mark"
                                    class="text-muted-foreground tabular"
                                    >{{ entry.seed_mark }}</span
                                >
                                <span v-if="entry.is_late" class="text-warning"
                                    >late</span
                                >
                            </span>
                            <span
                                v-if="!athlete.entries.length"
                                class="text-xs text-muted-foreground"
                                >Not entered yet</span
                            >
                        </div>

                        <Button
                            :variant="
                                activeEntries(athlete).length
                                    ? 'outline'
                                    : 'default'
                            "
                            size="sm"
                            class="mt-auto"
                            :disabled="readOnly"
                            @click="openAthlete(athlete)"
                        >
                            <BadgeCheck class="size-4" />
                            {{
                                activeEntries(athlete).length
                                    ? `Events (${activeEntries(athlete).length}/${event.rules.items_per_athlete})`
                                    : 'Enter events'
                            }}
                        </Button>
                    </li>
                </TransitionGroup>
                <EmptyState
                    v-else
                    :icon="UsersRound"
                    :title="
                        filters.search
                            ? 'Nobody matches that search'
                            : 'No eligible athletes'
                    "
                    :description="`${schoolName || 'This school'} has no registered athletes in this meet's age groups${filters.search ? ' with that name' : ''}.`"
                />
            </section>

            <!-- Relays -->
            <section v-if="relayItems.length" class="grid gap-3">
                <h2
                    class="font-display text-xl font-bold tracking-wide uppercase"
                >
                    Relays
                </h2>
                <ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    <li
                        v-for="item in relayItems"
                        :key="item.id"
                        class="flex flex-col gap-3 rounded-2xl border bg-card p-4"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="truncate font-medium">
                                    {{ item.title }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ teamsFor(item).length }} of
                                    {{ item.entry_limit }} teams
                                </div>
                            </div>
                            <Button
                                size="sm"
                                variant="outline"
                                :disabled="
                                    readOnly ||
                                    (item.school_count ?? 0) >= item.entry_limit
                                "
                                @click="openTeam(item, null)"
                            >
                                <Plus class="size-4" /> Team
                            </Button>
                        </div>
                        <ul v-if="teamsFor(item).length" class="grid gap-2">
                            <li
                                v-for="team in teamsFor(item)"
                                :key="team.id"
                                class="group flex items-center gap-2 rounded-xl bg-muted/40 px-3 py-2"
                                :class="{
                                    'opacity-60': team.status === 'withdrawn',
                                }"
                            >
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-medium">
                                        {{ team.team_name }}
                                        <span
                                            v-if="team.seed_mark"
                                            class="text-muted-foreground tabular"
                                            >· {{ team.seed_mark }}</span
                                        >
                                    </div>
                                    <div
                                        class="truncate text-xs text-muted-foreground"
                                    >
                                        {{
                                            team.members.length
                                                ? team.members
                                                      .map(
                                                          (id) =>
                                                              athleteNames.get(
                                                                  id,
                                                              ) ?? '…',
                                                      )
                                                      .join(', ')
                                                : 'Squad not named yet'
                                        }}
                                    </div>
                                </div>
                                <template v-if="!readOnly">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Edit ${team.team_name}`"
                                        @click="openTeam(item, team)"
                                    >
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button
                                        v-if="team.status === 'entered'"
                                        variant="ghost"
                                        size="icon"
                                        class="text-destructive hover:text-destructive"
                                        :aria-label="`Remove ${team.team_name}`"
                                        @click="askRemoveTeam(team)"
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </template>
                            </li>
                        </ul>
                    </li>
                </ul>
            </section>
        </template>
    </div>

    <!-- Athlete's events -->
    <FormDialog
        v-if="current"
        v-model:open="athleteOpen"
        :form-key="athleteKey"
        :title="current.name"
        :description="`Tick up to ${event.rules.items_per_athlete} events. Seed marks help put athletes in the right heat.`"
        size="lg"
        :form="entryRoutes.sync.form(event.id)"
        submit-label="Save entries"
    >
        <template #default="{ errors }">
            <input type="hidden" name="athlete_id" :value="current.id" />
            <template v-for="(id, i) in chosen" :key="id">
                <input
                    type="hidden"
                    :name="`items[${i}][programme_item_id]`"
                    :value="id"
                />
                <input
                    type="hidden"
                    :name="`items[${i}][seed_mark]`"
                    :value="marks[id] ?? ''"
                />
            </template>

            <div
                class="flex items-center justify-between rounded-xl bg-muted/40 px-3 py-2 text-sm"
            >
                <span>Events chosen</span>
                <span class="font-display text-lg font-bold tabular"
                    >{{ chosen.length }} /
                    {{ event.rules.items_per_athlete }}</span
                >
            </div>
            <p
                v-if="errors.items || errors.entries"
                class="text-sm text-destructive"
            >
                {{ errors.items ?? errors.entries }}
            </p>

            <ul v-if="options.length" class="grid gap-2">
                <li
                    v-for="item in options"
                    :key="item.id"
                    class="rounded-xl border transition"
                    :class="
                        chosen.includes(item.id)
                            ? 'border-gold bg-gold/5 shadow-sm'
                            : ''
                    "
                >
                    <div class="flex flex-wrap items-center gap-3 p-3">
                        <button
                            type="button"
                            class="flex min-w-0 flex-1 items-center gap-3 text-left disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="
                                !chosen.includes(item.id) &&
                                (chosen.length >=
                                    event.rules.items_per_athlete ||
                                    placesLeft(item) <= 0)
                            "
                            @click="toggleItem(item.id)"
                        >
                            <span
                                class="grid size-5 shrink-0 place-items-center rounded border transition"
                                :class="
                                    chosen.includes(item.id)
                                        ? 'border-gold bg-gold text-ink'
                                        : ''
                                "
                            >
                                <svg
                                    v-if="chosen.includes(item.id)"
                                    viewBox="0 0 16 16"
                                    class="size-3.5 animate-in zoom-in-50"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2.5"
                                >
                                    <path d="M3 8.5 6.5 12 13 4.5" />
                                </svg>
                            </span>
                            <span class="min-w-0">
                                <span
                                    class="block truncate text-sm font-medium"
                                >
                                    {{ item.title }}
                                </span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{
                                        placesLeft(item) > 0
                                            ? `${placesLeft(item)} of ${item.entry_limit} school places left`
                                            : chosen.includes(item.id)
                                              ? 'Takes the last school place'
                                              : 'School limit reached'
                                    }}
                                </span>
                            </span>
                        </button>
                        <Transition
                            enter-active-class="transition duration-200"
                            enter-from-class="opacity-0 scale-95"
                        >
                            <Input
                                v-if="chosen.includes(item.id)"
                                v-model="marks[item.id]"
                                :placeholder="
                                    item.unit === 'time'
                                        ? 'Seed, e.g. 12.45'
                                        : 'Seed, e.g. 5.42'
                                "
                                :aria-label="`Seed mark for ${item.title}`"
                                class="h-8 w-36 tabular"
                                autocomplete="off"
                            />
                        </Transition>
                    </div>
                    <p
                        v-if="errors[`items.${item.id}`]"
                        class="px-3 pb-3 text-sm text-destructive"
                    >
                        {{ errors[`items.${item.id}`] }}
                    </p>
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">
                No events on the programme fit this athlete's age group.
            </p>
        </template>
    </FormDialog>

    <!-- Relay team -->
    <FormDialog
        v-if="teamItem"
        v-model:open="teamOpen"
        :form-key="teamKey"
        :title="teamEntry ? `Edit ${teamEntry.team_name}` : teamItem.title"
        :description="`${teamItem.relay_legs ?? 4} runners plus up to ${event.rules.relay_reserves} reserves. You can name the squad later.`"
        size="lg"
        :form="teamForm"
    >
        <template #default="{ errors }">
            <input
                type="hidden"
                name="programme_item_id"
                :value="teamItem.id"
            />
            <input
                type="hidden"
                name="organisation_id"
                :value="filters.school"
            />
            <input
                v-for="id in teamMembers"
                :key="id"
                type="hidden"
                name="members[]"
                :value="id"
            />
            <div class="grid gap-4 sm:grid-cols-2">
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
                <FormField
                    label="Seed time"
                    for="team-seed"
                    optional
                    hint="Like 48.20 or 3:55.10"
                    :error="errors.seed_mark"
                >
                    <Input
                        id="team-seed"
                        name="seed_mark"
                        :default-value="teamEntry?.seed_mark ?? ''"
                        class="tabular"
                        autocomplete="off"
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
                    No athletes from this school fit
                    {{ teamItem.age_group.label }}.
                </p>
            </FormField>
            <p v-if="errors.entries" class="text-sm text-destructive">
                {{ errors.entries }}
            </p>
        </template>
    </FormDialog>

    <!-- Rules -->
    <FormDialog
        v-if="canManageBibs"
        v-model:open="rulesOpen"
        :form-key="rulesKey"
        title="Entry rules"
        description="Apply to every school. A single event can override its per-school limit on the programme."
        :form="entryRuleRoutes.update.form(event.id)"
    >
        <template #default="{ errors }">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="Entries per school per event"
                    for="r-school"
                    :error="errors.per_school_per_item"
                >
                    <Input
                        id="r-school"
                        type="number"
                        min="1"
                        max="20"
                        name="per_school_per_item"
                        :default-value="event.rules.per_school_per_item"
                    />
                </FormField>
                <FormField
                    label="Events per athlete"
                    for="r-athlete"
                    hint="Relays do not count."
                    :error="errors.items_per_athlete"
                >
                    <Input
                        id="r-athlete"
                        type="number"
                        min="1"
                        max="10"
                        name="items_per_athlete"
                        :default-value="event.rules.items_per_athlete"
                    />
                </FormField>
                <FormField
                    label="Relay reserves"
                    for="r-reserves"
                    :error="errors.relay_reserves"
                >
                    <Input
                        id="r-reserves"
                        type="number"
                        min="0"
                        max="6"
                        name="relay_reserves"
                        :default-value="event.rules.relay_reserves"
                    />
                </FormField>
                <FormField
                    label="First bib number"
                    for="r-bib"
                    :error="errors.bib_start"
                >
                    <Input
                        id="r-bib"
                        type="number"
                        min="1"
                        max="90000"
                        name="bib_start"
                        :default-value="event.rules.bib_start"
                    />
                </FormField>
            </div>
        </template>
    </FormDialog>

    <!-- Bib -->
    <FormDialog
        v-if="bibAthlete"
        v-model:open="bibOpen"
        :form-key="bibKey"
        :title="`Bib for ${bibAthlete.name}`"
        description="Use this for a spare bib. Numbers must be unique in the meet."
        :form="bibRoutes.update.form(event.id)"
    >
        <template #default="{ errors }">
            <input type="hidden" name="athlete_id" :value="bibAthlete.id" />
            <FormField label="Bib number" for="bib-number" :error="errors.bib">
                <Input
                    id="bib-number"
                    type="number"
                    min="1"
                    max="99999"
                    name="bib"
                    :default-value="bibAthlete.bib ?? ''"
                    class="w-40 font-display text-lg tabular"
                />
            </FormField>
        </template>
    </FormDialog>

    <ConfirmDialog
        v-model:open="confirmOpen"
        :title="confirmTitle"
        description="If heats are already drawn the team is withdrawn instead, so lanes do not move."
        confirm-label="Remove"
        :action="confirmAction"
    />
</template>
