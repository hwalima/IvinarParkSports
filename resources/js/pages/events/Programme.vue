<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    CalendarClock,
    Check,
    ChevronRight,
    ClipboardList,
    FileDown,
    ListPlus,
    MapPin,
    Pencil,
    Trash2,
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
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatDateRange, formatTime } from '@/lib/format';
import {
    entries as entriesPage,
    index,
    programme,
    show,
    startLists,
} from '@/routes/events';
import * as programmeRoutes from '@/routes/events/programme';
import type {
    CompetitionEvent,
    DisciplineOption,
    Option,
    ProgrammeAgeGroup,
    ProgrammeItem,
    SessionOption,
} from '@/types/arena';
import type { RouteDefinition } from '@/wayfinder';

const props = defineProps<{
    event: CompetitionEvent;
    items: ProgrammeItem[];
    sessions: SessionOption[];
    ageGroups: ProgrammeAgeGroup[];
    disciplines: DisciplineOption[];
    spaces: (Option & { type: string })[];
}>();

defineOptions({
    layout: (props: { event: CompetitionEvent }) => ({
        breadcrumbs: [
            { title: 'Events', href: index() },
            { title: props.event.name, href: show(props.event.id) },
            { title: 'Programme', href: programme(props.event.id) },
        ],
    }),
});

/* ---------- filters ---------- */
type Gender = 'all' | 'female' | 'male';
const gender = ref<Gender>('all');
const search = ref('');

const genderTabs = computed(() => [
    { value: 'all' as Gender, label: 'All', count: props.items.length },
    {
        value: 'female' as Gender,
        label: 'Girls',
        count: props.items.filter((i) => i.age_group.gender === 'female')
            .length,
    },
    {
        value: 'male' as Gender,
        label: 'Boys',
        count: props.items.filter((i) => i.age_group.gender === 'male').length,
    },
]);

const visible = computed(() => {
    const q = search.value.trim().toLowerCase();

    return props.items.filter(
        (item) =>
            (gender.value === 'all' ||
                item.age_group.gender === gender.value) &&
            (q === '' ||
                item.title.toLowerCase().includes(q) ||
                item.discipline_code.toLowerCase().includes(q)),
    );
});

/** Items grouped by session, in session order; unscheduled last. */
const groups = computed(() => {
    const result: {
        key: string;
        title: string;
        subtitle: string | null;
        items: ProgrammeItem[];
    }[] = props.sessions.map((session) => ({
        key: session.value,
        title: session.label,
        subtitle: `${formatDate(session.starts_at, 'short')} · ${formatTime(session.starts_at)} – ${formatTime(session.ends_at)}`,
        items: [],
    }));
    const loose = {
        key: 'none',
        title: 'Not in a session yet',
        subtitle: null,
        items: [] as ProgrammeItem[],
    };

    for (const item of visible.value) {
        const group = result.find(
            (g) => g.key === String(item.event_session_id),
        );
        (group ?? loose).items.push(item);
    }

    return [...result, loose].filter((g) => g.items.length > 0);
});

const totals = computed(() => ({
    items: props.items.length,
    entries: props.items.reduce((sum, i) => sum + i.entries_count, 0),
    drawn: props.items.filter((i) => i.units_count > 0).length,
    unscheduled: props.items.filter((i) => !i.scheduled_at).length,
}));

/* ---------- bulk add ---------- */
const bulkOpen = ref(false);
const bulkKey = ref(0);
const pickedDisciplines = ref<number[]>([]);
const pickedGroups = ref<number[]>([]);

const disciplineGroups = computed(() => {
    const map = new Map<string, DisciplineOption[]>();

    for (const d of props.disciplines) {
        map.set(d.type_label, [...(map.get(d.type_label) ?? []), d]);
    }

    return [...map.entries()];
});

const existing = computed(
    () =>
        new Set(props.items.map((i) => `${i.discipline_id}|${i.age_group.id}`)),
);

const bulkPreview = computed(() => {
    let add = 0;
    let skip = 0;

    for (const d of pickedDisciplines.value) {
        for (const g of pickedGroups.value) {
            if (existing.value.has(`${d}|${g}`)) {
                skip++;
            } else {
                add++;
            }
        }
    }

    return { add, skip };
});

function toggle(list: number[], id: number): number[] {
    return list.includes(id) ? list.filter((x) => x !== id) : [...list, id];
}

function openBulk(): void {
    pickedDisciplines.value = [];
    pickedGroups.value = props.ageGroups.map((g) => g.id);
    bulkKey.value++;
    bulkOpen.value = true;
}

/* ---------- edit ---------- */
const editOpen = ref(false);
const editKey = ref(0);
const editing = ref<ProgrammeItem | null>(null);

function openEdit(item: ProgrammeItem): void {
    editing.value = item;
    editKey.value++;
    editOpen.value = true;
}

const sessionOptions = computed(() =>
    props.sessions.map((s) => ({ value: s.value, label: s.label })),
);

const spaceOptions = computed(() =>
    props.spaces.map((s) => ({ value: s.value, label: s.label })),
);

/* ---------- delete ---------- */
const confirmOpen = ref(false);
const confirmAction = ref<RouteDefinition<'delete'> | null>(null);
const confirmTitle = ref('');

function askDelete(item: ProgrammeItem): void {
    confirmTitle.value = `Remove ${item.title}?`;
    confirmAction.value = programmeRoutes.destroy([props.event.id, item.id]);
    confirmOpen.value = true;
}

const typeTone: Record<string, string> = {
    track: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
    relay: 'bg-violet-500/10 text-violet-700 dark:text-violet-300',
    horizontal_jump: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    vertical_jump: 'bg-teal-500/10 text-teal-700 dark:text-teal-300',
    throw: 'bg-orange-500/10 text-orange-700 dark:text-orange-300',
    combined: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
};
</script>

<template>
    <Head :title="`Programme · ${event.name}`" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Meet programme"
            :title="event.name"
            :description="`${formatDateRange(event.starts_on, event.ends_on)} · every race and field event, by session.`"
        >
            <template #actions>
                <Button variant="outline" as-child>
                    <Link prefetch :href="entriesPage(event.id)">
                        <UsersRound class="size-4" /> Entries
                    </Link>
                </Button>
                <Button v-if="totals.drawn" variant="outline" as-child>
                    <a :href="startLists(event.id).url" target="_blank">
                        <FileDown class="size-4" /> Start lists
                    </a>
                </Button>
                <Button :disabled="!ageGroups.length" @click="openBulk">
                    <ListPlus class="size-4" /> Add events
                </Button>
            </template>
        </PageHeader>

        <!-- Stat strip -->
        <div class="grid animate-rise grid-cols-2 gap-3 [--i:1] lg:grid-cols-4">
            <div
                class="relative overflow-hidden rounded-2xl bg-ink track-lines p-4 text-white ring-1 ring-gold/40"
            >
                <div class="font-display text-4xl font-bold text-gold tabular">
                    {{ totals.items }}
                </div>
                <div class="text-sm text-white/70">events on the programme</div>
            </div>
            <div class="rounded-2xl border p-4">
                <div class="font-display text-4xl font-bold tabular">
                    {{ totals.entries }}
                </div>
                <div class="text-sm text-muted-foreground">entries</div>
            </div>
            <div class="rounded-2xl border p-4">
                <div class="font-display text-4xl font-bold tabular">
                    {{ totals.drawn }}
                </div>
                <div class="text-sm text-muted-foreground">
                    start lists drawn
                </div>
            </div>
            <div
                class="rounded-2xl border p-4 transition-colors"
                :class="{
                    'border-warning/60 bg-warning/5': totals.unscheduled > 0,
                }"
            >
                <div class="font-display text-4xl font-bold tabular">
                    {{ totals.unscheduled }}
                </div>
                <div class="text-sm text-muted-foreground">without a time</div>
            </div>
        </div>

        <template v-if="items.length">
            <div
                class="flex animate-rise flex-col gap-3 [--i:2] sm:flex-row sm:items-center sm:justify-between"
            >
                <SegmentedControl
                    v-model="gender"
                    :options="genderTabs"
                    label="Filter by gender"
                />
                <SearchInput
                    v-model="search"
                    placeholder="Find an event…"
                    class="sm:w-64"
                />
            </div>

            <TransitionGroup
                tag="div"
                class="grid gap-8"
                enter-active-class="transition duration-300 ease-out"
                enter-from-class="opacity-0 translate-y-2"
                leave-active-class="transition duration-150"
                leave-to-class="opacity-0"
            >
                <section
                    v-for="(group, g) in groups"
                    :key="group.key"
                    class="animate-rise"
                    :style="{ '--i': g + 3 }"
                >
                    <div class="mb-3 flex flex-wrap items-baseline gap-x-3">
                        <h2
                            class="font-display text-xl font-bold tracking-wide uppercase"
                        >
                            {{ group.title }}
                        </h2>
                        <span
                            v-if="group.subtitle"
                            class="text-sm text-muted-foreground tabular"
                            >{{ group.subtitle }}</span
                        >
                        <span class="text-sm text-muted-foreground"
                            >· {{ group.items.length }} events</span
                        >
                    </div>

                    <ul class="grid gap-2 md:grid-cols-2 2xl:grid-cols-3">
                        <li
                            v-for="item in group.items"
                            :key="item.id"
                            class="group relative flex items-center gap-3 rounded-xl border bg-card p-3 transition hover:-translate-y-0.5 hover:border-gold/60 hover:shadow-md"
                        >
                            <div
                                class="grid size-12 shrink-0 place-items-center rounded-lg font-display text-sm font-bold"
                                :class="
                                    typeTone[item.discipline_type] ?? 'bg-muted'
                                "
                            >
                                {{ item.discipline_code }}
                            </div>

                            <Link
                                prefetch
                                :href="
                                    programmeRoutes.show([event.id, item.id])
                                "
                                class="min-w-0 flex-1 after:absolute after:inset-0"
                            >
                                <div
                                    class="line-clamp-2 leading-snug font-medium"
                                    :title="item.title"
                                >
                                    {{ item.title }}
                                </div>
                                <div
                                    class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-muted-foreground"
                                >
                                    <span
                                        class="inline-flex items-center gap-1 tabular"
                                        :class="{
                                            'text-warning': !item.scheduled_at,
                                        }"
                                    >
                                        <CalendarClock class="size-3.5" />
                                        {{
                                            item.scheduled_at
                                                ? formatTime(item.scheduled_at)
                                                : 'No time'
                                        }}
                                    </span>
                                    <span
                                        v-if="item.space_name"
                                        class="inline-flex items-center gap-1"
                                    >
                                        <MapPin class="size-3.5" />
                                        {{ item.space_name }}
                                    </span>
                                    <span
                                        class="inline-flex items-center gap-1"
                                    >
                                        <UsersRound class="size-3.5" />
                                        {{ item.entries_count }}
                                    </span>
                                    <span
                                        v-if="item.units_count"
                                        class="inline-flex items-center gap-1 font-medium text-emerald-600 dark:text-emerald-400"
                                    >
                                        <Check class="size-3.5" /> Drawn
                                    </span>
                                </div>
                            </Link>

                            <div
                                class="relative z-10 flex shrink-0 gap-0.5 transition-opacity sm:opacity-0 sm:group-hover:opacity-100 sm:focus-within:opacity-100"
                            >
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    :aria-label="`Edit ${item.title}`"
                                    @click="openEdit(item)"
                                >
                                    <Pencil class="size-4" />
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive hover:text-destructive"
                                    :aria-label="`Remove ${item.title}`"
                                    @click="askDelete(item)"
                                >
                                    <Trash2 class="size-4" />
                                </Button>
                            </div>
                            <ChevronRight
                                class="size-4 shrink-0 text-muted-foreground transition group-hover:translate-x-0.5 group-hover:text-gold"
                            />
                        </li>
                    </ul>
                </section>
            </TransitionGroup>

            <p
                v-if="!groups.length"
                class="py-10 text-center text-sm text-muted-foreground"
            >
                Nothing matches that search.
            </p>
        </template>

        <EmptyState
            v-else-if="ageGroups.length"
            :icon="ClipboardList"
            title="The programme is empty"
            description="Pick the disciplines and age groups in one go. Each pair becomes an event athletes can enter."
        >
            <Button @click="openBulk">
                <ListPlus class="size-4" /> Add events
            </Button>
        </EmptyState>

        <EmptyState
            v-else
            :icon="ClipboardList"
            title="Add age groups first"
            description="The programme pairs each discipline with an age group. Set up the age groups on the event page."
        >
            <Button as-child>
                <Link :href="show(event.id)">Open the event</Link>
            </Button>
        </EmptyState>
    </div>

    <!-- Bulk add -->
    <FormDialog
        v-model:open="bulkOpen"
        :form-key="bulkKey"
        title="Add events"
        description="Every discipline you tick is added for every age group you tick."
        size="xl"
        :form="programmeRoutes.bulk.form(event.id)"
        :submit-label="
            bulkPreview.add
                ? `Add ${bulkPreview.add} event${bulkPreview.add === 1 ? '' : 's'}`
                : 'Add events'
        "
    >
        <template #default="{ errors }">
            <input
                v-for="id in pickedDisciplines"
                :key="`d${id}`"
                type="hidden"
                name="discipline_ids[]"
                :value="id"
            />
            <input
                v-for="id in pickedGroups"
                :key="`g${id}`"
                type="hidden"
                name="age_group_ids[]"
                :value="id"
            />

            <FormField
                label="Age groups"
                :error="errors.age_group_ids ?? errors['age_group_ids.0']"
            >
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="group in ageGroups"
                        :key="group.id"
                        type="button"
                        class="pick"
                        :data-on="pickedGroups.includes(group.id) || undefined"
                        @click="pickedGroups = toggle(pickedGroups, group.id)"
                    >
                        {{ group.label }}
                    </button>
                </div>
            </FormField>

            <FormField
                label="Disciplines"
                :error="errors.discipline_ids ?? errors['discipline_ids.0']"
            >
                <div class="grid gap-3">
                    <div
                        v-for="[type, list] in disciplineGroups"
                        :key="type"
                        class="grid gap-1.5"
                    >
                        <div
                            class="text-xs font-semibold tracking-[0.15em] text-muted-foreground uppercase"
                        >
                            {{ type }}
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="d in list"
                                :key="d.id"
                                type="button"
                                class="pick"
                                :data-on="
                                    pickedDisciplines.includes(d.id) ||
                                    undefined
                                "
                                :title="d.name"
                                @click="
                                    pickedDisciplines = toggle(
                                        pickedDisciplines,
                                        d.id,
                                    )
                                "
                            >
                                {{ d.name }}
                            </button>
                        </div>
                    </div>
                </div>
            </FormField>

            <FormField
                label="Session"
                for="bulk-session"
                optional
                hint="You can set exact times per event afterwards."
                :error="errors.event_session_id"
            >
                <NativeSelect
                    id="bulk-session"
                    name="event_session_id"
                    :options="sessionOptions"
                    placeholder="Decide later"
                />
            </FormField>

            <div
                class="flex items-center gap-3 rounded-xl border border-gold/40 bg-gold/5 p-3 text-sm"
            >
                <ListPlus class="size-5 shrink-0 text-gold" />
                <span>
                    <strong class="tabular">{{ bulkPreview.add }}</strong>
                    new event{{ bulkPreview.add === 1 ? '' : 's' }}
                    <template v-if="bulkPreview.skip">
                        · {{ bulkPreview.skip }} already on the programme
                    </template>
                </span>
            </div>
        </template>
    </FormDialog>

    <!-- Edit one item -->
    <FormDialog
        v-if="editing"
        v-model:open="editOpen"
        :form-key="editKey"
        :title="editing.title"
        description="When and where it happens, and how many each school may enter."
        :form="programmeRoutes.update.form([event.id, editing.id])"
    >
        <template #default="{ errors }">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="Session"
                    for="item-session"
                    :error="errors.event_session_id"
                >
                    <NativeSelect
                        id="item-session"
                        name="event_session_id"
                        :options="sessionOptions"
                        placeholder="No session"
                        :default-value="editing.event_session_id"
                    />
                </FormField>
                <FormField
                    label="Start time"
                    for="item-time"
                    :error="errors.scheduled_at"
                >
                    <Input
                        id="item-time"
                        type="datetime-local"
                        name="scheduled_at"
                        :default-value="editing.scheduled_at ?? ''"
                        :min="`${event.starts_on}T00:00`"
                        :max="`${event.ends_on}T23:59`"
                    />
                </FormField>
            </div>
            <FormField label="Where" for="item-space" :error="errors.space_id">
                <NativeSelect
                    id="item-space"
                    name="space_id"
                    :options="spaceOptions"
                    placeholder="Not set"
                    :default-value="editing.space_id"
                />
            </FormField>
            <FormField
                label="Entries per school"
                for="item-limit"
                optional
                :hint="`Leave blank to use the meet rule (${event.rules.per_school_per_item}${editing.is_relay ? ' teams' : ''}).`"
                :error="errors.entry_limit_per_school"
            >
                <Input
                    id="item-limit"
                    type="number"
                    min="1"
                    max="20"
                    name="entry_limit_per_school"
                    :default-value="editing.entry_limit_per_school ?? ''"
                    class="w-32"
                />
            </FormField>
        </template>
    </FormDialog>

    <ConfirmDialog
        v-model:open="confirmOpen"
        :title="confirmTitle"
        description="Its entries are removed too. Events that have started cannot be removed."
        confirm-label="Remove"
        :action="confirmAction"
    />
</template>
