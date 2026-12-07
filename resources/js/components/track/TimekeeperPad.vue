<script setup lang="ts">
import { useStorage } from '@vueuse/core';
import { ChevronRight, Keyboard, Lock, Settings2, Trash2 } from '@lucide/vue';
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
import { formatTime, parseTime, roundUp } from '@/lib/judge/timing';
import type { TrackPad } from '@/lib/judge/track';
import { elapsed } from '@/lib/judge/track';
import ClockBadge from './ClockBadge.vue';
import RaceClock from './RaceClock.vue';

/**
 * One timekeeper's watch (blueprint 05 §7): pick a lane (or a finishing
 * place) and a watch number once, then one big STOP per race. The stop is a
 * moment on ARENA's clock, so it works out the same time on every phone.
 */
const props = defineProps<{
    pad: TrackPad;
    readOnly: boolean;
    /** Someone else is the assigned timekeeper here (blueprint 05 §11). */
    watchOnly?: boolean;
    watchMessage?: string | null;
    /** The lane or place and watch the referee assigned to this official. */
    fixed?: { target: number; watch: number } | null;
}>();

const locked = computed(() => props.readOnly || !!props.watchOnly);

const unitId = props.pad.snap.value.unit.id;
const mode = computed(() => props.pad.settings.value.mode);
const watches = computed(() => props.pad.settings.value.watches);

const assignment = useStorage<{ target: number; watch: number } | null>(
    `arena.track.tk.${unitId}`,
    null,
    localStorage,
    {
        serializer: {
            read: (v) => (v ? JSON.parse(v) : null),
            write: JSON.stringify,
        },
    },
);
// An assigned slot wins over whatever this phone picked before.
if (props.fixed) {
    assignment.value = { ...props.fixed };
}
const choosing = ref(assignment.value === null);
const draft = ref({
    target: assignment.value?.target ?? 0,
    watch: assignment.value?.watch ?? 1,
});

const targets = computed(() =>
    mode.value === 'lane'
        ? props.pad.settings.value.lanes.map((lane) => ({
              value: lane,
              athlete: props.pad.snap.value.athletes.find(
                  (a) => a.lane === lane,
              ),
          }))
        : props.pad.snap.value.athletes.map((_, i) => ({
              value: i + 1,
              athlete: undefined,
          })),
);

function save(): void {
    if (!draft.value.target) {
        toast.warning(`Pick your ${mode.value} first.`);

        return;
    }
    assignment.value = { ...draft.value };
    choosing.value = false;
}

const target = computed(() => assignment.value?.target ?? 0);
const watchNo = computed(() => assignment.value?.watch ?? 1);

const athlete = computed(() => {
    if (mode.value === 'lane') {
        return props.pad.snap.value.athletes.find(
            (a) => a.lane === target.value,
        );
    }
    const id = props.pad.finish.value[target.value - 1];

    return id ? props.pad.athletes.value.get(id) : undefined;
});

const current = computed(() =>
    props.pad.watch(mode.value, target.value, watchNo.value),
);
const ms = computed(() =>
    current.value ? elapsed(current.value, props.pad.start.value) : null,
);

const flash = ref(false);

async function stop(): Promise<void> {
    if (locked.value || current.value) {
        return;
    }
    const at = clock.now();
    flash.value = true;
    navigator.vibrate?.(60);
    await props.pad.stopWatch(mode.value, target.value, watchNo.value, { at });
    setTimeout(() => (flash.value = false), 500);
}

const confirmClear = ref(false);

async function clear(): Promise<void> {
    await props.pad.stopWatch(mode.value, target.value, watchNo.value, {
        void: true,
    });
}

const typing = ref(false);
const typed = ref({ minutes: '', seconds: '' });
const typedText = computed(() => {
    const seconds = typed.value.seconds.trim().replace(',', '.');
    const minutes = typed.value.minutes.trim();

    return minutes ? `${minutes}:${seconds.padStart(2, '0')}` : seconds;
});
const typedMs = computed(() => parseTime(typedText.value));

function openTyping(): void {
    typed.value = { minutes: '', seconds: '' };
    typing.value = true;
}

async function saveTyped(): Promise<void> {
    if (typedMs.value === null) {
        toast.error('Type the time from your watch, like 12.43.');

        return;
    }
    await props.pad.stopWatch(mode.value, target.value, watchNo.value, {
        time: typedText.value,
    });
    typing.value = false;
}

/**
 * Why STOP is locked, said on the pad itself: a greyed-out button with a
 * running clock looked like a fault (blueprint 05 §7, §10).
 */
const closedReason = computed(() => {
    const unit = props.pad.snap.value.unit;
    if (!props.readOnly && props.watchOnly) {
        return (
            props.watchMessage ??
            'Another timekeeper is assigned here. Ask the referee to assign you.'
        );
    }
    if (unit.status === 'provisional') {
        return 'The Desk has confirmed the times, so the heat is with the Track Referee. Only the referee can reopen it for timekeepers.';
    }

    return `This heat is ${unit.status_label.toLowerCase()}, so times can no longer change here.`;
});

function nextPlace(): void {
    if (assignment.value && target.value < targets.value.length) {
        assignment.value = { ...assignment.value, target: target.value + 1 };
    }
}
</script>

<template>
    <!-- First: which lane or place, and which watch. -->
    <section
        v-if="choosing"
        class="mx-auto flex w-full max-w-2xl animate-rise flex-col gap-5 rounded-3xl border border-white/10 bg-white/[0.04] p-5"
    >
        <div>
            <h2 class="font-display text-3xl font-bold tracking-wide uppercase">
                Your watch
            </h2>
            <p class="text-sm text-white/60">
                {{
                    mode === 'lane'
                        ? 'Pick the lane you are timing.'
                        : 'Pick the finishing place you are timing: 1 is the winner.'
                }}
            </p>
        </div>
        <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
            <button
                v-for="option in targets"
                :key="option.value"
                type="button"
                class="flex min-h-20 flex-col items-center justify-center rounded-2xl border p-2 transition active:scale-95"
                :class="
                    draft.target === option.value
                        ? 'border-gold bg-gold text-ink'
                        : 'border-white/15 hover:bg-white/10'
                "
                @click="draft.target = option.value"
            >
                <span
                    class="text-[10px] tracking-widest uppercase opacity-70"
                    >{{ mode === 'lane' ? 'Lane' : 'Place' }}</span
                >
                <span class="font-display text-3xl leading-none font-bold">{{
                    option.value
                }}</span>
                <span
                    v-if="option.athlete"
                    class="mt-1 w-full truncate text-center text-[11px] opacity-70"
                    >{{ option.athlete.name }}</span
                >
            </button>
        </div>
        <div v-if="watches > 1" class="flex flex-col gap-2">
            <div class="text-xs tracking-[0.2em] text-white/50 uppercase">
                Watch number
            </div>
            <div class="grid grid-cols-3 gap-2">
                <button
                    v-for="n in watches"
                    :key="n"
                    type="button"
                    class="h-14 rounded-2xl border font-display text-2xl font-bold transition active:scale-95"
                    :class="
                        draft.watch === n
                            ? 'border-gold bg-gold text-ink'
                            : 'border-white/15 hover:bg-white/10'
                    "
                    @click="draft.watch = n"
                >
                    {{ n }}
                </button>
            </div>
            <p class="text-xs text-white/40">
                Each timekeeper on the same {{ mode }} takes a different number.
            </p>
        </div>
        <button
            type="button"
            class="flex h-16 items-center justify-center gap-2 rounded-2xl bg-white font-bold text-ink transition hover:bg-gold active:scale-95"
            @click="save"
        >
            Start timing <ChevronRight class="size-5" />
        </button>
    </section>

    <!-- Then: one big STOP. -->
    <section v-else class="mx-auto flex w-full max-w-2xl flex-col gap-4">
        <div
            class="flex items-center gap-3 rounded-3xl border border-white/10 bg-white/[0.04] p-3"
        >
            <div
                class="grid size-16 shrink-0 place-items-center rounded-2xl bg-gold text-ink"
            >
                <div class="text-center leading-none">
                    <div
                        class="text-[10px] font-bold tracking-widest uppercase"
                    >
                        {{ mode }}
                    </div>
                    <div class="font-display text-4xl font-bold">
                        {{ target }}
                    </div>
                </div>
            </div>
            <div class="min-w-0 flex-1">
                <div class="truncate text-lg font-semibold">
                    {{
                        athlete?.name ??
                        (mode === 'place'
                            ? 'Finisher not named yet'
                            : 'Empty lane')
                    }}
                </div>
                <div class="truncate text-sm text-white/50">
                    <template v-if="athlete">{{ athlete.school }} · </template
                    >Watch {{ watchNo }} of {{ watches }}
                </div>
            </div>
            <button
                v-if="!fixed"
                type="button"
                class="grid size-12 shrink-0 place-items-center rounded-full border border-white/15 transition hover:bg-white/10"
                aria-label="Change lane or watch"
                @click="choosing = true"
            >
                <Settings2 class="size-5" />
            </button>
            <div
                v-else
                class="grid size-12 shrink-0 place-items-center rounded-full border border-emerald-400/30 text-emerald-300"
                title="Assigned by the referee"
            >
                <Lock class="size-5" />
            </div>
        </div>

        <div class="flex items-center justify-between gap-3 px-1">
            <div
                v-if="readOnly"
                class="flex items-center gap-2 text-sm text-white/70"
            >
                <Lock class="size-4 text-blue-300" />
                {{ pad.snap.value.unit.status_label }}: timing closed
            </div>
            <div v-else class="flex items-center gap-2 text-sm">
                <span
                    class="relative flex size-2.5"
                    :class="pad.start.value ? '' : 'opacity-60'"
                >
                    <span
                        v-if="pad.start.value"
                        class="absolute inline-flex size-full animate-ping rounded-full bg-green-400 opacity-60"
                    />
                    <span
                        class="relative inline-flex size-2.5 rounded-full"
                        :class="
                            pad.start.value ? 'bg-green-400' : 'bg-white/40'
                        "
                    />
                </span>
                {{ pad.start.value ? 'Race running' : 'Waiting for the gun' }}
            </div>
            <ClockBadge />
        </div>

        <Transition
            mode="out-in"
            enter-active-class="transition duration-300"
            enter-from-class="opacity-0 scale-95"
            leave-active-class="transition duration-150"
            leave-to-class="opacity-0"
        >
            <div
                v-if="locked && !current"
                key="closed"
                class="flex min-h-[42dvh] flex-col items-center justify-center gap-4 rounded-[2rem] border border-info/40 bg-info/10 p-6 text-center"
            >
                <div
                    class="grid size-16 place-items-center rounded-full bg-info/20"
                >
                    <Lock class="size-8 text-blue-300" />
                </div>
                <div
                    class="font-display text-4xl font-bold tracking-wide uppercase"
                >
                    {{ readOnly ? 'Timing closed' : 'Watch only' }}
                </div>
                <p class="max-w-sm text-sm text-white/70">
                    {{ closedReason }}
                </p>
            </div>
            <button
                v-else-if="!current"
                key="stop"
                type="button"
                :disabled="locked || !target"
                class="relative flex min-h-[42dvh] w-full touch-none flex-col items-center justify-center gap-3 overflow-hidden rounded-[2rem] bg-white text-ink shadow-[0_0_80px_-20px] shadow-white/40 transition select-none active:scale-[0.98] disabled:opacity-40"
                :class="flash ? 'bg-gold' : ''"
                @pointerdown.prevent="stop"
            >
                <RaceClock
                    :start="pad.start.value?.at ?? null"
                    size="lg"
                    class="!text-ink/40"
                />
                <span
                    class="font-display text-7xl font-bold tracking-wider uppercase"
                    >Stop</span
                >
                <span class="text-sm text-ink/50"
                    >Press as the torso crosses the line</span
                >
            </button>

            <div
                v-else
                key="time"
                class="flex min-h-[42dvh] flex-col items-center justify-center gap-4 rounded-[2rem] border border-white/10 bg-white/[0.04] p-6 text-center"
            >
                <template v-if="ms !== null">
                    <div
                        class="text-xs tracking-[0.2em] text-white/50 uppercase"
                    >
                        Your watch
                    </div>
                    <div
                        class="font-display text-8xl leading-none font-bold tabular"
                    >
                        {{ formatTime(roundUp(ms)) }}
                    </div>
                    <div class="text-sm text-white/50">
                        Read up from {{ formatTime(ms, 2) }}
                        <template v-if="current.elapsed !== null">
                            · typed from a stopwatch</template
                        >
                    </div>
                </template>
                <template v-else>
                    <div
                        class="font-display text-4xl font-bold tracking-wide uppercase"
                    >
                        Stopped
                    </div>
                    <div class="max-w-xs text-sm text-white/60">
                        Your stop is saved. The time appears once the starter's
                        START reaches this phone.
                    </div>
                </template>
                <span
                    v-if="current.pending"
                    class="rounded-full bg-gold/20 px-3 py-1 text-xs font-semibold text-gold"
                    >Saved on this phone, sending…</span
                >
            </div>
        </Transition>

        <div class="grid grid-cols-2 gap-3">
            <button
                type="button"
                :disabled="locked || !current"
                class="flex h-14 items-center justify-center gap-2 rounded-2xl border border-white/15 font-semibold transition hover:bg-white/10 active:scale-95 disabled:opacity-30"
                @click="confirmClear = true"
            >
                <Trash2 class="size-5" /> Clear
            </button>
            <button
                type="button"
                :disabled="locked || !target"
                class="flex h-14 items-center justify-center gap-2 rounded-2xl border border-white/15 font-semibold transition hover:bg-white/10 active:scale-95 disabled:opacity-30"
                @click="openTyping"
            >
                <Keyboard class="size-5" /> Type a time
            </button>
            <button
                v-if="mode === 'place' && current && target < targets.length"
                type="button"
                class="col-span-2 flex h-14 items-center justify-center gap-2 rounded-2xl bg-gold font-bold text-ink transition active:scale-95"
                @click="nextPlace"
            >
                Next: place {{ target + 1 }} <ChevronRight class="size-5" />
            </button>
        </div>

        <PadConfirm
            v-model:open="confirmClear"
            title="Clear your time?"
            description="Your watch for this race is removed. You can stop again or type a time."
            confirm-label="Clear"
            @confirm="clear"
        />

        <Dialog v-model:open="typing">
            <DialogContent
                class="dark border-white/10 bg-ink-800 text-white sm:max-w-md"
            >
                <DialogTitle
                    class="font-display text-2xl font-bold tracking-wide uppercase"
                    >Type a time</DialogTitle
                >
                <DialogDescription class="text-white/60">
                    From a hand-held stopwatch, if the phone missed the race.
                    {{ current ? 'It replaces your stop.' : '' }}
                </DialogDescription>
                <form class="flex flex-col gap-4" @submit.prevent="saveTyped">
                    <div class="flex items-end gap-2">
                        <label
                            class="flex w-24 flex-col gap-1 text-xs text-white/50"
                        >
                            Minutes
                            <input
                                v-model="typed.minutes"
                                inputmode="numeric"
                                maxlength="2"
                                placeholder="0"
                                class="h-16 rounded-2xl border border-white/15 bg-white/5 text-center font-display text-3xl font-bold text-white outline-none focus:border-gold"
                            />
                        </label>
                        <span class="pb-3 font-display text-3xl">:</span>
                        <label
                            class="flex flex-1 flex-col gap-1 text-xs text-white/50"
                        >
                            Seconds
                            <input
                                v-model="typed.seconds"
                                inputmode="decimal"
                                maxlength="6"
                                placeholder="12.43"
                                autofocus
                                class="h-16 rounded-2xl border border-white/15 bg-white/5 text-center font-display text-3xl font-bold text-white outline-none focus:border-gold"
                            />
                        </label>
                    </div>
                    <div class="text-center text-sm text-white/60">
                        {{
                            typedMs !== null
                                ? `Reads ${formatTime(roundUp(typedMs))}`
                                : 'Like 12.43, or 2 minutes 05.12'
                        }}
                    </div>
                    <button
                        type="submit"
                        :disabled="typedMs === null"
                        class="h-14 rounded-2xl bg-gold font-bold text-ink transition active:scale-95 disabled:opacity-40"
                    >
                        Save time
                    </button>
                </form>
            </DialogContent>
        </Dialog>
    </section>
</template>
