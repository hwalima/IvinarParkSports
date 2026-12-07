<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    BadgeAlert,
    Check,
    ChevronLeft,
    DoorClosed,
    DoorOpen,
    LoaderCircle,
    NotebookPen,
    RotateCcw,
    Search,
    X,
} from '@lucide/vue';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    shallowRef,
    watch,
} from 'vue';
import { toast } from 'vue-sonner';
import AssignmentBanner from '@/components/judge/AssignmentBanner.vue';
import PadConfirm from '@/components/judge/PadConfirm.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Toaster } from '@/components/ui/sonner';
import type { PadAssignment } from '@/lib/judge/device';
import { useDevice } from '@/lib/judge/device';
import {
    check,
    close,
    index as callRoomIndex,
    open,
    reopen,
    snapshot as snapshotRoute,
} from '@/routes/callroom';

type Athlete = {
    id: number;
    lane: number | null;
    position: number;
    bib: number | null;
    name: string;
    school: string;
    withdrawn: boolean;
    checked_in: boolean;
    checked_at: string | null;
    checked_by: string | null;
    bib_ok: boolean;
    notes: string | null;
    dns: boolean;
};

type Snapshot = {
    unit: {
        id: number;
        label: string;
        units: number;
        title: string;
        code: string;
        track: boolean;
        event: { id: number; name: string };
        scheduled_at: string | null;
        status: string;
        status_label: string;
        seq: number;
    };
    athletes: Athlete[];
};

const props = defineProps<{
    snapshot: Snapshot;
    assignment?: PadAssignment | null;
}>();

useDevice('call_room');

// One steward writes per heat or flight when the referee assigns one
// (blueprint 05 §11); anyone else on this page only watches.
const watchOnly = computed(
    () => !!props.assignment?.assigned && !props.assignment.writer,
);

const snap = shallowRef<Snapshot>(props.snapshot);
watch(
    () => props.snapshot,
    (next) => (snap.value = next),
);

const unit = computed(() => snap.value.unit);
const isOpen = computed(() => unit.value.status === 'call_room_open');
const what = computed(() => (unit.value.track ? 'heat' : 'flight'));

/** Athletes who can still be checked in (withdrawn ones are greyed out). */
const field = computed(() => snap.value.athletes.filter((a) => !a.withdrawn));
const checkedIn = computed(() => field.value.filter((a) => a.checked_in));
const missing = computed(() =>
    field.value.filter((a) => !a.checked_in && !a.dns),
);
const progress = computed(() =>
    field.value.length === 0
        ? 0
        : Math.round((checkedIn.value.length / field.value.length) * 100),
);

const search = ref('');
const shown = computed(() => {
    const term = search.value.trim().toLowerCase();
    if (term === '') {
        return snap.value.athletes;
    }

    return snap.value.athletes.filter(
        (a) =>
            String(a.bib ?? '') === term ||
            `${a.name} ${a.school}`.toLowerCase().includes(term),
    );
});

// ---- Keeping in step with other stewards (blueprint 04 §5) -------------

let poll: ReturnType<typeof setInterval> | null = null;

async function refresh(): Promise<void> {
    if (document.hidden || busy.value || pending.value.size > 0) {
        return;
    }
    try {
        const response = await fetch(
            snapshotRoute.url(unit.value.id, {
                query: { seq: unit.value.seq },
            }),
            {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            },
        );
        if (!response.ok) {
            return;
        }
        const body = (await response.json()) as {
            changed: boolean;
            snapshot?: Snapshot;
        };
        if (body.changed && body.snapshot) {
            snap.value = body.snapshot;
        }
    } catch {
        // Offline for a moment: the next poll catches up.
    }
}

onMounted(() => {
    poll = setInterval(refresh, 5000);
    document.addEventListener('visibilitychange', refresh);
});
onBeforeUnmount(() => {
    if (poll) {
        clearInterval(poll);
    }
    document.removeEventListener('visibilitychange', refresh);
});

// ---- Writes ------------------------------------------------------------

const busy = ref(false);
const pending = ref(new Set<number>());

function fail(errors: Record<string, string>): void {
    toast.error(Object.values(errors)[0] ?? 'That did not work.');
}

function send(
    athlete: Athlete,
    data: { checked_in: boolean; bib_ok?: boolean; notes?: string | null },
): void {
    pending.value = new Set(pending.value).add(athlete.id);
    // async: quick taps down the list must not cancel each other.
    router.put(check.url([unit.value.id, athlete.id]), data, {
        async: true,
        preserveScroll: true,
        preserveState: true,
        only: ['snapshot'],
        onError: fail,
        onFinish: () => {
            const next = new Set(pending.value);
            next.delete(athlete.id);
            pending.value = next;
        },
    });
}

const undoing = ref<Athlete | null>(null);
const confirmUndo = ref(false);

function tap(athlete: Athlete): void {
    if (
        !isOpen.value ||
        watchOnly.value ||
        athlete.withdrawn ||
        pending.value.has(athlete.id)
    ) {
        return;
    }
    if (athlete.checked_in) {
        undoing.value = athlete;
        confirmUndo.value = true;

        return;
    }
    send(athlete, { checked_in: true });
    search.value = '';
}

function transition(route: typeof open | typeof close | typeof reopen): void {
    router.post(
        route.url(unit.value.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onError: fail,
            onFinish: () => (busy.value = false),
        },
    );
}

const confirmClose = ref(false);
const confirmReopen = ref(false);

/** Frozen when the dialog opens, so it does not change while it fades out. */
const absentees = ref<Athlete[]>([]);

function askClose(): void {
    absentees.value = missing.value;
    confirmClose.value = true;
}

// ---- Bib and notes -----------------------------------------------------

const editing = ref<Athlete | null>(null);
const editOpen = ref(false);
const editBibOk = ref(true);
const editNotes = ref('');

function edit(athlete: Athlete): void {
    editing.value = athlete;
    editBibOk.value = athlete.bib_ok;
    editNotes.value = athlete.notes ?? '';
    editOpen.value = true;
}

function saveEdit(): void {
    if (editing.value) {
        send(editing.value, {
            checked_in: true,
            bib_ok: editBibOk.value,
            notes: editNotes.value.trim() || null,
        });
    }
    editOpen.value = false;
}

/** The server keeps UTC; show the device's local time. */
function clock(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleTimeString('en-GB', {
              hour: '2-digit',
              minute: '2-digit',
          })
        : '';
}

function place(athlete: Athlete): string {
    return unit.value.track && athlete.lane !== null
        ? `L${athlete.lane}`
        : String(athlete.position);
}
</script>

<template>
    <Head :title="`Call room · ${unit.title}`" />
    <Toaster position="top-center" theme="dark" rich-colors />

    <div
        class="dark min-h-dvh bg-ink pb-32 text-white selection:bg-gold selection:text-ink"
    >
        <header
            class="sticky top-0 z-20 border-b border-white/10 bg-ink/90 backdrop-blur"
        >
            <div class="mx-auto flex max-w-3xl items-center gap-3 px-4 py-2.5">
                <Link
                    :href="callRoomIndex()"
                    class="grid size-11 shrink-0 place-items-center rounded-full border border-white/15 transition hover:bg-white/10"
                    aria-label="All heats and flights"
                >
                    <ChevronLeft class="size-5" />
                </Link>
                <div class="min-w-0 flex-1">
                    <div
                        class="truncate font-display text-xl leading-tight font-bold tracking-wide uppercase md:text-2xl"
                    >
                        {{ unit.title }}
                    </div>
                    <div class="flex items-center gap-2 text-xs text-white/50">
                        <span class="text-gold"
                            >{{ unit.label
                            }}<template v-if="unit.units > 1">
                                of {{ unit.units }}</template
                            ></span
                        >
                        <span>·</span>
                        <span class="truncate">{{ unit.event.name }}</span>
                    </div>
                </div>
                <span
                    class="shrink-0 rounded-full px-3 py-1 text-xs font-bold tracking-wide uppercase transition-colors duration-500"
                    :class="
                        isOpen
                            ? 'bg-gold text-ink'
                            : 'border border-white/20 text-white/70'
                    "
                >
                    {{ unit.status_label }}
                </span>
            </div>
            <div class="h-1 bg-white/10">
                <div
                    class="h-full bg-gold transition-[width] duration-700 ease-out"
                    :style="{ width: `${progress}%` }"
                />
            </div>
        </header>

        <main class="mx-auto flex max-w-3xl flex-col gap-4 px-4 pt-4">
            <AssignmentBanner :assignment="assignment" />

            <div class="grid grid-cols-3 gap-3">
                <div
                    class="animate-rise rounded-2xl border border-white/10 bg-ink-800 p-3 text-center"
                >
                    <div
                        class="font-display text-4xl font-bold text-gold tabular-nums"
                    >
                        {{ checkedIn.length }}
                    </div>
                    <div class="text-xs text-white/50 uppercase">
                        Checked in
                    </div>
                </div>
                <div
                    class="animate-rise rounded-2xl border border-white/10 bg-ink-800 p-3 text-center [--i:1]"
                >
                    <div class="font-display text-4xl font-bold tabular-nums">
                        {{ missing.length }}
                    </div>
                    <div class="text-xs text-white/50 uppercase">
                        Not here yet
                    </div>
                </div>
                <div
                    class="animate-rise rounded-2xl border border-white/10 bg-ink-800 p-3 text-center [--i:2]"
                >
                    <div
                        class="font-display text-4xl font-bold text-white/60 tabular-nums"
                    >
                        {{ field.length }}
                    </div>
                    <div class="text-xs text-white/50 uppercase">Starting</div>
                </div>
            </div>

            <label
                class="flex h-14 animate-rise items-center gap-3 rounded-2xl border border-white/10 bg-ink-800 px-4 transition [--i:3] focus-within:border-gold"
            >
                <Search class="size-5 shrink-0 text-white/40" />
                <input
                    v-model="search"
                    type="search"
                    inputmode="search"
                    placeholder="Bib number or name"
                    class="h-full min-w-0 flex-1 bg-transparent text-lg outline-none placeholder:text-white/30"
                    aria-label="Find an athlete by bib or name"
                />
                <button
                    v-if="search"
                    type="button"
                    class="grid size-9 place-items-center rounded-full text-white/50 hover:bg-white/10"
                    aria-label="Clear search"
                    @click="search = ''"
                >
                    <X class="size-4" />
                </button>
            </label>

            <p
                v-if="unit.status === 'scheduled'"
                class="animate-rise rounded-2xl border border-gold/30 bg-gold/10 p-4 text-sm text-white/80 [--i:4]"
            >
                Open the call room to start checking athletes in for this
                {{ what }}.
            </p>
            <p
                v-else-if="!isOpen"
                class="animate-rise rounded-2xl border border-white/10 bg-white/5 p-4 text-sm text-white/70 [--i:4]"
            >
                The call room is {{ unit.status_label.toLowerCase() }}.
                Check-ins are locked.
            </p>

            <TransitionGroup
                tag="ul"
                class="relative flex flex-col gap-2"
                move-class="transition duration-300"
                enter-from-class="opacity-0 -translate-y-2"
                enter-active-class="transition duration-300"
                leave-active-class="hidden"
            >
                <li v-for="athlete in shown" :key="athlete.id">
                    <div
                        class="flex items-stretch overflow-hidden rounded-2xl border transition-colors duration-300"
                        :class="
                            athlete.withdrawn
                                ? 'border-white/5 bg-white/[0.02] opacity-40'
                                : athlete.checked_in
                                  ? 'border-ok/40 bg-ok/10'
                                  : athlete.dns
                                    ? 'border-bad/40 bg-bad/10'
                                    : 'border-white/10 bg-ink-800'
                        "
                    >
                        <button
                            type="button"
                            class="flex min-h-16 min-w-0 flex-1 items-center gap-3 p-3 text-left transition active:scale-[0.98] disabled:cursor-default disabled:active:scale-100"
                            :disabled="
                                !isOpen || watchOnly || athlete.withdrawn
                            "
                            :aria-pressed="athlete.checked_in"
                            :aria-label="`${athlete.name}, ${athlete.checked_in ? 'checked in. Tap to undo' : 'tap to check in'}`"
                            @click="tap(athlete)"
                        >
                            <span
                                class="grid size-11 shrink-0 place-items-center rounded-xl font-display text-lg font-bold tabular-nums"
                                :class="
                                    athlete.checked_in
                                        ? 'bg-ok text-white'
                                        : 'bg-white/10 text-white/70'
                                "
                            >
                                <LoaderCircle
                                    v-if="pending.has(athlete.id)"
                                    class="size-5 animate-spin"
                                />
                                <Check
                                    v-else-if="athlete.checked_in"
                                    class="size-6 animate-in duration-300 zoom-in-50"
                                />
                                <template v-else>{{ place(athlete) }}</template>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span
                                    class="flex items-center gap-2 font-semibold"
                                >
                                    <span
                                        v-if="athlete.bib"
                                        class="rounded-md bg-white px-1.5 font-mono text-sm text-ink tabular-nums"
                                        >{{ athlete.bib }}</span
                                    >
                                    <span class="truncate text-lg">{{
                                        athlete.name
                                    }}</span>
                                </span>
                                <span
                                    class="flex flex-wrap items-center gap-x-2 text-sm text-white/50"
                                >
                                    <span class="truncate">{{
                                        athlete.school
                                    }}</span>
                                    <template v-if="athlete.checked_in">
                                        <span>·</span>
                                        <span class="text-ok"
                                            >In at
                                            {{
                                                clock(athlete.checked_at)
                                            }}</span
                                        >
                                    </template>
                                    <span
                                        v-if="!athlete.bib_ok"
                                        class="flex items-center gap-1 font-semibold text-gold"
                                        ><BadgeAlert class="size-3.5" />Bib
                                        problem</span
                                    >
                                </span>
                                <span
                                    v-if="athlete.notes"
                                    class="mt-0.5 block truncate text-xs text-white/60 italic"
                                    >{{ athlete.notes }}</span
                                >
                            </span>
                            <span
                                v-if="athlete.withdrawn"
                                class="shrink-0 text-xs font-bold text-white/60 uppercase"
                                >Withdrawn</span
                            >
                            <span
                                v-else-if="athlete.dns && !athlete.checked_in"
                                class="shrink-0 rounded-full bg-bad px-2.5 py-0.5 text-xs font-bold text-white"
                                >DNS</span
                            >
                        </button>
                        <button
                            v-if="isOpen && !watchOnly && athlete.checked_in"
                            type="button"
                            class="grid w-14 shrink-0 animate-in place-items-center border-l border-white/10 text-white/60 transition duration-300 fade-in hover:bg-white/10 hover:text-white"
                            :aria-label="`Bib and notes for ${athlete.name}`"
                            @click="edit(athlete)"
                        >
                            <NotebookPen class="size-5" />
                        </button>
                    </div>
                </li>
            </TransitionGroup>

            <p
                v-if="shown.length === 0"
                class="py-10 text-center text-white/50"
            >
                No athlete matches “{{ search }}”.
            </p>
        </main>

        <footer
            v-if="!watchOnly"
            class="fixed inset-x-0 bottom-0 z-20 border-t border-white/10 bg-ink/95 backdrop-blur"
        >
            <div
                class="mx-auto flex max-w-3xl gap-3 px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]"
            >
                <button
                    v-if="unit.status === 'scheduled'"
                    type="button"
                    class="flex h-16 flex-1 items-center justify-center gap-2 rounded-2xl bg-gold text-lg font-bold text-ink transition hover:brightness-110 active:scale-95 disabled:opacity-50"
                    :disabled="busy"
                    @click="transition(open)"
                >
                    <DoorOpen class="size-6" /> Open the call room
                </button>
                <button
                    v-else-if="isOpen"
                    type="button"
                    class="flex h-16 flex-1 items-center justify-center gap-2 rounded-2xl bg-gold text-lg font-bold text-ink transition hover:brightness-110 active:scale-95 disabled:opacity-50"
                    :disabled="busy || pending.size > 0"
                    @click="askClose"
                >
                    <DoorClosed class="size-6" /> Close the call room
                </button>
                <button
                    v-else-if="unit.status === 'call_room_closed'"
                    type="button"
                    class="flex h-16 flex-1 items-center justify-center gap-2 rounded-2xl border border-white/20 text-lg font-semibold transition hover:bg-white/10 active:scale-95 disabled:opacity-50"
                    :disabled="busy"
                    @click="confirmReopen = true"
                >
                    <RotateCcw class="size-5" /> Reopen for a latecomer
                </button>
                <Link
                    v-else
                    :href="callRoomIndex()"
                    class="flex h-16 flex-1 items-center justify-center gap-2 rounded-2xl border border-white/20 text-lg font-semibold transition hover:bg-white/10 active:scale-95"
                >
                    <ChevronLeft class="size-5" /> Back to the list
                </Link>
            </div>
        </footer>

        <PadConfirm
            v-model:open="confirmClose"
            title="Close the call room?"
            :description="
                absentees.length === 0
                    ? `Everyone is checked in. The ${what} can start.`
                    : `${absentees.length} ${absentees.length === 1 ? 'athlete is' : 'athletes are'} not checked in and will be marked DNS.`
            "
            :confirm-label="
                absentees.length === 0
                    ? 'Close'
                    : `Close and mark ${absentees.length} DNS`
            "
            :danger="absentees.length > 0"
            @confirm="transition(close)"
        >
            <ul
                v-if="absentees.length > 0"
                class="max-h-56 overflow-y-auto rounded-xl border border-white/10 bg-ink/60 text-sm"
            >
                <li
                    v-for="athlete in absentees"
                    :key="athlete.id"
                    class="flex items-center gap-2 border-b border-white/5 px-3 py-2 last:border-0"
                >
                    <span
                        v-if="athlete.bib"
                        class="rounded bg-white px-1 font-mono text-xs text-ink"
                        >{{ athlete.bib }}</span
                    >
                    <span class="truncate">{{ athlete.name }}</span>
                    <span class="ml-auto truncate text-white/40">{{
                        athlete.school
                    }}</span>
                </li>
            </ul>
        </PadConfirm>

        <PadConfirm
            v-model:open="confirmReopen"
            title="Reopen the call room?"
            description="The DNS marks the call room wrote are taken back. Check the latecomer in, then close it again."
            confirm-label="Reopen"
            :danger="false"
            @confirm="transition(reopen)"
        />

        <PadConfirm
            v-model:open="confirmUndo"
            :title="`Undo ${undoing?.name ?? 'this'} check-in?`"
            description="They will count as not here until checked in again."
            confirm-label="Undo check-in"
            @confirm="undoing && send(undoing, { checked_in: false })"
        />

        <Dialog v-model:open="editOpen">
            <DialogContent
                class="dark border-white/10 bg-ink-800 text-white sm:max-w-md"
            >
                <DialogTitle
                    class="font-display text-2xl font-bold tracking-wide uppercase"
                    >{{ editing?.name }}</DialogTitle
                >
                <DialogDescription class="text-white/60"
                    >Bib check and a note for the referees.</DialogDescription
                >
                <div class="grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        class="flex h-14 items-center justify-center gap-2 rounded-2xl border font-semibold transition active:scale-95"
                        :class="
                            editBibOk
                                ? 'border-ok bg-ok/15 text-white'
                                : 'border-white/15 text-white/60'
                        "
                        :aria-pressed="editBibOk"
                        @click="editBibOk = true"
                    >
                        <Check class="size-5" /> Bib correct
                    </button>
                    <button
                        type="button"
                        class="flex h-14 items-center justify-center gap-2 rounded-2xl border font-semibold transition active:scale-95"
                        :class="
                            !editBibOk
                                ? 'border-gold bg-gold/15 text-white'
                                : 'border-white/15 text-white/60'
                        "
                        :aria-pressed="!editBibOk"
                        @click="editBibOk = false"
                    >
                        <BadgeAlert class="size-5" /> Bib problem
                    </button>
                </div>
                <textarea
                    v-model="editNotes"
                    maxlength="160"
                    rows="3"
                    placeholder="e.g. spikes too long, replacement bib issued"
                    class="w-full resize-none rounded-2xl border border-white/10 bg-ink p-3 outline-none placeholder:text-white/30 focus:border-gold"
                    aria-label="Note"
                />
                <div class="text-right text-xs text-white/40 tabular-nums">
                    {{ editNotes.length }}/160
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <button
                        type="button"
                        class="h-14 rounded-2xl border border-white/15 font-semibold text-white/80 transition hover:bg-white/10 active:scale-95"
                        @click="editOpen = false"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="h-14 rounded-2xl bg-gold font-bold text-ink transition hover:brightness-110 active:scale-95"
                        @click="saveEdit"
                    >
                        Save
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
