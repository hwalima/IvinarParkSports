<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    CalendarDays,
    Clock,
    MapPin,
    Pencil,
    Plus,
    Sparkles,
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
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import MeetFields from '@/components/setup/MeetFields.vue';
import MeetStatusBadge from '@/components/setup/MeetStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import {
    daysUntil,
    formatDate,
    formatDateRange,
    formatTime,
} from '@/lib/format';
import { destroy, index, show, update } from '@/routes/setup/meets';
import * as ageGroupRoutes from '@/routes/setup/meets/age-groups';
import * as sessionRoutes from '@/routes/setup/meets/sessions';
import type { AgeGroup, Meet, MeetOptions, MeetSession } from '@/types/arena';
import type { RouteDefinition } from '@/wayfinder';

const props = defineProps<{
    meet: Meet;
    sessions: MeetSession[];
    ageGroups: AgeGroup[];
    options: MeetOptions;
}>();

defineOptions({
    layout: (props: { meet: Meet }) => ({
        breadcrumbs: [
            { title: 'Meets', href: index() },
            { title: props.meet.name, href: show(props.meet.id) },
        ],
    }),
});

const tab = ref<'sessions' | 'age-groups'>('sessions');
const tabs = computed(() => [
    {
        value: 'sessions' as const,
        label: 'Sessions',
        count: props.sessions.length,
    },
    {
        value: 'age-groups' as const,
        label: 'Age groups',
        count: props.ageGroups.length,
    },
]);

/* ---------- meet edit ---------- */
const editingMeet = ref(false);
const meetKey = ref(0);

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
const editingSession = ref<MeetSession | null>(null);

function openSession(session: MeetSession | null): void {
    editingSession.value = session;
    sessionKey.value++;
    sessionOpen.value = true;
}

const sessionForm = computed(() =>
    editingSession.value
        ? sessionRoutes.update.form([props.meet.id, editingSession.value.id])
        : sessionRoutes.store.form(props.meet.id),
);

const sessionsByDay = computed(() => {
    const days = new Map<string, MeetSession[]>();

    for (const session of props.sessions) {
        const day = session.starts_at.slice(0, 10);
        days.set(day, [...(days.get(day) ?? []), session]);
    }

    return [...days.entries()];
});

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
        ? ageGroupRoutes.update.form([props.meet.id, editingGroup.value.id])
        : ageGroupRoutes.store.form(props.meet.id),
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
        ageGroupRoutes.standard(props.meet.id).url,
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
    return props.meet.competition_year - Number(dob.slice(0, 4));
}

const countdown = computed(() => {
    const days = daysUntil(props.meet.starts_on);

    if (days > 0) {
        return { value: days, label: days === 1 ? 'day to go' : 'days to go' };
    }

    return daysUntil(props.meet.ends_on) >= 0
        ? { value: 'Live', label: 'meet is on' }
        : { value: '✓', label: 'finished' };
});
</script>

<template>
    <Head :title="meet.name" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            :eyebrow="`${meet.level_label} meet · ${meet.competition_year}`"
            :title="meet.name"
        >
            <template #meta>
                <div
                    class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground"
                >
                    <MeetStatusBadge
                        :status="meet.status"
                        :label="meet.status_label"
                    />
                    <span class="inline-flex items-center gap-1.5"
                        ><CalendarDays class="size-4" />
                        {{
                            formatDateRange(meet.starts_on, meet.ends_on)
                        }}</span
                    >
                    <span class="inline-flex items-center gap-1.5"
                        ><MapPin class="size-4" /> {{ meet.venue_name }}</span
                    >
                </div>
            </template>
            <template #actions>
                <Button
                    variant="outline"
                    @click="
                        meetKey++;
                        editingMeet = true;
                    "
                >
                    <Pencil class="size-4" /> Edit
                </Button>
                <Button
                    variant="ghost"
                    class="text-destructive hover:bg-destructive/10 hover:text-destructive"
                    @click="
                        askDelete(
                            `Delete ${meet.name}?`,
                            'Its sessions and age groups go with it. You can only do this before entries are taken.',
                            destroy(meet.id),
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
            <div class="rounded-2xl border p-4">
                <div class="font-display text-4xl font-bold tabular">
                    {{ ageGroups.length }}
                </div>
                <div class="text-sm text-muted-foreground">age groups</div>
            </div>
            <div class="rounded-2xl border p-4">
                <div class="font-display text-xl leading-9 font-bold">
                    {{
                        meet.entry_deadline
                            ? formatDate(meet.entry_deadline, 'short')
                            : 'Not set'
                    }}
                </div>
                <div class="text-sm text-muted-foreground">entries close</div>
            </div>
        </div>

        <div
            class="flex animate-rise flex-wrap items-center justify-between gap-3 [--i:2]"
        >
            <SegmentedControl
                v-model="tab"
                :options="tabs"
                label="Meet parts"
            />
            <div class="flex flex-wrap gap-2">
                <template v-if="tab === 'sessions'">
                    <Button @click="openSession(null)">
                        <Plus class="size-4" /> Add session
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
                                                'The session is removed from this meet.',
                                                sessionRoutes.destroy([
                                                    meet.id,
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
                    description="Split each day into sessions (for example Day 1 Morning). The timetable is built inside them."
                >
                    <Button @click="openSession(null)">
                        <Plus class="size-4" /> Add session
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
                                                'Athletes will no longer be placed in this group for this meet.',
                                                ageGroupRoutes.destroy([
                                                    meet.id,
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
                    :description="`Add the usual U14, U17 and U20 groups for ${meet.competition_year} in one click, then adjust them if NASH's rules differ.`"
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

    <!-- Edit meet -->
    <FormDialog
        v-model:open="editingMeet"
        title="Edit meet"
        :form="update.form(meet.id)"
        :form-key="meetKey"
        size="lg"
    >
        <template #default="{ errors }">
            <MeetFields :options="options" :errors="errors" :meet="meet" />
        </template>
    </FormDialog>

    <!-- Session -->
    <FormDialog
        v-model:open="sessionOpen"
        :title="editingSession ? 'Edit session' : 'Add session'"
        :description="`Between ${formatDateRange(meet.starts_on, meet.ends_on)}.`"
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
                            `${meet.starts_on}T08:00`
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
                            editingSession?.ends_at ?? `${meet.starts_on}T12:30`
                        "
                        required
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
