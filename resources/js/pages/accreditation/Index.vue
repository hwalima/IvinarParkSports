<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Ban,
    Check,
    Grid3x3,
    IdCard,
    KeyRound,
    Pencil,
    Plus,
    Printer,
    RotateCcw,
    School,
    Trash2,
    UserPlus,
    Users,
    X,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import ConfirmDialog from '@/components/arena/ConfirmDialog.vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import FormDialog from '@/components/arena/FormDialog.vue';
import FormField from '@/components/arena/FormField.vue';
import NativeSelect from '@/components/arena/NativeSelect.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import {
    bulk,
    destroy,
    index as accreditationIndex,
    print as printSheet,
    restore,
    revoke,
    store,
    update,
    zones as saveZones,
} from '@/routes/accreditation';
import { index as meetsIndex } from '@/routes/meets';

/**
 * Accreditation for one event (blueprint 06 §1–2). Tags carry a colour
 * band for the category, big zone numbers and a signed QR. A lost tag is
 * revoked and a new one issued; gates refuse the old QR from then on.
 */
type Category = {
    value: string;
    label: string;
    colour: string;
    ink: string;
    letter: string;
};
type Zone = {
    id?: number;
    number: number;
    name: string;
    categories: string[];
};
type Credential = {
    id: number;
    uuid: string;
    holder_type: 'athlete' | 'user' | 'guest';
    holder_id: number | null;
    name: string;
    organisation: string | null;
    role_title: string | null;
    category: string;
    zones: number[];
    valid_from: string;
    valid_to: string;
    printed_at: string | null;
    print_count: number;
    revoked_at: string | null;
    revoked_by: string | null;
    revoked_reason: string | null;
};
type Person = { id: number; name: string; organisation: string | null };
type StaffPerson = Person & { category: string; role_title: string | null };

const props = defineProps<{
    event: { id: number; name: string; starts_on: string; ends_on: string };
    categories: Category[];
    zones: Zone[];
    credentials: Credential[];
    athletes: Person[];
    users: StaffPerson[];
    schools: { id: number; name: string }[];
    signing: { key_id: string; fallback: boolean };
}>();

defineOptions({
    layout: (props: { event: { id: number; name: string } }) => ({
        breadcrumbs: [
            { title: 'Meets', href: meetsIndex() },
            {
                title: `${props.event.name} · Accreditation`,
                href: accreditationIndex(props.event.id),
            },
        ],
    }),
});

const byCategory = computed(
    () => new Map(props.categories.map((c) => [c.value, c])),
);
const cat = (value: string): Category =>
    byCategory.value.get(value) ?? props.categories[0];

// Filters
type Tab = 'live' | 'unprinted' | 'revoked' | 'all';
const tab = ref<Tab>('live');
const search = ref('');
const only = ref<string | null>(null);

const live = computed(() => props.credentials.filter((c) => !c.revoked_at));
const tabs = computed(() => [
    { value: 'live' as Tab, label: 'Live', count: live.value.length },
    {
        value: 'unprinted' as Tab,
        label: 'To print',
        count: live.value.filter((c) => !c.printed_at).length,
    },
    {
        value: 'revoked' as Tab,
        label: 'Revoked',
        count: props.credentials.length - live.value.length,
    },
    { value: 'all' as Tab, label: 'All', count: props.credentials.length },
]);

const counts = computed(() => {
    const map = new Map<string, number>();
    for (const c of live.value) {
        map.set(c.category, (map.get(c.category) ?? 0) + 1);
    }

    return map;
});

const shown = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.credentials.filter((c) => {
        if (tab.value === 'live' && c.revoked_at) {
            return false;
        }
        if (tab.value === 'unprinted' && (c.revoked_at || c.printed_at)) {
            return false;
        }
        if (tab.value === 'revoked' && !c.revoked_at) {
            return false;
        }
        if (only.value && c.category !== only.value) {
            return false;
        }

        return (
            term === '' ||
            `${c.name} ${c.organisation ?? ''} ${c.role_title ?? ''} ${c.uuid.slice(0, 8)}`
                .toLowerCase()
                .includes(term)
        );
    });
});

// Selection for printing
const selected = ref<Set<number>>(new Set());
function toggle(id: number): void {
    const next = new Set(selected.value);
    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }
    selected.value = next;
}
const selectableShown = computed(() =>
    shown.value.filter((c) => !c.revoked_at),
);
const allShownSelected = computed(
    () =>
        selectableShown.value.length > 0 &&
        selectableShown.value.every((c) => selected.value.has(c.id)),
);
function toggleAll(): void {
    selected.value = allShownSelected.value
        ? new Set()
        : new Set(selectableShown.value.map((c) => c.id));
}
watch(
    () => props.credentials,
    (list) => {
        const ids = new Set(list.filter((c) => !c.revoked_at).map((c) => c.id));
        selected.value = new Set(
            [...selected.value].filter((id) => ids.has(id)),
        );
    },
);

function openPrint(ids: number[] | null): void {
    const url = printSheet(props.event.id, {
        query: ids && ids.length ? { ids: ids.join(',') } : {},
    }).url;
    window.open(url, '_blank', 'noopener');
}
const unprintedCount = computed(
    () => live.value.filter((c) => !c.printed_at).length,
);

const fmt = (iso: string) =>
    new Date(`${iso}T00:00:00`).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
    });

// Issue / edit dialog
type Draft = {
    holder_type: 'athlete' | 'user' | 'guest';
    holder_id: string;
    name: string;
    organisation: string;
    role_title: string;
    category: string;
    zones: number[];
    valid_from: string;
    valid_to: string;
};
const issueOpen = ref(false);
const editing = ref<Credential | null>(null);
const editOpen = computed({
    get: () => editing.value !== null,
    set: (open: boolean) => !open && (editing.value = null),
});
const draft = reactive<Draft>(blank());
const dialogKey = ref(0);

function defaultsFor(category: string): number[] {
    return props.zones
        .filter((z) => z.categories.includes(category))
        .map((z) => z.number);
}

function blank(): Draft {
    return {
        holder_type: 'athlete',
        holder_id: '',
        name: '',
        organisation: '',
        role_title: '',
        category: 'athlete',
        zones: defaultsFor('athlete'),
        valid_from: props.event.starts_on,
        valid_to: props.event.ends_on,
    };
}

function startIssue(): void {
    Object.assign(draft, blank());
    dialogKey.value++;
    issueOpen.value = true;
}

function startEdit(c: Credential): void {
    Object.assign(draft, {
        holder_type: c.holder_type,
        holder_id: c.holder_id ? String(c.holder_id) : '',
        name: c.name,
        organisation: c.organisation ?? '',
        role_title: c.role_title ?? '',
        category: c.category,
        zones: [...c.zones],
        valid_from: c.valid_from,
        valid_to: c.valid_to,
    });
    dialogKey.value++;
    editing.value = c;
}

// People who already have a live tag are left out of the pickers.
const taken = computed(() => {
    const set = new Set<string>();
    for (const c of live.value) {
        if (c.holder_id) {
            set.add(`${c.holder_type}:${c.holder_id}`);
        }
    }

    return set;
});
const athleteOptions = computed(() =>
    props.athletes
        .filter((a) => !taken.value.has(`athlete:${a.id}`))
        .map((a) => ({
            value: String(a.id),
            label: `${a.name} — ${a.organisation ?? ''}`,
        })),
);
const userOptions = computed(() =>
    props.users
        .filter((u) => !taken.value.has(`user:${u.id}`))
        .map((u) => ({
            value: String(u.id),
            label: u.role_title ? `${u.name} — ${u.role_title}` : u.name,
        })),
);
const holderTabs = [
    { value: 'athlete' as const, label: 'Athlete' },
    { value: 'user' as const, label: 'Staff' },
    { value: 'guest' as const, label: 'Guest' },
];

watch(
    () => draft.holder_type,
    (type) => {
        if (editing.value) {
            return;
        }
        draft.holder_id = '';
        draft.name = '';
        draft.organisation = '';
        draft.role_title = '';
        setCategory(
            type === 'athlete'
                ? 'athlete'
                : type === 'user'
                  ? 'staff'
                  : 'media',
        );
    },
);

watch(
    () => draft.holder_id,
    (id) => {
        if (editing.value || !id) {
            return;
        }
        if (draft.holder_type === 'athlete') {
            const a = props.athletes.find((x) => String(x.id) === id);
            if (a) {
                draft.name = a.name;
                draft.organisation = a.organisation ?? '';
                setCategory('athlete');
            }
        } else if (draft.holder_type === 'user') {
            const u = props.users.find((x) => String(x.id) === id);
            if (u) {
                draft.name = u.name;
                draft.organisation = u.organisation ?? '';
                draft.role_title = u.role_title ?? '';
                setCategory(u.category);
            }
        }
    },
);

function setCategory(value: string): void {
    draft.category = value;
    draft.zones = defaultsFor(value);
}

function toggleZone(n: number): void {
    draft.zones = draft.zones.includes(n)
        ? draft.zones.filter((z) => z !== n)
        : [...draft.zones, n].sort((a, b) => a - b);
}

// Revoke / restore / delete
const revoking = ref<Credential | null>(null);
const revokeOpen = computed({
    get: () => revoking.value !== null,
    set: (open: boolean) => !open && (revoking.value = null),
});
const restoring = ref<Credential | null>(null);
const restoreOpen = computed({
    get: () => restoring.value !== null,
    set: (open: boolean) => !open && (restoring.value = null),
});
const removing = ref<Credential | null>(null);
const removeOpen = computed({
    get: () => removing.value !== null,
    set: (open: boolean) => !open && (removing.value = null),
});

// Bulk issue
const bulkAthletesOpen = ref(false);
const bulkStaffOpen = ref(false);

// Zone matrix editor
const matrixOpen = ref(false);
const matrix = ref<Zone[]>([]);
const matrixBusy = ref(false);
const matrixError = ref<string | null>(null);

function openMatrix(): void {
    matrix.value = props.zones.map((z) => ({
        number: z.number,
        name: z.name,
        categories: [...z.categories],
    }));
    matrixError.value = null;
    matrixOpen.value = true;
}
function flip(zone: Zone, category: string): void {
    zone.categories = zone.categories.includes(category)
        ? zone.categories.filter((c) => c !== category)
        : [...zone.categories, category];
}
const freeNumber = computed(() => {
    for (let n = 1; n <= 9; n++) {
        if (!matrix.value.some((z) => z.number === n)) {
            return n;
        }
    }

    return null;
});
function addZone(): void {
    if (freeNumber.value === null) {
        return;
    }
    matrix.value = [
        ...matrix.value,
        { number: freeNumber.value, name: '', categories: [] },
    ].sort((a, b) => a.number - b.number);
}
function dropZone(zone: Zone): void {
    matrix.value = matrix.value.filter((z) => z !== zone);
}
function submitMatrix(): void {
    if (matrix.value.some((z) => z.name.trim() === '')) {
        matrixError.value = 'Every zone needs a name.';

        return;
    }
    matrixBusy.value = true;
    router.put(
        saveZones(props.event.id).url,
        { zones: matrix.value },
        {
            preserveScroll: true,
            onSuccess: () => (matrixOpen.value = false),
            onError: (errors) =>
                (matrixError.value =
                    Object.values(errors)[0] ?? 'Could not save the zones.'),
            onFinish: () => (matrixBusy.value = false),
        },
    );
}
</script>

<template>
    <Head :title="`Accreditation · ${event.name}`" />

    <div class="mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6">
        <PageHeader
            :eyebrow="event.name"
            title="Accreditation"
            description="Tags for athletes, officials, staff, media and guests. Each carries a signed QR code with no names in it, the zones it opens and the dates it is good for. A lost tag is revoked and reissued: gates refuse the old one."
        >
            <template #actions>
                <Button variant="outline" @click="openMatrix">
                    <Grid3x3 class="size-4" /> Zones
                </Button>
                <Button
                    variant="outline"
                    :disabled="unprintedCount === 0"
                    @click="openPrint(null)"
                >
                    <Printer class="size-4" /> Print new ({{ unprintedCount }})
                </Button>
                <Button @click="startIssue">
                    <Plus class="size-4" /> Issue tag
                </Button>
            </template>
        </PageHeader>

        <div
            v-if="signing.fallback"
            class="flex animate-rise items-start gap-3 rounded-2xl border border-warning/40 bg-warning/10 p-4 text-sm"
        >
            <KeyRound class="mt-0.5 size-5 shrink-0 text-warning" />
            <div>
                <p class="font-semibold">No signing key is set yet</p>
                <p class="text-muted-foreground">
                    Tags are signed with a key made from this server’s app key,
                    so tags printed here will not check on the other server.
                    Before printing for the meet, run
                    <code class="rounded bg-muted px-1"
                        >php artisan arena:credential-key</code
                    >
                    and copy the key to the venue server and the online copy.
                </p>
            </div>
        </div>

        <!-- Category tiles: a count per category, tap to filter -->
        <div
            class="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-8"
            role="group"
            aria-label="Filter by category"
        >
            <button
                v-for="(c, i) in categories"
                :key="c.value"
                type="button"
                class="group relative card-lift animate-rise overflow-hidden rounded-2xl border bg-card p-3 text-left"
                :class="only === c.value ? 'ring-2 ring-gold' : ''"
                :style="{ '--i': i }"
                :aria-pressed="only === c.value"
                @click="only = only === c.value ? null : c.value"
            >
                <span
                    class="absolute inset-x-0 top-0 h-1.5 transition-all group-hover:h-2"
                    :style="{ background: c.colour }"
                />
                <span class="mt-1 flex items-center justify-between gap-2">
                    <span
                        class="grid size-7 place-items-center rounded-lg font-display text-sm font-bold"
                        :style="{ background: c.colour, color: c.ink }"
                        >{{ c.letter }}</span
                    >
                    <span
                        class="font-display text-2xl font-bold tabular-nums"
                        >{{ counts.get(c.value) ?? 0 }}</span
                    >
                </span>
                <span
                    class="mt-1 block truncate text-xs text-muted-foreground"
                    >{{ c.label }}</span
                >
            </button>
        </div>

        <div
            class="flex animate-rise flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
        >
            <div class="flex flex-wrap items-center gap-2">
                <SegmentedControl v-model="tab" :options="tabs" label="Show" />
                <Button
                    v-if="only"
                    size="sm"
                    variant="ghost"
                    @click="only = null"
                >
                    <X class="size-4" /> {{ cat(only).label }}
                </Button>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    size="sm"
                    variant="outline"
                    @click="bulkAthletesOpen = true"
                >
                    <School class="size-4" /> Tags for athletes
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    @click="bulkStaffOpen = true"
                >
                    <Users class="size-4" /> Tags for staff
                </Button>
                <SearchInput
                    v-model="search"
                    placeholder="Search name, school or tag no."
                />
            </div>
        </div>

        <!-- Selection bar -->
        <Transition
            enter-active-class="transition duration-200"
            enter-from-class="opacity-0 -translate-y-1"
            leave-active-class="transition duration-150"
            leave-to-class="opacity-0"
        >
            <div
                v-if="selectableShown.length > 0"
                class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border bg-muted/40 px-4 py-2.5 text-sm"
            >
                <label class="flex cursor-pointer items-center gap-2">
                    <input
                        type="checkbox"
                        class="size-4 accent-[#fcb913]"
                        :checked="allShownSelected"
                        @change="toggleAll"
                    />
                    <span>
                        {{
                            selected.size === 0
                                ? 'Select tags to print'
                                : `${selected.size} selected`
                        }}
                    </span>
                </label>
                <div class="flex gap-2">
                    <Button
                        v-if="selected.size > 0"
                        size="sm"
                        variant="ghost"
                        @click="selected = new Set()"
                        >Clear</Button
                    >
                    <Button
                        size="sm"
                        :disabled="selected.size === 0"
                        @click="openPrint([...selected])"
                    >
                        <Printer class="size-4" /> Print selected
                    </Button>
                </div>
            </div>
        </Transition>

        <EmptyState
            v-if="shown.length === 0"
            :icon="IdCard"
            :title="
                credentials.length === 0
                    ? 'No tags issued yet'
                    : 'No tags match'
            "
            :description="
                credentials.length === 0
                    ? 'Start with “Tags for athletes” and “Tags for staff”, then issue media and guest tags one by one.'
                    : 'Try another search, tab or category.'
            "
        />

        <TransitionGroup
            v-else
            tag="ul"
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
            enter-active-class="transition duration-300"
            enter-from-class="opacity-0 translate-y-2"
            leave-active-class="transition duration-200 absolute"
            leave-to-class="opacity-0"
        >
            <li
                v-for="(c, i) in shown"
                :key="c.id"
                class="relative flex card-lift animate-rise flex-col overflow-hidden rounded-2xl border bg-card"
                :class="[
                    c.revoked_at ? 'border-destructive/40 opacity-80' : '',
                    selected.has(c.id) ? 'ring-2 ring-gold' : '',
                ]"
                :style="{ '--i': i }"
            >
                <!-- Colour band, as on the printed tag -->
                <div
                    class="flex items-center justify-between gap-2 px-4 py-2"
                    :style="{
                        background: cat(c.category).colour,
                        color: cat(c.category).ink,
                    }"
                >
                    <span
                        class="font-display text-sm font-bold tracking-wider uppercase"
                        >{{ cat(c.category).label }}</span
                    >
                    <label
                        v-if="!c.revoked_at"
                        class="flex cursor-pointer items-center gap-1.5 text-xs font-semibold"
                    >
                        <input
                            type="checkbox"
                            class="size-4 accent-[#0a0a0a]"
                            :checked="selected.has(c.id)"
                            :aria-label="`Select ${c.name}`"
                            @change="toggle(c.id)"
                        />
                    </label>
                    <span
                        v-else
                        class="rounded bg-black/25 px-1.5 text-xs font-bold uppercase"
                        >Revoked</span
                    >
                </div>

                <div class="flex items-start gap-3 p-4">
                    <div
                        class="grid size-12 shrink-0 place-items-center rounded-2xl bg-ink font-display text-xl font-bold text-gold"
                        aria-hidden="true"
                    >
                        {{
                            c.name
                                .split(' ')
                                .map((p) => p[0])
                                .slice(0, 2)
                                .join('')
                        }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <h2
                            class="truncate font-display text-xl leading-tight font-bold uppercase"
                            :class="c.revoked_at ? 'line-through' : ''"
                        >
                            {{ c.name }}
                        </h2>
                        <p class="truncate text-sm text-muted-foreground">
                            {{ c.organisation ?? '—' }}
                            <template v-if="c.role_title">
                                · {{ c.role_title }}</template
                            >
                        </p>
                    </div>
                    <Button
                        v-if="!c.revoked_at"
                        size="icon"
                        variant="ghost"
                        aria-label="Edit"
                        title="Edit"
                        @click="startEdit(c)"
                    >
                        <Pencil class="size-4" />
                    </Button>
                </div>

                <div class="flex flex-wrap gap-1.5 px-4" aria-label="Zones">
                    <span
                        v-for="z in zones"
                        :key="z.number"
                        class="grid size-8 place-items-center rounded-lg border font-display text-base font-bold tabular-nums transition"
                        :class="
                            c.zones.includes(z.number)
                                ? 'border-ink bg-ink text-white dark:border-gold dark:bg-gold dark:text-ink'
                                : 'border-dashed text-muted-foreground/40'
                        "
                        :title="`Zone ${z.number}: ${z.name}${c.zones.includes(z.number) ? '' : ' (no access)'}`"
                        >{{ z.number }}</span
                    >
                </div>

                <dl
                    class="mt-4 grid grid-cols-3 gap-px border-y bg-border text-center text-xs"
                >
                    <div class="bg-card px-2 py-2.5">
                        <dt class="text-muted-foreground">Valid</dt>
                        <dd class="mt-0.5 font-semibold">
                            {{ fmt(c.valid_from)
                            }}<template v-if="c.valid_to !== c.valid_from">
                                – {{ fmt(c.valid_to) }}</template
                            >
                        </dd>
                    </div>
                    <div class="bg-card px-2 py-2.5">
                        <dt class="text-muted-foreground">Printed</dt>
                        <dd
                            class="mt-0.5 font-semibold"
                            :class="c.printed_at ? 'text-ok' : ''"
                        >
                            {{
                                c.printed_at
                                    ? c.print_count > 1
                                        ? `${c.print_count} times`
                                        : 'Yes'
                                    : 'Not yet'
                            }}
                        </dd>
                    </div>
                    <div class="bg-card px-2 py-2.5">
                        <dt class="text-muted-foreground">Tag no.</dt>
                        <dd class="mt-0.5 font-mono font-semibold">
                            {{ c.uuid.slice(0, 8).toUpperCase() }}
                        </dd>
                    </div>
                </dl>

                <div
                    v-if="c.revoked_at"
                    class="flex items-start gap-2 bg-destructive/5 px-4 py-3 text-sm"
                >
                    <Ban class="mt-0.5 size-4 shrink-0 text-destructive" />
                    <div class="min-w-0">
                        <div class="font-semibold text-destructive">
                            Revoked
                            {{
                                new Date(c.revoked_at).toLocaleString('en-GB', {
                                    day: 'numeric',
                                    month: 'short',
                                    hour: '2-digit',
                                    minute: '2-digit',
                                })
                            }}
                            <template v-if="c.revoked_by">
                                by {{ c.revoked_by }}</template
                            >
                        </div>
                        <div
                            v-if="c.revoked_reason"
                            class="text-muted-foreground"
                        >
                            {{ c.revoked_reason }}
                        </div>
                    </div>
                </div>

                <footer class="mt-auto flex flex-wrap gap-2 p-4">
                    <template v-if="!c.revoked_at">
                        <Button
                            size="sm"
                            variant="outline"
                            @click="openPrint([c.id])"
                        >
                            <Printer class="size-4" />
                            {{ c.printed_at ? 'Reprint' : 'Print' }}
                        </Button>
                        <Button
                            size="sm"
                            variant="destructive"
                            @click="revoking = c"
                        >
                            <Ban class="size-4" /> Revoke
                        </Button>
                    </template>
                    <Button
                        v-else
                        size="sm"
                        variant="outline"
                        @click="restoring = c"
                    >
                        <RotateCcw class="size-4" /> Make live again
                    </Button>
                    <Button
                        v-if="!c.printed_at"
                        size="sm"
                        variant="ghost"
                        @click="removing = c"
                    >
                        <Trash2 class="size-4" /> Delete
                    </Button>
                </footer>
            </li>
        </TransitionGroup>

        <!-- Issue and edit share one form body -->
        <FormDialog
            v-for="mode in ['issue', 'edit'] as const"
            :key="mode"
            :open="mode === 'issue' ? issueOpen : editOpen"
            :title="
                mode === 'issue'
                    ? 'Issue a tag'
                    : `Edit ${editing?.name ?? 'tag'}`
            "
            :description="
                mode === 'issue'
                    ? 'Pick who it is for; the category and zones fill in from the zone matrix and can be changed.'
                    : 'Changes show on the next print. A tag already printed keeps the old zones on paper, so print it again.'
            "
            :form="
                mode === 'issue'
                    ? store.form(event.id)
                    : update.form([event.id, editing?.id ?? 0])
            "
            :form-key="`${mode}-${dialogKey}`"
            :submit-label="mode === 'issue' ? 'Issue tag' : 'Save'"
            size="lg"
            @update:open="
                (v: boolean) =>
                    mode === 'issue' ? (issueOpen = v) : (editOpen = v)
            "
        >
            <template #default="{ errors }">
                <template v-if="mode === 'issue'">
                    <input
                        type="hidden"
                        name="holder_type"
                        :value="draft.holder_type"
                    />
                    <FormField label="Who is it for?">
                        <SegmentedControl
                            v-model="draft.holder_type"
                            :options="holderTabs"
                            label="Holder"
                        />
                    </FormField>
                    <FormField
                        v-if="draft.holder_type !== 'guest'"
                        :label="
                            draft.holder_type === 'athlete'
                                ? 'Athlete entered at this meet'
                                : 'Staff account'
                        "
                        for="c-holder"
                        :error="errors.holder_id"
                        :hint="
                            draft.holder_type === 'athlete' &&
                            athleteOptions.length === 0
                                ? 'Every entered athlete already has a tag.'
                                : undefined
                        "
                    >
                        <NativeSelect
                            id="c-holder"
                            v-model="draft.holder_id"
                            name="holder_id"
                            placeholder="Choose…"
                            :options="
                                draft.holder_type === 'athlete'
                                    ? athleteOptions
                                    : userOptions
                            "
                        />
                    </FormField>
                </template>

                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label="Name on the tag"
                        for="c-name"
                        :error="errors.name"
                    >
                        <Input
                            id="c-name"
                            v-model="draft.name"
                            name="name"
                            required
                            maxlength="120"
                        />
                    </FormField>
                    <FormField
                        label="School or organisation"
                        for="c-org"
                        optional
                        :error="errors.organisation"
                    >
                        <Input
                            id="c-org"
                            v-model="draft.organisation"
                            name="organisation"
                            maxlength="120"
                            placeholder="Chronicle newspaper"
                        />
                    </FormField>
                    <FormField
                        label="Role on the tag"
                        for="c-role"
                        optional
                        :error="errors.role_title"
                    >
                        <Input
                            id="c-role"
                            v-model="draft.role_title"
                            name="role_title"
                            maxlength="80"
                            placeholder="Photographer"
                        />
                    </FormField>
                    <FormField
                        label="Category"
                        for="c-cat"
                        :error="errors.category"
                    >
                        <NativeSelect
                            id="c-cat"
                            :model-value="draft.category"
                            name="category"
                            :options="
                                categories.map((c) => ({
                                    value: c.value,
                                    label: c.label,
                                }))
                            "
                            @update:model-value="
                                (v) => setCategory(v ?? 'staff')
                            "
                        />
                    </FormField>
                </div>

                <FormField
                    label="Zones"
                    :error="errors.zones"
                    hint="Tap a zone to give or take it. The defaults come from the zone matrix."
                >
                    <div class="grid gap-2 sm:grid-cols-2">
                        <button
                            v-for="z in zones"
                            :key="z.number"
                            type="button"
                            class="flex items-center gap-3 rounded-xl border p-2 text-left text-sm transition active:scale-[0.98]"
                            :class="
                                draft.zones.includes(z.number)
                                    ? 'border-ink bg-ink text-white dark:border-gold'
                                    : 'hover:border-gold/60'
                            "
                            :aria-pressed="draft.zones.includes(z.number)"
                            @click="toggleZone(z.number)"
                        >
                            <span
                                class="grid size-9 shrink-0 place-items-center rounded-lg font-display text-lg font-bold"
                                :class="
                                    draft.zones.includes(z.number)
                                        ? 'bg-gold text-ink'
                                        : 'bg-muted'
                                "
                                >{{ z.number }}</span
                            >
                            <span class="min-w-0 flex-1 truncate">{{
                                z.name
                            }}</span>
                            <Check
                                v-if="draft.zones.includes(z.number)"
                                class="size-4 text-gold"
                            />
                        </button>
                    </div>
                    <input
                        v-for="n in draft.zones"
                        :key="n"
                        type="hidden"
                        name="zones[]"
                        :value="n"
                    />
                </FormField>

                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label="Valid from"
                        for="c-from"
                        :error="errors.valid_from"
                    >
                        <Input
                            id="c-from"
                            v-model="draft.valid_from"
                            type="date"
                            name="valid_from"
                            required
                        />
                    </FormField>
                    <FormField
                        label="Valid to"
                        for="c-to"
                        :error="errors.valid_to"
                    >
                        <Input
                            id="c-to"
                            v-model="draft.valid_to"
                            type="date"
                            name="valid_to"
                            required
                        />
                    </FormField>
                </div>
            </template>
        </FormDialog>

        <FormDialog
            v-model:open="bulkAthletesOpen"
            title="Tags for athletes"
            description="Every athlete entered at this meet who has no live tag gets one, relay runners included. Their school goes on the tag."
            :form="bulk.form(event.id)"
            submit-label="Issue tags"
        >
            <template #default="{ errors }">
                <input type="hidden" name="kind" value="athletes" />
                <FormField
                    label="School"
                    for="b-school"
                    optional
                    hint="Leave on “Every school” to do the whole meet."
                    :error="errors.organisation_id"
                >
                    <NativeSelect
                        id="b-school"
                        name="organisation_id"
                        placeholder="Every school"
                        :options="
                            schools.map((s) => ({
                                value: String(s.id),
                                label: s.name,
                            }))
                        "
                    />
                </FormField>
            </template>
        </FormDialog>

        <FormDialog
            v-model:open="bulkStaffOpen"
            title="Tags for staff"
            description="Every active staff account with no live tag gets one. Referees, judges and stewards are technical officials; team managers are team officials, only for schools with athletes entered; the rest are staff."
            :form="bulk.form(event.id)"
            submit-label="Issue tags"
        >
            <input type="hidden" name="kind" value="staff" />
            <div
                class="flex items-start gap-3 rounded-lg border bg-muted/40 p-3 text-sm"
            >
                <UserPlus class="mt-0.5 size-4 shrink-0" />
                <span
                    >Media, VIP, vendor and spectator tags are issued one by one
                    with “Issue tag”.</span
                >
            </div>
        </FormDialog>

        <FormDialog
            v-model:open="revokeOpen"
            :title="`Revoke ${revoking?.name ?? 'tag'}?`"
            description="Gates refuse this tag from now on. Issue a new one if it was lost; the new tag has a different code."
            :form="revoke.form([event.id, revoking?.id ?? 0])"
            :form-key="revoking?.id"
            submit-label="Revoke tag"
        >
            <template #default="{ errors }">
                <FormField
                    label="Reason"
                    for="r-reason"
                    optional
                    :error="errors.reason || errors.status"
                >
                    <Input
                        id="r-reason"
                        name="reason"
                        maxlength="160"
                        placeholder="Lost at the warm-up track"
                    />
                </FormField>
            </template>
        </FormDialog>

        <ConfirmDialog
            v-model:open="restoreOpen"
            :title="`Make ${restoring?.name ?? 'this tag'} live again?`"
            description="Gates accept it again. Not possible if a replacement was issued since."
            confirm-label="Make live"
            :action="restoring ? restore([event.id, restoring.id]) : null"
        />

        <ConfirmDialog
            v-model:open="removeOpen"
            :title="`Delete the tag for ${removing?.name ?? 'this person'}?`"
            description="It was never printed, so nothing is lost."
            confirm-label="Delete"
            :action="removing ? destroy([event.id, removing.id]) : null"
        />

        <!-- Zone matrix -->
        <Dialog v-model:open="matrixOpen">
            <DialogContent
                class="flex max-h-[92dvh] flex-col gap-0 overflow-hidden p-0 sm:max-w-5xl"
            >
                <div
                    class="h-1 w-full shrink-0 bg-gradient-to-r from-gold via-gold/60 to-transparent"
                    aria-hidden="true"
                />
                <div class="px-6 pt-5 pb-2">
                    <DialogTitle
                        class="font-display text-2xl font-bold tracking-wide uppercase"
                        >Zone matrix</DialogTitle
                    >
                    <DialogDescription class="mt-1">
                        Which categories get each zone by default. Tags already
                        issued keep their zones; a zone you remove is taken off
                        every tag.
                    </DialogDescription>
                </div>
                <div class="min-h-0 flex-1 overflow-auto px-6 py-4">
                    <table
                        class="w-full min-w-[720px] border-separate border-spacing-y-1.5 text-sm"
                    >
                        <thead>
                            <tr>
                                <th
                                    class="w-12 text-left font-medium text-muted-foreground"
                                >
                                    Zone
                                </th>
                                <th
                                    class="text-left font-medium text-muted-foreground"
                                >
                                    Name
                                </th>
                                <th
                                    v-for="c in categories"
                                    :key="c.value"
                                    class="w-14 px-1"
                                    :title="c.label"
                                >
                                    <span
                                        class="mx-auto grid size-7 place-items-center rounded-lg font-display font-bold"
                                        :style="{
                                            background: c.colour,
                                            color: c.ink,
                                        }"
                                        >{{ c.letter }}</span
                                    >
                                </th>
                                <th class="w-10" />
                            </tr>
                        </thead>
                        <TransitionGroup
                            tag="tbody"
                            enter-active-class="transition duration-200"
                            enter-from-class="opacity-0 -translate-y-1"
                        >
                            <tr v-for="z in matrix" :key="z.number">
                                <td>
                                    <span
                                        class="grid size-9 place-items-center rounded-lg bg-ink font-display text-lg font-bold text-gold"
                                        >{{ z.number }}</span
                                    >
                                </td>
                                <td class="pr-2">
                                    <Input
                                        v-model="z.name"
                                        maxlength="60"
                                        :aria-label="`Zone ${z.number} name`"
                                        placeholder="Zone name"
                                    />
                                </td>
                                <td
                                    v-for="c in categories"
                                    :key="c.value"
                                    class="px-1 text-center"
                                >
                                    <button
                                        type="button"
                                        class="mx-auto grid size-9 place-items-center rounded-lg border transition active:scale-90"
                                        :style="
                                            z.categories.includes(c.value)
                                                ? {
                                                      background: c.colour,
                                                      color: c.ink,
                                                      borderColor: c.colour,
                                                  }
                                                : {}
                                        "
                                        :class="
                                            z.categories.includes(c.value)
                                                ? ''
                                                : 'border-dashed hover:border-gold/60'
                                        "
                                        :aria-pressed="
                                            z.categories.includes(c.value)
                                        "
                                        :aria-label="`${c.label} in zone ${z.number}`"
                                        @click="flip(z, c.value)"
                                    >
                                        <Check
                                            v-if="
                                                z.categories.includes(c.value)
                                            "
                                            class="size-4"
                                        />
                                    </button>
                                </td>
                                <td>
                                    <Button
                                        size="icon"
                                        variant="ghost"
                                        :aria-label="`Remove zone ${z.number}`"
                                        :disabled="matrix.length <= 1"
                                        @click="dropZone(z)"
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </td>
                            </tr>
                        </TransitionGroup>
                    </table>
                    <Button
                        class="mt-2"
                        size="sm"
                        variant="outline"
                        :disabled="freeNumber === null"
                        @click="addZone"
                    >
                        <Plus class="size-4" /> Add zone
                    </Button>
                    <p
                        v-if="matrixError"
                        class="mt-3 text-sm text-destructive"
                        role="alert"
                    >
                        {{ matrixError }}
                    </p>
                </div>
                <div
                    class="flex shrink-0 flex-col-reverse gap-2 border-t bg-muted/40 px-6 py-4 sm:flex-row sm:justify-end"
                >
                    <Button
                        type="button"
                        variant="ghost"
                        @click="matrixOpen = false"
                        >Cancel</Button
                    >
                    <Button :disabled="matrixBusy" @click="submitMatrix">
                        <Spinner v-if="matrixBusy" /> Save zones
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
