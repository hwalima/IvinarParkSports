<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    ClipboardCheck,
    DoorOpen,
    Eye,
    Flag,
    Pencil,
    PenLine,
    Plus,
    Smartphone,
    Timer,
    Trash2,
    UserCog,
} from '@lucide/vue';
import type { Component } from 'vue';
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
import { formatTime } from '@/lib/format';
import { index as meetsIndex } from '@/routes/meets';
import { destroy, index, store, update } from '@/routes/officials';

/**
 * Who writes what at this meet (blueprint 04 §2, 05 §11): one writer per
 * heat or flight. An assignment on a heat beats one on its programme item,
 * which beats one for the whole meet. With no assignment for a role, any
 * official holding that role may write, as before.
 */
type RoleValue =
    | 'recorder'
    | 'starter'
    | 'timekeeper'
    | 'chief_timekeeper'
    | 'call_room_steward';

type Role = {
    value: RoleValue;
    label: string;
    writes: string;
    applies_to: 'field' | 'track' | 'any';
    permission: string;
};

type UnitRow = { id: number; label: string; status_label: string };
type Item = {
    id: number;
    title: string;
    code: string;
    kind: 'track' | 'field';
    scheduled_at: string | null;
    units: UnitRow[];
};

type Assignment = {
    id: number;
    role: RoleValue;
    programme_item_id: number | null;
    unit_id: number | null;
    user: { id: number; name: string };
    device: { id: number; name: string; revoked: boolean } | null;
    target_no: number | null;
    watch_no: number | null;
    is_writer: boolean;
};

const props = defineProps<{
    event: { id: number; name: string };
    roles: Role[];
    items: Item[];
    officials: { id: number; name: string; roles: RoleValue[] }[];
    devices: {
        id: number;
        name: string;
        user_id: number | null;
        last_seen_at: string | null;
    }[];
    assignments: Assignment[];
}>();

defineOptions({
    layout: (props: { event: { id: number; name: string } }) => ({
        breadcrumbs: [
            { title: 'Meets', href: meetsIndex() },
            {
                title: `Officials · ${props.event.name}`,
                href: index(props.event.id),
            },
        ],
    }),
});

const icons: Record<RoleValue, Component> = {
    recorder: PenLine,
    starter: Flag,
    timekeeper: Timer,
    chief_timekeeper: ClipboardCheck,
    call_room_steward: DoorOpen,
};

const roleLabel = (value: RoleValue) =>
    props.roles.find((r) => r.value === value)?.label ?? value;

function slot(a: Assignment): string | null {
    if (a.target_no === null) {
        return null;
    }

    return `Lane or place ${a.target_no}${a.watch_no ? ` · watch ${a.watch_no}` : ''}`;
}

// ---- Grouping ----------------------------------------------------------

const search = ref('');
const onlyAssigned = ref<'all' | 'assigned'>('all');

const wholeMeet = computed(() =>
    props.assignments.filter((a) => a.programme_item_id === null),
);

const groups = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.items
        .map((item) => {
            const mine = props.assignments.filter(
                (a) => a.programme_item_id === item.id,
            );

            return {
                item,
                total: mine.length,
                itemWide: mine.filter((a) => a.unit_id === null),
                units: item.units.map((unit) => ({
                    unit,
                    rows: mine.filter((a) => a.unit_id === unit.id),
                })),
            };
        })
        .filter(
            (g) =>
                (onlyAssigned.value === 'all' || g.total > 0) &&
                (term === '' ||
                    `${g.item.title} ${g.item.code}`
                        .toLowerCase()
                        .includes(term) ||
                    props.assignments.some(
                        (a) =>
                            a.programme_item_id === g.item.id &&
                            a.user.name.toLowerCase().includes(term),
                    )),
        );
});

const filters = computed(() => [
    { value: 'all' as const, label: 'All items', count: props.items.length },
    {
        value: 'assigned' as const,
        label: 'With officials',
        count: new Set(
            props.assignments
                .map((a) => a.programme_item_id)
                .filter((id) => id !== null),
        ).size,
    },
]);

const perRole = computed(() =>
    props.roles.map((role) => ({
        ...role,
        count: props.assignments.filter(
            (a) => a.role === role.value && a.is_writer,
        ).length,
    })),
);

// ---- Add / edit --------------------------------------------------------

type Scope = 'event' | 'item' | 'unit';
const formOpen = ref(false);
const formKey = ref(0);
const editing = ref<Assignment | null>(null);
const draft = ref({
    role: '' as RoleValue | '',
    user_id: '',
    scope: 'event' as Scope,
    programme_item_id: '',
    unit_id: '',
    device_id: '',
    target_no: '',
    watch_no: '1',
    is_writer: true,
});

function openForm(
    assignment: Assignment | null,
    preset: Partial<typeof draft.value> = {},
): void {
    editing.value = assignment;
    draft.value = assignment
        ? {
              role: assignment.role,
              user_id: String(assignment.user.id),
              scope: assignment.unit_id
                  ? 'unit'
                  : assignment.programme_item_id
                    ? 'item'
                    : 'event',
              programme_item_id: String(assignment.programme_item_id ?? ''),
              unit_id: String(assignment.unit_id ?? ''),
              device_id: String(assignment.device?.id ?? ''),
              target_no: String(assignment.target_no ?? ''),
              watch_no: String(assignment.watch_no ?? 1),
              is_writer: assignment.is_writer,
          }
        : {
              role: '',
              user_id: '',
              scope: 'event',
              programme_item_id: '',
              unit_id: '',
              device_id: '',
              target_no: '',
              watch_no: '1',
              is_writer: true,
              ...preset,
          };
    formKey.value++;
    formOpen.value = true;
}

const draftItem = computed(() =>
    props.items.find((i) => String(i.id) === draft.value.programme_item_id),
);

const roleOptions = computed(() =>
    props.roles
        .filter(
            (r) =>
                draft.value.scope === 'event' ||
                !draftItem.value ||
                r.applies_to === 'any' ||
                r.applies_to === draftItem.value.kind,
        )
        .map((r) => ({ value: r.value, label: r.label })),
);

const roleHint = computed(
    () => props.roles.find((r) => r.value === draft.value.role)?.writes,
);

const officialOptions = computed(() =>
    props.officials
        .filter(
            (o) =>
                draft.value.role === '' ||
                o.roles.includes(draft.value.role as RoleValue),
        )
        .map((o) => ({ value: String(o.id), label: o.name })),
);

const itemOptions = computed(() =>
    props.items.map((i) => ({
        value: String(i.id),
        label: `${i.scheduled_at ? formatTime(i.scheduled_at) + ' · ' : ''}${i.title}`,
    })),
);

const unitOptions = computed(() =>
    (draftItem.value?.units ?? []).map((u) => ({
        value: String(u.id),
        label: `${u.label} · ${u.status_label}`,
    })),
);

const deviceOptions = computed(() =>
    props.devices
        .filter((d) => String(d.user_id) === draft.value.user_id)
        .map((d) => ({ value: String(d.id), label: d.name })),
);

const scopes = [
    { value: 'event' as Scope, label: 'Whole meet' },
    { value: 'item' as Scope, label: 'Programme item' },
    { value: 'unit' as Scope, label: 'Heat or flight' },
];

const formAction = computed(() =>
    editing.value
        ? update.form([props.event.id, editing.value.id])
        : store.form(props.event.id),
);

// ---- Delete ------------------------------------------------------------

const removing = ref<Assignment | null>(null);
const removeOpen = computed({
    get: () => removing.value !== null,
    set: (open: boolean) => !open && (removing.value = null),
});
</script>

<template>
    <Head :title="`Officials · ${event.name}`" />

    <div class="mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6">
        <PageHeader
            :eyebrow="event.name"
            title="Officials"
            description="Who writes what: the starter of a heat, the timekeeper on each lane and watch, the recorder of a flight, the call-room steward. Anyone else with the role sees the pad but only watches. To hand over during a meet, edit the assignment."
        >
            <template #actions>
                <Button @click="openForm(null)">
                    <Plus class="size-4" /> Assign an official
                </Button>
            </template>
        </PageHeader>

        <ul
            class="grid animate-rise grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5"
        >
            <li
                v-for="(role, i) in perRole"
                :key="role.value"
                class="flex card-lift animate-rise items-center gap-3 rounded-2xl border bg-card p-3"
                :style="{ '--i': i }"
            >
                <div
                    class="grid size-10 shrink-0 place-items-center rounded-xl bg-ink text-gold"
                >
                    <component :is="icons[role.value]" class="size-5" />
                </div>
                <div class="min-w-0">
                    <div
                        class="font-display text-2xl leading-none font-bold tabular-nums"
                    >
                        {{ role.count }}
                    </div>
                    <div class="truncate text-xs text-muted-foreground">
                        {{ role.label }}
                    </div>
                </div>
            </li>
        </ul>

        <!-- Whole meet -->
        <section
            class="animate-rise rounded-2xl border bg-card p-4"
            style="--i: 2"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2
                        class="font-display text-xl font-bold tracking-wide uppercase"
                    >
                        Whole meet
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Used for every heat and flight that has no assignment of
                        its own.
                    </p>
                </div>
                <Button
                    size="sm"
                    variant="outline"
                    @click="openForm(null, { scope: 'event' })"
                >
                    <Plus class="size-4" /> Add
                </Button>
            </div>
            <TransitionGroup
                tag="ul"
                class="mt-3 flex flex-wrap gap-2 empty:hidden"
                enter-active-class="transition duration-300"
                enter-from-class="opacity-0 scale-95"
            >
                <li v-for="a in wholeMeet" :key="a.id">
                    <div
                        class="group flex items-center gap-2 rounded-full border py-1 pr-1 pl-3 text-sm transition hover:border-gold"
                        :class="a.is_writer ? '' : 'border-dashed opacity-80'"
                    >
                        <component
                            :is="a.is_writer ? icons[a.role] : Eye"
                            class="size-4 shrink-0 text-muted-foreground"
                        />
                        <span class="font-semibold">{{ a.user.name }}</span>
                        <span class="text-muted-foreground">{{
                            roleLabel(a.role)
                        }}</span>
                        <span
                            v-if="a.device"
                            class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                            :class="a.device.revoked ? 'text-destructive' : ''"
                            ><Smartphone class="size-3" />{{
                                a.device.name
                            }}</span
                        >
                        <button
                            type="button"
                            class="grid size-7 place-items-center rounded-full transition hover:bg-muted"
                            :aria-label="`Edit ${a.user.name}`"
                            @click="openForm(a)"
                        >
                            <Pencil class="size-3.5" />
                        </button>
                        <button
                            type="button"
                            class="grid size-7 place-items-center rounded-full text-destructive transition hover:bg-destructive/10"
                            :aria-label="`Remove ${a.user.name}`"
                            @click="removing = a"
                        >
                            <Trash2 class="size-3.5" />
                        </button>
                    </div>
                </li>
            </TransitionGroup>
            <p
                v-if="wholeMeet.length === 0"
                class="mt-3 text-sm text-muted-foreground"
            >
                Nobody yet: any official with the role may write.
            </p>
        </section>

        <div
            class="flex animate-rise flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <SegmentedControl
                v-model="onlyAssigned"
                :options="filters"
                label="Show"
            />
            <SearchInput
                v-model="search"
                placeholder="Search item or official"
            />
        </div>

        <EmptyState
            v-if="groups.length === 0"
            :icon="UserCog"
            :title="items.length === 0 ? 'No programme yet' : 'Nothing matches'"
            :description="
                items.length === 0
                    ? 'Build the programme first, then assign officials to its items, heats and flights.'
                    : 'Try another search, or show all items.'
            "
        />

        <ul v-else class="grid gap-4 lg:grid-cols-2">
            <li
                v-for="(g, i) in groups"
                :key="g.item.id"
                class="flex card-lift animate-rise flex-col overflow-hidden rounded-2xl border bg-card"
                :style="{ '--i': i }"
            >
                <div class="flex items-start justify-between gap-3 p-4 pb-2">
                    <div class="min-w-0">
                        <h3
                            class="truncate font-display text-xl leading-tight font-bold uppercase"
                        >
                            {{ g.item.title }}
                        </h3>
                        <p class="text-xs text-muted-foreground">
                            <span
                                v-if="g.item.scheduled_at"
                                class="tabular-nums"
                                >{{ formatTime(g.item.scheduled_at) }} ·
                            </span>
                            {{ g.item.kind === 'track' ? 'Track' : 'Field' }}
                            · {{ g.item.units.length }}
                            {{
                                g.item.kind === 'track'
                                    ? g.item.units.length === 1
                                        ? 'race'
                                        : 'races'
                                    : g.item.units.length === 1
                                      ? 'flight'
                                      : 'flights'
                            }}
                        </p>
                    </div>
                    <Button
                        size="sm"
                        variant="outline"
                        @click="
                            openForm(null, {
                                scope: 'item',
                                programme_item_id: String(g.item.id),
                            })
                        "
                    >
                        <Plus class="size-4" /> Add
                    </Button>
                </div>

                <div class="space-y-3 p-4 pt-2">
                    <div v-if="g.itemWide.length > 0">
                        <div
                            class="mb-1.5 text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                        >
                            Every
                            {{ g.item.kind === 'track' ? 'race' : 'flight' }}
                        </div>
                        <ul class="flex flex-wrap gap-2">
                            <li v-for="a in g.itemWide" :key="a.id">
                                <div
                                    class="flex items-center gap-2 rounded-full border py-1 pr-1 pl-3 text-sm transition hover:border-gold"
                                    :class="
                                        a.is_writer
                                            ? ''
                                            : 'border-dashed opacity-80'
                                    "
                                >
                                    <component
                                        :is="a.is_writer ? icons[a.role] : Eye"
                                        class="size-4 shrink-0 text-muted-foreground"
                                    />
                                    <span class="font-semibold">{{
                                        a.user.name
                                    }}</span>
                                    <span class="text-muted-foreground">{{
                                        slot(a) ?? roleLabel(a.role)
                                    }}</span>
                                    <button
                                        type="button"
                                        class="grid size-7 place-items-center rounded-full transition hover:bg-muted"
                                        :aria-label="`Edit ${a.user.name}`"
                                        @click="openForm(a)"
                                    >
                                        <Pencil class="size-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        class="grid size-7 place-items-center rounded-full text-destructive transition hover:bg-destructive/10"
                                        :aria-label="`Remove ${a.user.name}`"
                                        @click="removing = a"
                                    >
                                        <Trash2 class="size-3.5" />
                                    </button>
                                </div>
                            </li>
                        </ul>
                    </div>

                    <div
                        v-for="u in g.units"
                        :key="u.unit.id"
                        class="rounded-xl bg-muted/40 p-2.5"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0 text-sm">
                                <span class="font-semibold">{{
                                    u.unit.label
                                }}</span>
                                <span class="text-muted-foreground">
                                    · {{ u.unit.status_label }}</span
                                >
                            </div>
                            <button
                                type="button"
                                class="inline-flex h-8 items-center gap-1 rounded-full px-2.5 text-xs font-semibold transition hover:bg-background"
                                @click="
                                    openForm(null, {
                                        scope: 'unit',
                                        programme_item_id: String(g.item.id),
                                        unit_id: String(u.unit.id),
                                    })
                                "
                            >
                                <Plus class="size-3.5" /> Assign
                            </button>
                        </div>
                        <ul
                            v-if="u.rows.length > 0"
                            class="mt-1.5 flex flex-wrap gap-1.5"
                        >
                            <li v-for="a in u.rows" :key="a.id">
                                <div
                                    class="flex items-center gap-1.5 rounded-full border bg-card py-0.5 pr-0.5 pl-2.5 text-xs transition hover:border-gold"
                                    :class="
                                        a.is_writer
                                            ? ''
                                            : 'border-dashed opacity-80'
                                    "
                                >
                                    <component
                                        :is="a.is_writer ? icons[a.role] : Eye"
                                        class="size-3.5 shrink-0 text-muted-foreground"
                                    />
                                    <span class="font-semibold">{{
                                        a.user.name
                                    }}</span>
                                    <span class="text-muted-foreground">{{
                                        slot(a) ?? roleLabel(a.role)
                                    }}</span>
                                    <button
                                        type="button"
                                        class="grid size-6 place-items-center rounded-full transition hover:bg-muted"
                                        :aria-label="`Edit ${a.user.name}`"
                                        @click="openForm(a)"
                                    >
                                        <Pencil class="size-3" />
                                    </button>
                                    <button
                                        type="button"
                                        class="grid size-6 place-items-center rounded-full text-destructive transition hover:bg-destructive/10"
                                        :aria-label="`Remove ${a.user.name}`"
                                        @click="removing = a"
                                    >
                                        <Trash2 class="size-3" />
                                    </button>
                                </div>
                            </li>
                        </ul>
                    </div>
                </div>
            </li>
        </ul>

        <FormDialog
            v-model:open="formOpen"
            :title="editing ? 'Change assignment' : 'Assign an official'"
            :description="
                editing
                    ? 'The pads follow the change from their next write.'
                    : 'Pick the role, who does it, and where.'
            "
            :form="formAction"
            :form-key="formKey"
            :submit-label="editing ? 'Save' : 'Assign'"
            size="lg"
        >
            <template #default="{ errors }">
                <FormField label="Where" :error="errors.scope">
                    <SegmentedControl
                        v-model="draft.scope"
                        :options="scopes"
                        label="Where"
                    />
                    <input type="hidden" name="scope" :value="draft.scope" />
                </FormField>

                <div
                    v-if="draft.scope !== 'event'"
                    class="grid gap-4 sm:grid-cols-2"
                >
                    <FormField
                        label="Programme item"
                        for="a-item"
                        :error="errors.programme_item_id"
                        :class="draft.scope === 'item' ? 'sm:col-span-2' : ''"
                    >
                        <NativeSelect
                            id="a-item"
                            v-model="draft.programme_item_id"
                            name="programme_item_id"
                            :options="itemOptions"
                            placeholder="Pick an item"
                            @change="draft.unit_id = ''"
                        />
                    </FormField>
                    <FormField
                        v-if="draft.scope === 'unit'"
                        :label="
                            draftItem?.kind === 'field'
                                ? 'Flight'
                                : 'Heat or race'
                        "
                        for="a-unit"
                        :error="errors.unit_id"
                    >
                        <NativeSelect
                            id="a-unit"
                            v-model="draft.unit_id"
                            name="unit_id"
                            :options="unitOptions"
                            placeholder="Pick one"
                        />
                    </FormField>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label="Role"
                        for="a-role"
                        :error="errors.role"
                        :hint="roleHint"
                    >
                        <NativeSelect
                            id="a-role"
                            v-model="draft.role"
                            name="role"
                            :options="roleOptions"
                            placeholder="Pick a role"
                        />
                    </FormField>
                    <FormField
                        label="Official"
                        for="a-user"
                        :error="errors.user_id"
                        :hint="
                            draft.role && officialOptions.length === 0
                                ? 'Nobody has this role yet. Give it to someone on the Users page.'
                                : undefined
                        "
                    >
                        <NativeSelect
                            id="a-user"
                            v-model="draft.user_id"
                            name="user_id"
                            :options="officialOptions"
                            placeholder="Pick an official"
                            @change="draft.device_id = ''"
                        />
                    </FormField>
                </div>

                <Transition
                    enter-active-class="transition duration-300"
                    enter-from-class="opacity-0 -translate-y-1"
                >
                    <div
                        v-if="draft.role === 'timekeeper'"
                        class="grid gap-4 sm:grid-cols-2"
                    >
                        <FormField
                            label="Lane or place"
                            for="a-target"
                            optional
                            :error="errors.target_no"
                            hint="Lane in lane races; finishing place otherwise."
                        >
                            <Input
                                id="a-target"
                                v-model="draft.target_no"
                                name="target_no"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                max="30"
                            />
                        </FormField>
                        <FormField
                            label="Watch"
                            for="a-watch"
                            :error="errors.watch_no"
                        >
                            <NativeSelect
                                id="a-watch"
                                v-model="draft.watch_no"
                                name="watch_no"
                                :options="[
                                    { value: '1', label: 'Watch 1' },
                                    { value: '2', label: 'Watch 2' },
                                    { value: '3', label: 'Watch 3' },
                                ]"
                            />
                        </FormField>
                    </div>
                </Transition>

                <FormField
                    label="Device"
                    for="a-device"
                    optional
                    :error="errors.device_id"
                    :hint="
                        draft.user_id && deviceOptions.length === 0
                            ? 'This official has not opened a pad yet. Leave it open: any of their devices may write.'
                            : 'Pin to one device so nobody writes from a second phone.'
                    "
                >
                    <NativeSelect
                        id="a-device"
                        v-model="draft.device_id"
                        name="device_id"
                        :options="deviceOptions"
                        placeholder="Any of their devices"
                    />
                </FormField>

                <SwitchField
                    name="is_writer"
                    label="Writes results"
                    description="Off: this official sees the pad but only watches, for example a second starter on standby."
                    :default-value="draft.is_writer"
                />
            </template>
        </FormDialog>

        <ConfirmDialog
            v-model:open="removeOpen"
            :title="`Remove ${removing?.user.name ?? 'this official'}?`"
            :description="`They stop being ${removing ? roleLabel(removing.role).toLowerCase() : ''} here. If nobody else is assigned, any official with the role may write again.`"
            confirm-label="Remove"
            :action="removing ? destroy([event.id, removing.id]) : null"
        />
    </div>
</template>
