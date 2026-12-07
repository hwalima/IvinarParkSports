<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ChevronLeft,
    Lock,
    LockOpen,
    Send,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import AssignmentBanner from '@/components/judge/AssignmentBanner.vue';
import HorizontalPad from '@/components/judge/HorizontalPad.vue';
import PadConfirm from '@/components/judge/PadConfirm.vue';
import SyncBadge from '@/components/judge/SyncBadge.vue';
import VerticalPad from '@/components/judge/VerticalPad.vue';
import { Toaster } from '@/components/ui/sonner';
import type { PadAssignment } from '@/lib/judge/device';
import { useDevice } from '@/lib/judge/device';
import type { Snapshot } from '@/lib/judge/pad';
import { metres, usePad } from '@/lib/judge/pad';
import { finish, index as judgeIndex, reopen } from '@/routes/judge';
import { login } from '@/routes';

const props = defineProps<{
    snapshot: Snapshot;
    suggested_height: number | null;
    assignment?: PadAssignment | null;
    can: { confirm: boolean; manage: boolean };
}>();

const pad = usePad(props.snapshot);
useDevice('judge');

// After finish or reopen the page props carry a fresh snapshot.
watch(
    () => props.snapshot,
    (next) => {
        pad.snap.value = next;
    },
);

const unit = computed(() => pad.snap.value.unit);
const closed = computed(() => !unit.value.accepts_results);
// One recorder per flight (blueprint 05 §11): others on this flight watch.
const watchOnly = computed(
    () => !!props.assignment?.assigned && !props.assignment.writer,
);
const readOnly = computed(() => closed.value || watchOnly.value);
const flightLabel = computed(() =>
    unit.value.flights > 1
        ? `Flight ${String.fromCharCode(64 + unit.value.number)}`
        : 'Final',
);
const unsent = computed(() => pad.pending.value.length);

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
    confirmFinish.value = true;
}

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

function describe(item: (typeof pad.problems.value)[number]): string {
    if (item.type === 'heights') {
        return `Bar heights ${item.heights.map((h) => metres(h)).join(', ')}`;
    }
    if (item.type !== 'attempt') {
        return 'A change';
    }
    const who = pad.athletes.value.get(item.athlete);
    const where = item.height
        ? `${metres(item.height)} m, attempt ${item.attempt_no}`
        : `round ${item.round}`;
    const what =
        item.result === 'mark'
            ? `${item.mark} m`
            : item.result === 'void'
              ? 'remove'
              : item.result;

    return `${who?.bib ?? ''} ${who?.name ?? 'Athlete'} · ${where} · ${what}`;
}
</script>

<template>
    <Head :title="`Judge · ${unit.title}`" />
    <Toaster position="top-center" theme="dark" rich-colors />

    <div
        class="dark min-h-dvh bg-ink text-white selection:bg-gold selection:text-ink"
    >
        <header
            class="sticky top-0 z-20 border-b border-white/10 bg-ink/90 backdrop-blur"
        >
            <div class="mx-auto flex max-w-7xl items-center gap-3 px-4 py-2.5">
                <Link
                    :href="judgeIndex()"
                    class="grid size-11 shrink-0 place-items-center rounded-full border border-white/15 transition hover:bg-white/10"
                    aria-label="All flights"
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
                        <span class="text-gold">{{ flightLabel }}</span>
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
                <button
                    v-if="unit.status === 'in_progress' && !watchOnly"
                    type="button"
                    :disabled="busy"
                    class="hidden h-10 items-center gap-2 rounded-full bg-white px-4 text-sm font-bold text-ink transition hover:bg-gold active:scale-95 sm:inline-flex"
                    @click="askFinish"
                >
                    <Send class="size-4" /> Finish flight
                </button>
            </div>
        </header>

        <main class="mx-auto flex max-w-7xl flex-col gap-4 px-4 pt-4 pb-6">
            <!-- Changes the server would not take. -->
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
                            version: enter it again if needed.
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
                v-if="closed"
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
                                ? 'The flight is with the referee. Only a referee can reopen it.'
                                : 'Results can no longer be changed here.'
                        }}
                    </div>
                </div>
                <button
                    v-if="unit.status === 'provisional' && can.confirm"
                    type="button"
                    :disabled="busy"
                    class="inline-flex h-12 items-center gap-2 rounded-2xl border border-white/20 px-4 font-semibold transition hover:bg-white/10 active:scale-95"
                    @click="confirmReopen = true"
                >
                    <LockOpen class="size-4" /> Reopen for judges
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
                Nobody is in this flight yet.
            </div>
            <component
                :is="pad.vertical.value ? VerticalPad : HorizontalPad"
                v-else
                :pad="pad"
                :read-only="readOnly"
            />

            <button
                v-if="unit.status === 'in_progress' && !watchOnly"
                type="button"
                :disabled="busy"
                class="flex h-14 items-center justify-center gap-2 rounded-2xl bg-white font-bold text-ink transition hover:bg-gold active:scale-95 sm:hidden"
                @click="askFinish"
            >
                <Send class="size-5" /> Finish flight
            </button>
        </main>

        <PadConfirm
            v-model:open="confirmFinish"
            title="Finish this flight?"
            description="Results go to the referee as provisional. Judges can no longer change them unless the referee reopens the flight."
            confirm-label="Finish"
            :danger="false"
            @confirm="transition(finish)"
        />
        <PadConfirm
            v-model:open="confirmReopen"
            title="Reopen this flight?"
            description="Judges can change results again. The flight goes back to in progress."
            confirm-label="Reopen"
            @confirm="transition(reopen)"
        />
    </div>
</template>
