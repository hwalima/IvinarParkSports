<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ChevronLeft,
    ClipboardCheck,
    Flag,
    Lock,
    LockOpen,
    Send,
    Timer,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import AssignmentBanner from '@/components/judge/AssignmentBanner.vue';
import PadConfirm from '@/components/judge/PadConfirm.vue';
import SyncBadge from '@/components/judge/SyncBadge.vue';
import StarterPad from '@/components/track/StarterPad.vue';
import TimekeeperPad from '@/components/track/TimekeeperPad.vue';
import TimingDesk from '@/components/track/TimingDesk.vue';
import { Toaster } from '@/components/ui/sonner';
import type { PadAssignment } from '@/lib/judge/device';
import { useDevice } from '@/lib/judge/device';
import type { OutboxItem } from '@/lib/judge/outbox';
import { formatTime } from '@/lib/judge/timing';
import type { TrackSnapshot } from '@/lib/judge/track';
import { useTrack } from '@/lib/judge/track';
import { login } from '@/routes';
import {
    finish,
    index as trackIndex,
    pad as padRoute,
    reopen,
} from '@/routes/track';

type Role = 'starter' | 'timekeeper' | 'desk';

const props = defineProps<{
    role: Role;
    snapshot: TrackSnapshot;
    assignment?: PadAssignment | null;
    can: {
        starter: boolean;
        timekeeper: boolean;
        desk: boolean;
        finish: boolean;
        reopen: boolean;
    };
}>();

const pad = useTrack(props.snapshot);
useDevice(props.role);

watch(
    () => props.snapshot,
    (next) => {
        pad.snap.value = next;
    },
);

const unit = computed(() => pad.snap.value.unit);
const readOnly = computed(() => !unit.value.accepts_results);
// One writer per heat (blueprint 05 §11): others on this role only watch.
const watchOnly = computed(
    () => !!props.assignment?.assigned && !props.assignment.writer,
);
const fixedSlot = computed(() =>
    props.assignment?.writer && props.assignment.target_no
        ? {
              target: props.assignment.target_no,
              watch: props.assignment.watch_no ?? 1,
          }
        : null,
);
const unsent = computed(() => pad.pending.value.length);

const roles = computed(() =>
    (
        [
            { value: 'starter', label: 'Starter', icon: Flag },
            { value: 'timekeeper', label: 'Timekeeper', icon: Timer },
            { value: 'desk', label: 'Desk', icon: ClipboardCheck },
        ] as const
    ).filter((r) => props.can[r.value]),
);

const confirmFinish = ref(false);
const confirmReopen = ref(false);
const busy = ref(false);

function askFinish(): void {
    if (unsent.value > 0) {
        toast.warning(
            `${unsent.value} ${unsent.value === 1 ? 'change is' : 'changes are'} still on this device. Wait until they are sent.`,
        );
        pad.retry();

        return;
    }
    if (!pad.start.value) {
        toast.warning('The race has no START yet.');

        return;
    }
    confirmFinish.value = true;
}

const missing = computed(
    () =>
        pad.results.value.filter((r) => r.status === 'ok' && r.time === null)
            .length,
);

function transition(route: typeof finish | typeof reopen): void {
    router.post(
        route.url(unit.value.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onError: (errors) =>
                toast.error(Object.values(errors)[0] ?? 'That did not work.'),
            onFinish: () => (busy.value = false),
        },
    );
}

function describe(item: OutboxItem): string {
    const who = (id: number) => pad.athletes.value.get(id)?.name ?? 'Athlete';
    switch (item.type) {
        case 'start':
            return 'START';
        case 'recall':
            return 'Recall';
        case 'stop':
            return `${item.target === 'lane' ? 'Lane' : 'Place'} ${item.target_no}, watch ${item.watch_no}: ${
                item.void
                    ? 'cleared'
                    : item.time
                      ? item.time
                      : item.at && pad.start.value
                        ? formatTime(item.at - pad.start.value.at, 2)
                        : 'stop'
            }`;
        case 'athlete':
            return `${who(item.athlete)}: ${item.status.toUpperCase()}`;
        case 'wind':
            return `Wind ${item.wind || 'cleared'}`;
        case 'finish':
            return 'Finishing order';
        default:
            return 'A change';
    }
}
</script>

<template>
    <Head
        :title="`${role === 'desk' ? 'Timing desk' : role === 'starter' ? 'Starter' : 'Timekeeper'} · ${unit.title}`"
    />
    <Toaster position="top-center" theme="dark" rich-colors />

    <div
        class="dark min-h-dvh bg-ink text-white selection:bg-gold selection:text-ink"
    >
        <header
            class="sticky top-0 z-20 border-b border-white/10 bg-ink/90 backdrop-blur"
        >
            <div
                class="mx-auto flex max-w-7xl flex-wrap items-center gap-3 px-4 py-2.5"
            >
                <Link
                    :href="trackIndex()"
                    class="grid size-11 shrink-0 place-items-center rounded-full border border-white/15 transition hover:bg-white/10"
                    aria-label="All heats"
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
                        <span class="text-gold">{{ unit.label }}</span>
                        <span>·</span>
                        <span class="truncate">{{ unit.event.name }}</span>
                    </div>
                </div>
                <SyncBadge
                    :status="pad.status.value"
                    :online="pad.online.value"
                    :unsent="unsent"
                    :last-sync="pad.lastSync.value"
                    @retry="pad.retry()"
                />
                <nav
                    v-if="roles.length > 1"
                    class="order-last flex w-full gap-1 rounded-full bg-white/5 p-1 sm:order-none sm:w-auto"
                >
                    <Link
                        v-for="r in roles"
                        :key="r.value"
                        :href="padRoute([unit.id, r.value])"
                        replace
                        class="flex h-10 flex-1 items-center justify-center gap-1.5 rounded-full px-3 text-sm font-semibold transition"
                        :class="
                            role === r.value
                                ? 'bg-white text-ink'
                                : 'text-white/60 hover:text-white'
                        "
                    >
                        <component :is="r.icon" class="size-4" />
                        {{ r.label }}
                    </Link>
                </nav>
            </div>
        </header>

        <main class="mx-auto flex max-w-7xl flex-col gap-4 px-4 pt-4 pb-6">
            <TransitionGroup
                tag="div"
                class="flex flex-col gap-2 empty:hidden"
                enter-active-class="transition duration-300"
                enter-from-class="opacity-0 -translate-y-2"
                leave-active-class="transition duration-200"
                leave-to-class="opacity-0"
            >
                <div
                    v-for="item in pad.problems.value"
                    :key="item.uuid"
                    class="flex items-start gap-3 rounded-2xl border p-3"
                    :class="
                        item.state === 'conflict'
                            ? 'border-warning/60 bg-warning/10'
                            : 'border-bad/60 bg-bad/10'
                    "
                >
                    <AlertTriangle
                        class="mt-0.5 size-5 shrink-0"
                        :class="
                            item.state === 'conflict'
                                ? 'text-amber-300'
                                : 'text-red-300'
                        "
                    />
                    <div class="min-w-0 flex-1 text-sm">
                        <div class="font-semibold">
                            {{
                                item.state === 'conflict'
                                    ? 'Changed on another device'
                                    : 'Not saved'
                            }}: {{ item.message }}
                        </div>
                        <div class="truncate text-white/60">
                            {{ describe(item) }}. The pad now shows the server’s
                            version.
                        </div>
                    </div>
                    <button
                        type="button"
                        class="grid size-10 shrink-0 place-items-center rounded-full hover:bg-white/10"
                        aria-label="Dismiss"
                        @click="pad.dismiss(item.uuid)"
                    >
                        <X class="size-4" />
                    </button>
                </div>
            </TransitionGroup>

            <div
                v-if="readOnly"
                class="flex flex-wrap items-center gap-3 rounded-2xl border border-info/50 bg-info/10 p-4"
            >
                <Lock class="size-5 text-blue-300" />
                <div class="min-w-0 flex-1">
                    <div class="font-semibold">
                        {{ unit.status_label }}: read only
                    </div>
                    <div class="text-sm text-white/60">
                        {{
                            unit.status === 'provisional'
                                ? 'The heat is with the Track Referee. Only a referee can reopen it.'
                                : unit.status === 'scheduled' ||
                                    unit.status.startsWith('call_room')
                                  ? 'The heat has not started yet.'
                                  : 'Results can no longer be changed here.'
                        }}
                    </div>
                </div>
                <button
                    v-if="unit.status === 'provisional' && can.reopen"
                    type="button"
                    :disabled="busy"
                    class="inline-flex h-12 items-center gap-2 rounded-2xl border border-white/20 px-4 font-semibold transition hover:bg-white/10 active:scale-95"
                    @click="confirmReopen = true"
                >
                    <LockOpen class="size-4" /> Reopen for timekeepers
                </button>
            </div>

            <AssignmentBanner :assignment="assignment" />

            <div
                v-if="pad.status.value === 'signed-out'"
                class="rounded-2xl border border-bad/60 bg-bad/10 p-4 text-sm"
            >
                Your session ended. Your changes are safe on this device.
                <a
                    :href="login().url"
                    target="_blank"
                    class="font-semibold text-gold underline"
                    >Sign in again</a
                >
                in a new tab, then come back: they will send by themselves.
            </div>

            <div
                v-if="pad.snap.value.athletes.length === 0"
                class="rounded-3xl border border-white/10 p-10 text-center text-white/60"
            >
                Nobody is in this heat yet.
            </div>
            <Transition
                v-else
                mode="out-in"
                enter-active-class="transition duration-300"
                enter-from-class="opacity-0 translate-y-2"
                leave-active-class="transition duration-150"
                leave-to-class="opacity-0"
            >
                <StarterPad
                    v-if="role === 'starter'"
                    key="starter"
                    :pad="pad"
                    :read-only="readOnly"
                    :watch-only="watchOnly"
                />
                <TimekeeperPad
                    v-else-if="role === 'timekeeper'"
                    key="timekeeper"
                    :pad="pad"
                    :read-only="readOnly"
                    :watch-only="watchOnly"
                    :watch-message="assignment?.message"
                    :fixed="fixedSlot"
                />
                <TimingDesk
                    v-else
                    key="desk"
                    :pad="pad"
                    :read-only="readOnly || watchOnly"
                />
            </Transition>

            <button
                v-if="
                    role === 'desk' &&
                    can.finish &&
                    !watchOnly &&
                    ['in_progress', 'awaiting_photo_finish'].includes(
                        unit.status,
                    )
                "
                type="button"
                :disabled="busy"
                class="flex h-14 items-center justify-center gap-2 rounded-2xl bg-white font-bold text-ink transition hover:bg-gold active:scale-95 sm:self-end sm:px-8"
                @click="askFinish"
            >
                <Send class="size-5" /> Confirm times
            </button>
        </main>

        <PadConfirm
            v-model:open="confirmFinish"
            title="Confirm these times?"
            :description="
                missing > 0
                    ? `${missing} ${missing === 1 ? 'athlete has' : 'athletes have'} no time yet. The heat goes to the Track Referee as provisional anyway.`
                    : 'The heat goes to the Track Referee as provisional. Timekeepers can no longer change it unless the referee reopens it.'
            "
            confirm-label="Confirm"
            :danger="false"
            @confirm="transition(finish)"
        />
        <PadConfirm
            v-model:open="confirmReopen"
            title="Reopen this heat?"
            description="Timekeepers can change times again. The heat goes back to in progress."
            confirm-label="Reopen"
            @confirm="transition(reopen)"
        />
    </div>
</template>
