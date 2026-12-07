<script setup lang="ts">
import { onKeyStroke } from '@vueuse/core';
import {
    ArrowUp,
    Check,
    Flag,
    Minus,
    Pencil,
    Plus,
    Undo2,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import PadConfirm from '@/components/judge/PadConfirm.vue';
import type { usePad } from '@/lib/judge/pad';
import { metres } from '@/lib/judge/pad';

/**
 * High jump and pole vault: the bar, three attempts per height in
 * rotation, count-back standings (blueprint 05 §6).
 */
const props = defineProps<{
    pad: ReturnType<typeof usePad>;
    readOnly: boolean;
}>();

const pad = props.pad;
const plan = computed(() => pad.verticalPlan.value);
const heights = computed(() => pad.heights.value);

const selected = ref<{ athlete: number; height: number } | null>(null);
const target = computed(() => {
    if (selected.value) {
        return selected.value;
    }

    return plan.value.current && plan.value.height !== null
        ? { athlete: Number(plan.value.current), height: plan.value.height }
        : null;
});

const athlete = computed(() =>
    target.value ? pad.athletes.value.get(target.value.athlete) : undefined,
);
const record = computed(() =>
    target.value
        ? (pad.records.value[String(target.value.athlete)]?.[
              target.value.height
          ] ?? '')
        : '',
);
const finishedHere = computed(
    () => /[O\-r]/.test(record.value) || record.value.length >= 3,
);
const onDeck = computed(() => {
    const key = selected.value ? plan.value.current : plan.value.next;

    return key ? pad.athletes.value.get(Number(key)) : undefined;
});

const flash = ref(0);
const confirmRetire = ref(false);
const confirmUndo = ref(false);

async function save(result: string): Promise<void> {
    if (!target.value || props.readOnly) {
        return;
    }
    await pad.record({
        athlete: target.value.athlete,
        height: target.value.height,
        attempt_no:
            result === 'void' ? record.value.length : record.value.length + 1,
        result,
    });
    navigator.vibrate?.(25);
    flash.value++;
    if (result !== 'void') {
        selected.value = null;
    }
}

onKeyStroke((event) => {
    if (
        props.readOnly ||
        finishedHere.value ||
        (event.target as HTMLElement)?.tagName === 'INPUT'
    ) {
        return;
    }
    const key = event.key.toLowerCase();
    if (key === 'o') {
        void save('O');
    } else if (key === 'x') {
        void save('X');
    } else if (key === '-') {
        void save('-');
    } else {
        return;
    }
    event.preventDefault();
});

/* The bar. */
const newHeight = ref(pad.nextHeight.value);
watch(
    () => pad.nextHeight.value,
    (value) => (newHeight.value = value),
);

const usedHeights = computed(() => {
    const used = new Set<number>();
    for (const attempt of pad.attempts.value) {
        used.add(attempt.height);
    }

    return used;
});

function nudge(mm: number): void {
    newHeight.value = Math.max(500, Math.min(7000, newHeight.value + mm));
}

function addHeight(): void {
    if (heights.value.includes(newHeight.value)) {
        return;
    }
    void pad.setHeights([...heights.value, newHeight.value]);
    navigator.vibrate?.(25);
}

function removeHeight(height: number): void {
    void pad.setHeights(heights.value.filter((h) => h !== height));
}

function pick(athleteId: number, height: number): void {
    if (props.readOnly) {
        return;
    }
    const isCurrent =
        plan.value.current !== null &&
        Number(plan.value.current) === athleteId &&
        plan.value.height === height;
    selected.value = isCurrent ? null : { athlete: athleteId, height };
}

const ranking = computed(
    () =>
        new Map(pad.verticalRanking.value.map((row) => [Number(row.key), row])),
);
const tab = ref<'grid' | 'standings'>('grid');

function glyph(char: string): string {
    return char === '-' ? '–' : char;
}
</script>

<template>
    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_400px]">
        <section class="flex min-w-0 flex-col gap-4">
            <!-- The bar now, and the heights so far. -->
            <div class="flex flex-wrap items-center gap-2">
                <TransitionGroup
                    enter-active-class="transition duration-300 ease-out"
                    enter-from-class="opacity-0 scale-75"
                    leave-active-class="transition duration-150"
                    leave-to-class="opacity-0 scale-75"
                >
                    <span
                        v-for="h in heights"
                        :key="h"
                        class="inline-flex h-10 items-center gap-1 rounded-full border px-3 font-semibold tabular"
                        :class="
                            h === plan.height
                                ? 'border-gold bg-gold text-ink shadow-lg shadow-gold/25'
                                : 'border-white/15 text-white/70'
                        "
                    >
                        {{ metres(h) }}
                        <button
                            v-if="
                                !readOnly &&
                                h === heights[heights.length - 1] &&
                                !usedHeights.has(h)
                            "
                            type="button"
                            class="-mr-1 grid size-6 place-items-center rounded-full hover:bg-black/20"
                            :aria-label="`Remove ${metres(h)} m`"
                            @click="removeHeight(h)"
                        >
                            <X class="size-3.5" />
                        </button>
                    </span>
                </TransitionGroup>
                <span v-if="heights.length === 0" class="text-sm text-white/50"
                    >No bar heights yet: set the first one.</span
                >
            </div>

            <Transition
                mode="out-in"
                enter-active-class="transition duration-300 ease-out"
                enter-from-class="opacity-0 translate-x-4"
                leave-active-class="transition duration-150"
                leave-to-class="opacity-0 -translate-x-4"
            >
                <div
                    v-if="target && athlete"
                    :key="`${target.athlete}-${target.height}-${flash}`"
                    class="relative overflow-hidden rounded-3xl border track-lines p-5"
                    :class="
                        selected
                            ? 'border-info/60 bg-info/10'
                            : 'border-gold/40 bg-white/[0.04]'
                    "
                >
                    <div
                        class="flex items-center justify-between gap-3 text-xs font-semibold tracking-[0.2em] uppercase"
                    >
                        <span :class="selected ? 'text-blue-300' : 'text-gold'">
                            <template v-if="selected"
                                ><Pencil
                                    class="mr-1 inline size-3.5"
                                />Correcting</template
                            >
                            <template v-else>Up now</template>
                        </span>
                        <button
                            v-if="selected"
                            type="button"
                            class="inline-flex h-9 items-center gap-1 rounded-full border border-white/20 px-3 tracking-normal text-white/80 normal-case hover:bg-white/10"
                            @click="selected = null"
                        >
                            <Undo2 class="size-4" /> Back to order
                        </button>
                    </div>
                    <div class="mt-3 flex items-center gap-4">
                        <div
                            class="grid h-20 min-w-20 place-items-center rounded-2xl bg-gold px-3 font-display text-5xl font-bold text-ink tabular"
                        >
                            {{ athlete.bib ?? '—' }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <div
                                class="truncate font-display text-3xl leading-tight font-bold md:text-4xl"
                            >
                                {{ athlete.name }}
                            </div>
                            <div class="truncate text-white/60">
                                {{ athlete.school }}
                            </div>
                        </div>
                        <div class="shrink-0 text-right">
                            <div
                                class="font-display text-5xl leading-none font-bold tabular"
                            >
                                {{ metres(target.height) }}
                            </div>
                            <div class="mt-1 text-sm text-white/60">
                                <template v-if="finishedHere"
                                    >done at this height</template
                                >
                                <template v-else
                                    >attempt {{ record.length + 1 }} of
                                    3</template
                                >
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 flex gap-1.5">
                        <span
                            v-for="i in 3"
                            :key="i"
                            class="grid h-9 flex-1 place-items-center rounded-lg border font-display text-xl font-bold"
                            :class="
                                record[i - 1] === 'O'
                                    ? 'border-ok bg-ok/25 text-green-200'
                                    : record[i - 1] === 'X'
                                      ? 'border-bad bg-bad/25 text-red-200'
                                      : record[i - 1]
                                        ? 'border-white/20 bg-white/10 text-white/60'
                                        : i === record.length + 1 &&
                                            !finishedHere
                                          ? 'border-dashed border-gold/60 text-gold/60'
                                          : 'border-white/10 text-white/20'
                            "
                        >
                            {{ record[i - 1] ? glyph(record[i - 1]) : i }}
                        </span>
                    </div>
                    <div
                        v-if="onDeck && !selected"
                        class="mt-4 flex items-center gap-2 border-t border-white/10 pt-3 text-sm text-white/60"
                    >
                        <span
                            class="text-xs font-semibold tracking-widest uppercase"
                            >On deck</span
                        >
                        <span
                            class="rounded-md bg-white/10 px-2 font-semibold text-white tabular"
                            >{{ onDeck.bib ?? '—' }}</span
                        >
                        <span class="truncate">{{ onDeck.name }}</span>
                        <span class="ml-auto shrink-0 text-xs"
                            >{{ plan.waiting.length }} left at
                            {{ metres(plan.height) }}</span
                        >
                    </div>
                </div>

                <div
                    v-else-if="plan.needs_height"
                    key="raise"
                    class="rounded-3xl border border-gold/50 bg-gold/10 p-5 text-center"
                >
                    <ArrowUp class="mx-auto size-10 animate-bounce text-gold" />
                    <div class="mt-1 font-display text-3xl font-bold uppercase">
                        Raise the bar
                    </div>
                    <p class="text-white/60">
                        {{ plan.active }}
                        {{ plan.active === 1 ? 'athlete is' : 'athletes are' }}
                        still in. Set the next height.
                    </p>
                </div>

                <div
                    v-else
                    key="done"
                    class="rounded-3xl border border-ok/40 bg-ok/10 p-6 text-center"
                >
                    <Flag class="mx-auto size-10 text-green-300" />
                    <div class="mt-2 font-display text-3xl font-bold uppercase">
                        Competition over
                    </div>
                    <p class="text-white/60">
                        Check the standings, then finish the flight for the
                        referee.
                    </p>
                </div>
            </Transition>

            <div class="flex gap-1 rounded-2xl bg-white/[0.06] p-1">
                <button
                    v-for="option in ['grid', 'standings'] as const"
                    :key="option"
                    type="button"
                    class="h-11 flex-1 rounded-xl text-sm font-semibold capitalize transition"
                    :class="
                        tab === option
                            ? 'bg-gold text-ink shadow'
                            : 'text-white/70 hover:text-white'
                    "
                    @click="tab = option"
                >
                    {{ option === 'grid' ? 'Heights' : 'Standings' }}
                </button>
            </div>

            <div
                v-if="tab === 'grid'"
                class="overflow-x-auto rounded-2xl border border-white/10"
            >
                <table class="w-full text-sm">
                    <thead
                        class="bg-white/[0.04] text-xs tracking-wider text-white/50 uppercase"
                    >
                        <tr>
                            <th
                                class="sticky left-0 bg-ink-800 px-3 py-2 text-left"
                            >
                                Athlete
                            </th>
                            <th
                                v-for="h in heights"
                                :key="h"
                                class="px-1 py-2 text-center tabular"
                                :class="h === plan.height ? 'text-gold' : ''"
                            >
                                {{ metres(h) }}
                            </th>
                            <th class="px-3 py-2 text-right">Pl</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="a in pad.snap.value.athletes"
                            :key="a.id"
                            class="border-t border-white/5"
                            :class="ranking.get(a.id)?.out ? 'opacity-45' : ''"
                        >
                            <td
                                class="sticky left-0 max-w-44 bg-ink px-3 py-1.5"
                            >
                                <div class="flex items-center gap-2">
                                    <span
                                        class="w-8 shrink-0 font-semibold text-gold tabular"
                                        >{{ a.bib ?? '' }}</span
                                    >
                                    <span class="truncate">{{ a.name }}</span>
                                </div>
                            </td>
                            <td v-for="h in heights" :key="h" class="p-0.5">
                                <button
                                    type="button"
                                    :disabled="readOnly"
                                    class="h-11 w-full min-w-14 rounded-lg font-display text-lg font-bold tracking-widest transition"
                                    :class="
                                        target &&
                                        target.athlete === a.id &&
                                        target.height === h
                                            ? 'bg-gold/15 ring-2 ring-gold'
                                            : 'hover:bg-white/10'
                                    "
                                    @click="pick(a.id, h)"
                                >
                                    <span
                                        v-for="(char, i) in (
                                            pad.records.value[String(a.id)]?.[
                                                h
                                            ] ?? ''
                                        ).split('')"
                                        :key="i"
                                        :class="
                                            char === 'O'
                                                ? 'text-green-300'
                                                : char === 'X'
                                                  ? 'text-red-300'
                                                  : 'text-white/40'
                                        "
                                        >{{ glyph(char) }}</span
                                    >
                                </button>
                            </td>
                            <td
                                class="px-3 text-right font-display text-lg font-bold text-gold tabular"
                            >
                                {{ ranking.get(a.id)?.place ?? '' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <ol v-else class="flex flex-col gap-2">
                <TransitionGroup move-class="transition duration-500">
                    <li
                        v-for="row in pad.verticalRanking.value"
                        :key="row.key"
                        class="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/[0.04] px-4 py-3"
                    >
                        <span
                            class="w-8 font-display text-2xl font-bold text-gold tabular"
                            >{{ row.place ?? '' }}</span
                        >
                        <span class="w-10 text-white/60 tabular">{{
                            pad.athletes.value.get(Number(row.key))?.bib
                        }}</span>
                        <span class="min-w-0 flex-1 truncate font-semibold">
                            {{ pad.athletes.value.get(Number(row.key))?.name }}
                            <span
                                v-if="row.jump_off"
                                class="ml-2 rounded-full bg-gold px-2 py-0.5 text-xs font-bold text-ink"
                                >Jump-off</span
                            >
                        </span>
                        <span
                            v-if="row.status !== 'ranked'"
                            class="text-xs tracking-wider text-white/50 uppercase"
                            >{{
                                row.status === 'nm'
                                    ? 'No height'
                                    : 'Not started'
                            }}</span
                        >
                        <template v-else>
                            <span
                                class="text-xs text-white/50 tabular"
                                title="Failures at best height / in total"
                                >{{ row.failures_at_best }}/{{
                                    row.total_failures
                                }}</span
                            >
                            <span
                                class="font-display text-2xl font-bold tabular"
                                >{{ metres(row.best) }}</span
                            >
                        </template>
                    </li>
                </TransitionGroup>
            </ol>
        </section>

        <section
            v-if="!readOnly"
            class="sticky bottom-0 z-10 -mx-4 flex flex-col gap-3 border-t border-white/10 bg-ink/95 p-4 backdrop-blur lg:top-20 lg:mx-0 lg:self-start lg:rounded-3xl lg:border"
        >
            <template v-if="target">
                <div class="grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        :disabled="finishedHere"
                        class="flex h-24 flex-col items-center justify-center rounded-2xl bg-ok font-display text-white shadow-lg shadow-ok/20 transition hover:brightness-110 active:scale-95 disabled:opacity-30"
                        @click="save('O')"
                    >
                        <Check class="size-9" />
                        <span class="text-xl font-bold uppercase"
                            >Clear · O</span
                        >
                    </button>
                    <button
                        type="button"
                        :disabled="finishedHere"
                        class="flex h-24 flex-col items-center justify-center rounded-2xl bg-bad font-display text-white shadow-lg shadow-bad/20 transition hover:bg-red-500 active:scale-95 disabled:opacity-30"
                        @click="save('X')"
                    >
                        <X class="size-9" />
                        <span class="text-xl font-bold uppercase"
                            >Fail · X</span
                        >
                    </button>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        :disabled="finishedHere"
                        class="h-14 rounded-2xl border border-white/20 font-display text-xl font-bold uppercase transition hover:bg-white/10 active:scale-95 disabled:opacity-30"
                        @click="save('-')"
                    >
                        – Pass
                    </button>
                    <button
                        type="button"
                        :disabled="finishedHere"
                        class="h-14 rounded-2xl border border-white/20 font-display text-xl font-bold text-white/80 uppercase transition hover:bg-white/10 active:scale-95 disabled:opacity-30"
                        @click="confirmRetire = true"
                    >
                        Retire
                    </button>
                </div>
                <button
                    v-if="record.length > 0"
                    type="button"
                    class="flex h-12 items-center justify-center gap-2 rounded-2xl border border-bad/50 text-red-300 transition hover:bg-bad/15 active:scale-95"
                    @click="confirmUndo = true"
                >
                    <Undo2 class="size-4" /> Undo last attempt here ({{
                        glyph(record[record.length - 1])
                    }})
                </button>
            </template>

            <div
                class="rounded-2xl border border-white/10 bg-white/[0.04] p-3"
                :class="
                    plan.needs_height
                        ? 'border-gold/60 ring-2 ring-gold/30'
                        : ''
                "
            >
                <div
                    class="mb-2 text-xs font-semibold tracking-[0.2em] text-white/50 uppercase"
                >
                    Next bar height
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="grid h-14 w-14 place-items-center rounded-xl border border-white/15 hover:bg-white/10 active:scale-95"
                        aria-label="Lower 1 cm"
                        @click="nudge(-10)"
                    >
                        <Minus class="size-5" />
                    </button>
                    <div
                        class="flex-1 text-center font-display text-4xl font-bold tabular"
                    >
                        {{ metres(newHeight)
                        }}<span class="text-lg text-white/40"> m</span>
                    </div>
                    <button
                        type="button"
                        class="grid h-14 w-14 place-items-center rounded-xl border border-white/15 hover:bg-white/10 active:scale-95"
                        aria-label="Raise 1 cm"
                        @click="nudge(10)"
                    >
                        <Plus class="size-5" />
                    </button>
                </div>
                <button
                    type="button"
                    :disabled="heights.includes(newHeight)"
                    class="mt-2 flex h-14 w-full items-center justify-center gap-2 rounded-2xl font-display text-xl font-bold uppercase transition active:scale-[0.98] disabled:opacity-40"
                    :class="
                        plan.needs_height
                            ? 'bg-gold text-ink hover:brightness-110'
                            : 'border border-gold/50 text-gold hover:bg-gold/10'
                    "
                    @click="addHeight"
                >
                    <ArrowUp class="size-5" />
                    {{
                        heights.includes(newHeight)
                            ? 'Height already set'
                            : `Add ${metres(newHeight)} m`
                    }}
                </button>
            </div>
        </section>

        <PadConfirm
            v-model:open="confirmRetire"
            title="Retire athlete?"
            :description="`${athlete?.name ?? 'The athlete'} takes no more attempts. Their best height so far still counts.`"
            confirm-label="Retire"
            @confirm="save('r')"
        />
        <PadConfirm
            v-model:open="confirmUndo"
            title="Undo last attempt?"
            :description="`The last attempt for ${athlete?.name ?? 'this athlete'} at ${metres(target?.height)} m is removed. The old entry stays in the history.`"
            confirm-label="Undo"
            @confirm="save('void')"
        />
    </div>
</template>
