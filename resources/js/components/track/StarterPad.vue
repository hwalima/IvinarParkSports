<script setup lang="ts">
import { Ban, CircleSlash, Flag, RotateCcw, Timer, UserX } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import PadConfirm from '@/components/judge/PadConfirm.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { clock } from '@/lib/judge/clock';
import type { TrackAthlete, TrackPad } from '@/lib/judge/track';
import ClockBadge from './ClockBadge.vue';
import LaneRow from './LaneRow.vue';
import RaceClock from './RaceClock.vue';

/**
 * The starter's phone (blueprint 05 §7, 08 §7): START on the gun, RECALL on a
 * false start, and DNS or false-start cards per lane.
 */
const props = defineProps<{
    pad: TrackPad;
    readOnly: boolean;
    /** Someone else is the assigned starter here (blueprint 05 §11). */
    watchOnly?: boolean;
}>();

const locked = computed(() => props.readOnly || !!props.watchOnly);

/** World Athletics rule for a false start. */
const FALSE_START_RULE = 'TR16.8';

const lineUp = computed(() =>
    [...props.pad.snap.value.athletes].sort(
        (a, b) => (a.lane ?? 99) - (b.lane ?? 99) || a.position - b.position,
    ),
);
const starters = computed(
    () =>
        lineUp.value.filter(
            (a) => props.pad.performances.value.get(a.id)?.status !== 'dns',
        ).length,
);
const started = computed(() => props.pad.start.value !== null);

const pressed = ref(false);

async function fire(): Promise<void> {
    if (locked.value || started.value) {
        return;
    }
    // Read the clock first: every millisecond after the tap is error.
    const at = clock.now();
    pressed.value = true;
    navigator.vibrate?.(40);
    await props.pad.startRace(at);
    setTimeout(() => (pressed.value = false), 400);
}

const confirmRecall = ref(false);
const blameOpen = ref(false);

async function recall(): Promise<void> {
    await props.pad.recall();
    navigator.vibrate?.([30, 60, 30]);
    blameOpen.value = true;
}

async function penalise(
    athlete: TrackAthlete,
    kind: 'warning' | 'dq',
): Promise<void> {
    blameOpen.value = false;
    await props.pad.setAthlete(
        athlete.id,
        kind === 'dq'
            ? { status: 'dq', dq_rule: FALSE_START_RULE }
            : { warned: true },
    );
    toast.success(
        kind === 'dq'
            ? `${athlete.name} disqualified (false start).`
            : `${athlete.name} warned (yellow card).`,
    );
}

const chosen = ref<TrackAthlete | null>(null);
const chosenRow = computed(() =>
    chosen.value ? props.pad.performances.value.get(chosen.value.id) : null,
);

async function mark(
    patch: Parameters<TrackPad['setAthlete']>[1],
): Promise<void> {
    if (!chosen.value) {
        return;
    }
    await props.pad.setAthlete(chosen.value.id, patch);
    chosen.value = null;
}
</script>

<template>
    <div class="grid gap-4 lg:grid-cols-[1fr_minmax(0,26rem)]">
        <section
            class="relative flex flex-col items-center gap-5 overflow-hidden rounded-3xl border border-white/10 bg-white/[0.04] p-5 sm:p-8"
        >
            <div class="flex w-full items-center justify-between gap-3">
                <div class="text-xs tracking-[0.2em] text-white/50 uppercase">
                    {{
                        readOnly
                            ? `${pad.snap.value.unit.status_label}: start closed`
                            : watchOnly
                              ? 'Watch only'
                              : started
                                ? 'Race running'
                                : 'On your marks'
                    }}
                </div>
                <ClockBadge />
            </div>

            <RaceClock
                :start="pad.start.value?.at ?? null"
                :stopped="readOnly"
            />

            <div class="text-sm text-white/60">
                {{ starters }} of {{ lineUp.length }} starting
                <template v-if="pad.recalls.value > 0">
                    · {{ pad.recalls.value }}
                    {{ pad.recalls.value === 1 ? 'recall' : 'recalls' }}
                </template>
            </div>

            <Transition
                mode="out-in"
                enter-active-class="transition duration-300"
                enter-from-class="opacity-0 scale-95"
                leave-active-class="transition duration-150"
                leave-to-class="opacity-0 scale-95"
            >
                <button
                    v-if="!started"
                    key="start"
                    type="button"
                    :disabled="locked || starters === 0"
                    class="group relative grid aspect-square w-full max-w-xs touch-none place-items-center rounded-full bg-gold font-display text-5xl font-bold tracking-wider text-ink uppercase shadow-[0_0_80px_-10px] shadow-gold/60 transition select-none active:scale-95 disabled:opacity-40"
                    :class="pressed ? 'scale-95' : ''"
                    @pointerdown.prevent="fire"
                >
                    <span
                        class="absolute inset-0 animate-ping rounded-full bg-gold/30 [animation-duration:2s] group-disabled:hidden"
                    />
                    <span class="relative flex flex-col items-center gap-2">
                        <Flag class="size-10" />
                        Start
                    </span>
                </button>
                <button
                    v-else
                    key="recall"
                    type="button"
                    :disabled="locked"
                    class="flex h-20 w-full max-w-xs items-center justify-center gap-3 rounded-3xl bg-bad font-display text-3xl font-bold tracking-wider text-white uppercase transition active:scale-95 disabled:opacity-40"
                    @click="confirmRecall = true"
                >
                    <RotateCcw class="size-7" /> Recall
                </button>
            </Transition>

            <p class="max-w-sm text-center text-xs text-white/40">
                Press START at the flash of the gun. The time is taken from
                ARENA's clock, so every timekeeper's watch starts together.
            </p>
        </section>

        <section class="flex flex-col gap-2">
            <h2 class="px-1 text-xs tracking-[0.2em] text-white/50 uppercase">
                Line-up · tap to mark
            </h2>
            <LaneRow
                v-for="athlete in lineUp"
                :key="athlete.id"
                :athlete="athlete"
                :row="pad.performances.value.get(athlete.id)"
                :disabled="locked"
                @select="chosen = athlete"
            />
        </section>

        <PadConfirm
            v-model:open="confirmRecall"
            title="Recall the race?"
            description="The start no longer counts. Every watch is cleared for the restart."
            confirm-label="Recall"
            @confirm="recall"
        />

        <!-- Who false-started? -->
        <Dialog v-model:open="blameOpen">
            <DialogContent
                class="dark max-h-[90dvh] overflow-y-auto border-white/10 bg-ink-800 text-white sm:max-w-lg"
            >
                <DialogTitle
                    class="font-display text-2xl font-bold tracking-wide uppercase"
                    >Who false-started?</DialogTitle
                >
                <DialogDescription class="text-white/60">
                    Give the card, or close this for a recall that was nobody's
                    fault.
                </DialogDescription>
                <div class="grid gap-2">
                    <div
                        v-for="athlete in lineUp.filter(
                            (a) =>
                                pad.performances.value.get(a.id)?.status !==
                                'dns',
                        )"
                        :key="athlete.id"
                        class="flex items-center gap-3 rounded-2xl border border-white/10 p-2"
                    >
                        <div
                            class="grid size-11 shrink-0 place-items-center rounded-xl bg-white/10 font-display text-xl font-bold"
                        >
                            {{ athlete.lane ?? athlete.position }}
                        </div>
                        <div class="min-w-0 flex-1 truncate font-semibold">
                            {{ athlete.name }}
                        </div>
                        <button
                            type="button"
                            class="h-12 rounded-xl bg-amber-400 px-3 text-sm font-bold text-ink transition active:scale-95"
                            @click="penalise(athlete, 'warning')"
                        >
                            Warn
                        </button>
                        <button
                            type="button"
                            class="h-12 rounded-xl bg-bad px-3 text-sm font-bold text-white transition active:scale-95"
                            @click="penalise(athlete, 'dq')"
                        >
                            DQ
                        </button>
                    </div>
                </div>
                <button
                    type="button"
                    class="h-14 rounded-2xl border border-white/15 font-semibold text-white/80 transition hover:bg-white/10 active:scale-95"
                    @click="blameOpen = false"
                >
                    Nobody: restart
                </button>
            </DialogContent>
        </Dialog>

        <!-- One athlete's codes. -->
        <Dialog
            :open="chosen !== null"
            @update:open="(open) => !open && (chosen = null)"
        >
            <DialogContent
                v-if="chosen"
                class="dark border-white/10 bg-ink-800 text-white sm:max-w-md"
            >
                <DialogTitle
                    class="font-display text-2xl font-bold tracking-wide uppercase"
                >
                    {{ chosen.lane ? `Lane ${chosen.lane}` : chosen.name }}
                </DialogTitle>
                <DialogDescription class="text-white/60">
                    {{ chosen.name }} · {{ chosen.school }}
                </DialogDescription>
                <div class="grid grid-cols-2 gap-3">
                    <button
                        type="button"
                        class="flex h-16 items-center justify-center gap-2 rounded-2xl border font-bold transition active:scale-95"
                        :class="
                            chosenRow?.status === 'dns'
                                ? 'border-white bg-white text-ink'
                                : 'border-white/15 hover:bg-white/10'
                        "
                        @click="
                            mark({
                                status:
                                    chosenRow?.status === 'dns' ? 'ok' : 'dns',
                            })
                        "
                    >
                        <UserX class="size-5" /> Did not start
                    </button>
                    <button
                        type="button"
                        class="flex h-16 items-center justify-center gap-2 rounded-2xl border font-bold transition active:scale-95"
                        :class="
                            chosenRow?.warned
                                ? 'border-amber-400 bg-amber-400 text-ink'
                                : 'border-white/15 hover:bg-white/10'
                        "
                        @click="mark({ warned: !chosenRow?.warned })"
                    >
                        <CircleSlash class="size-5" />
                        {{ chosenRow?.warned ? 'Remove card' : 'Warning card' }}
                    </button>
                    <button
                        type="button"
                        class="col-span-2 flex h-16 items-center justify-center gap-2 rounded-2xl border font-bold transition active:scale-95"
                        :class="
                            chosenRow?.status === 'dq'
                                ? 'border-bad bg-bad text-white'
                                : 'border-bad/50 text-red-300 hover:bg-bad/15'
                        "
                        @click="
                            mark(
                                chosenRow?.status === 'dq'
                                    ? { status: 'ok', dq_rule: null }
                                    : {
                                          status: 'dq',
                                          dq_rule: FALSE_START_RULE,
                                      },
                            )
                        "
                    >
                        <Ban class="size-5" />
                        {{
                            chosenRow?.status === 'dq'
                                ? 'Lift disqualification'
                                : 'Disqualify: false start'
                        }}
                    </button>
                </div>
                <p class="flex items-center gap-2 text-xs text-white/40">
                    <Timer class="size-4" /> Times are set by the timekeepers.
                </p>
            </DialogContent>
        </Dialog>
    </div>
</template>
