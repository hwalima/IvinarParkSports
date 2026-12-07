<script setup lang="ts">
import { onKeyStroke } from '@vueuse/core';
import { Check, Flag, Pencil, Trash2, Undo2, Wind, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import NumberPad from '@/components/judge/NumberPad.vue';
import PadConfirm from '@/components/judge/PadConfirm.vue';
import type { usePad } from '@/lib/judge/pad';
import { metres, parseLength } from '@/lib/judge/pad';

/**
 * Long jump, triple jump and throws: competition order, one attempt at a
 * time, the top-N cut and reversed order after it (blueprint 05 §6).
 */
const props = defineProps<{
    pad: ReturnType<typeof usePad>;
    readOnly: boolean;
}>();

const pad = props.pad;
const settings = computed(() => pad.settings.value);
const plan = computed(() => pad.horizontalPlan.value);

const selected = ref<{ athlete: number; round: number } | null>(null);
const target = computed(() => {
    if (selected.value) {
        return selected.value;
    }
    const current = plan.value.current;

    return current
        ? { athlete: Number(current.key), round: current.round }
        : null;
});
const onDeck = computed(() => {
    const next = selected.value ? plan.value.current : plan.value.next;

    return next ? { athlete: Number(next.key), round: next.round } : null;
});

const athlete = computed(() =>
    target.value ? pad.athletes.value.get(target.value.athlete) : undefined,
);
const existing = computed(() =>
    target.value
        ? pad.slot(target.value.athlete, target.value.round)
        : undefined,
);

const mark = ref('');
const wind = ref('');
const error = ref('');
const flash = ref(0);

watch(
    () => [target.value?.athlete, target.value?.round, existing.value?.uuid],
    () => {
        mark.value =
            existing.value?.result === 'mark'
                ? metres(existing.value.mark)
                : '';
        wind.value =
            existing.value?.wind !== null && existing.value?.wind !== undefined
                ? String(existing.value.wind)
                : '';
        error.value = '';
    },
    { immediate: true },
);

const parsed = computed(() => parseLength(mark.value));
const outOfRange = computed(() => {
    const [min, max] = settings.value.range;

    return parsed.value !== null && (parsed.value < min || parsed.value > max);
});

const confirmRange = ref(false);
const confirmRetire = ref(false);
const confirmRemove = ref(false);

async function save(result: string): Promise<void> {
    if (!target.value || props.readOnly) {
        return;
    }

    await pad.record({
        athlete: target.value.athlete,
        round: target.value.round,
        result,
        ...(result === 'mark'
            ? {
                  mark: mark.value,
                  wind: settings.value.wind ? wind.value : undefined,
              }
            : {}),
    });

    navigator.vibrate?.(25);
    flash.value++;
    selected.value = null;
    mark.value = '';
    wind.value = '';
}

function saveMark(): void {
    if (parsed.value === null) {
        error.value =
            mark.value === ''
                ? 'Type the distance first.'
                : `“${mark.value}” is not a distance.`;

        return;
    }
    if (
        settings.value.wind &&
        wind.value !== '' &&
        !/^[+-]?\d{1,2}(\.\d)?$/.test(wind.value)
    ) {
        error.value = 'Wind looks like +1.2 or -0.4.';

        return;
    }
    if (outOfRange.value) {
        confirmRange.value = true;

        return;
    }
    void save('mark');
}

function toggleWindSign(): void {
    wind.value = wind.value.startsWith('-')
        ? wind.value.slice(1)
        : `-${wind.value.replace(/^\+/, '')}`;
}

function pick(athleteId: number, round: number): void {
    if (props.readOnly) {
        return;
    }
    const isCurrent =
        plan.value.current &&
        Number(plan.value.current.key) === athleteId &&
        plan.value.current.round === round;
    selected.value = isCurrent ? null : { athlete: athleteId, round };
}

const numberPad = ref<InstanceType<typeof NumberPad> | null>(null);
onKeyStroke((event) => {
    if (props.readOnly || (event.target as HTMLElement)?.tagName === 'INPUT') {
        return;
    }
    if (/^[0-9.]$/.test(event.key)) {
        numberPad.value?.press(event.key);
    } else if (event.key === 'Backspace') {
        numberPad.value?.back();
    } else if (event.key === 'Enter') {
        saveMark();
    } else if (event.key.toLowerCase() === 'x') {
        void save('X');
    } else {
        return;
    }
    event.preventDefault();
});

/* Series table: athletes in this round's order, then those cut. */
const roundOrder = computed(() => {
    const round = target.value?.round ?? settings.value.rounds;
    const keys =
        plan.value.rounds[Math.min(round, settings.value.rounds)] ?? [];
    const inRound = keys.map(Number);
    const rest = [...pad.athletes.value.keys()].filter(
        (id) => !inRound.includes(id),
    );

    return [
        ...inRound.map((id) => ({ id, cut: false })),
        ...rest.map((id) => ({ id, cut: true })),
    ];
});

const places = computed(
    () =>
        new Map(
            pad.horizontalRanking.value.map((row) => [Number(row.key), row]),
        ),
);
const rounds = computed(() =>
    Array.from({ length: settings.value.rounds }, (_, i) => i + 1),
);

function cell(athleteId: number, round: number) {
    return pad.slot(athleteId, round);
}

function cellText(result: string, value: number | null): string {
    return result === 'mark' ? metres(value) : result === '-' ? '–' : result;
}

const tab = ref<'series' | 'standings'>('series');
</script>

<template>
    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_400px]">
        <!-- Left: who is up, then the series grid or standings. -->
        <section class="flex min-w-0 flex-col gap-4">
            <Transition
                mode="out-in"
                enter-active-class="transition duration-300 ease-out"
                enter-from-class="opacity-0 translate-x-4"
                leave-active-class="transition duration-150"
                leave-to-class="opacity-0 -translate-x-4"
            >
                <div
                    v-if="target && athlete"
                    :key="`${target.athlete}-${target.round}-${flash}`"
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
                            · Round {{ target.round }} of {{ settings.rounds }}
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
                        <div class="min-w-0">
                            <div
                                class="truncate font-display text-3xl leading-tight font-bold md:text-4xl"
                            >
                                {{ athlete.name }}
                            </div>
                            <div class="truncate text-white/60">
                                {{ athlete.school }}
                            </div>
                            <div
                                v-if="existing"
                                class="mt-1 text-sm text-blue-200"
                            >
                                Recorded:
                                <b class="tabular">{{
                                    cellText(existing.result, existing.mark)
                                }}</b>
                            </div>
                        </div>
                    </div>
                    <div
                        v-if="onDeck && pad.athletes.value.get(onDeck.athlete)"
                        class="mt-4 flex items-center gap-2 border-t border-white/10 pt-3 text-sm text-white/60"
                    >
                        <span
                            class="text-xs font-semibold tracking-widest uppercase"
                            >On deck</span
                        >
                        <span
                            class="rounded-md bg-white/10 px-2 font-semibold text-white tabular"
                            >{{
                                pad.athletes.value.get(onDeck.athlete)?.bib ??
                                '—'
                            }}</span
                        >
                        <span class="truncate">{{
                            pad.athletes.value.get(onDeck.athlete)?.name
                        }}</span>
                        <span class="ml-auto shrink-0 text-xs"
                            >R{{ onDeck.round }}</span
                        >
                    </div>
                </div>
                <div
                    v-else
                    key="done"
                    class="rounded-3xl border border-ok/40 bg-ok/10 p-6 text-center"
                >
                    <Flag class="mx-auto size-10 text-green-300" />
                    <div class="mt-2 font-display text-3xl font-bold uppercase">
                        All attempts taken
                    </div>
                    <p class="text-white/60">
                        Check the series, then finish the flight for the
                        referee.
                    </p>
                </div>
            </Transition>

            <div class="flex gap-1 rounded-2xl bg-white/[0.06] p-1">
                <button
                    v-for="option in ['series', 'standings'] as const"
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
                    {{ option }}
                </button>
            </div>

            <div
                v-if="tab === 'series'"
                class="overflow-x-auto rounded-2xl border border-white/10"
            >
                <table class="w-full text-sm">
                    <thead
                        class="bg-white/[0.04] text-xs tracking-wider text-white/50 uppercase"
                    >
                        <tr>
                            <th class="px-3 py-2 text-left">Athlete</th>
                            <th
                                v-for="r in rounds"
                                :key="r"
                                class="px-1 py-2 text-center"
                                :class="
                                    r === settings.cut &&
                                    settings.rounds > settings.cut
                                        ? 'border-r-2 border-gold/50'
                                        : ''
                                "
                            >
                                R{{ r }}
                            </th>
                            <th class="px-2 py-2 text-right">Best</th>
                            <th class="px-3 py-2 text-right">Pl</th>
                        </tr>
                    </thead>
                    <TransitionGroup
                        tag="tbody"
                        move-class="transition duration-500"
                    >
                        <tr
                            v-for="row in roundOrder"
                            :key="row.id"
                            class="border-t border-white/5"
                            :class="row.cut ? 'opacity-45' : ''"
                        >
                            <td class="max-w-44 px-3 py-1.5">
                                <div class="flex items-center gap-2">
                                    <span
                                        class="w-8 shrink-0 font-semibold text-gold tabular"
                                        >{{
                                            pad.athletes.value.get(row.id)
                                                ?.bib ?? ''
                                        }}</span
                                    >
                                    <span class="truncate">{{
                                        pad.athletes.value.get(row.id)?.name
                                    }}</span>
                                </div>
                            </td>
                            <td
                                v-for="r in rounds"
                                :key="r"
                                class="p-0.5"
                                :class="
                                    r === settings.cut &&
                                    settings.rounds > settings.cut
                                        ? 'border-r-2 border-gold/50'
                                        : ''
                                "
                            >
                                <button
                                    type="button"
                                    :disabled="readOnly"
                                    class="relative h-11 w-full min-w-14 rounded-lg text-center font-semibold tabular transition"
                                    :class="[
                                        target &&
                                        target.athlete === row.id &&
                                        target.round === r
                                            ? 'bg-gold/15 ring-2 ring-gold'
                                            : 'hover:bg-white/10',
                                        cell(row.id, r)?.result === 'X'
                                            ? 'text-red-300'
                                            : '',
                                        cell(row.id, r)?.result === '-' ||
                                        cell(row.id, r)?.result === 'r'
                                            ? 'text-white/40'
                                            : '',
                                    ]"
                                    @click="pick(row.id, r)"
                                >
                                    {{
                                        cell(row.id, r)
                                            ? cellText(
                                                  cell(row.id, r)!.result,
                                                  cell(row.id, r)!.mark,
                                              )
                                            : ''
                                    }}
                                    <span
                                        v-if="cell(row.id, r)?.pending"
                                        class="absolute top-1 right-1 size-1.5 animate-pulse rounded-full bg-gold"
                                        title="Not sent yet"
                                    />
                                </button>
                            </td>
                            <td class="px-2 text-right font-bold tabular">
                                {{ metres(places.get(row.id)?.best) }}
                            </td>
                            <td
                                class="px-3 text-right font-display text-lg font-bold text-gold tabular"
                            >
                                {{ places.get(row.id)?.place ?? '' }}
                            </td>
                        </tr>
                    </TransitionGroup>
                </table>
            </div>

            <ol v-else class="flex flex-col gap-2">
                <TransitionGroup
                    move-class="transition duration-500"
                    enter-active-class="transition duration-300"
                    enter-from-class="opacity-0"
                >
                    <li
                        v-for="row in pad.horizontalRanking.value"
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
                        <span class="min-w-0 flex-1 truncate font-semibold">{{
                            pad.athletes.value.get(Number(row.key))?.name
                        }}</span>
                        <span
                            v-if="row.status !== 'ranked'"
                            class="text-xs tracking-wider text-white/50 uppercase"
                            >{{
                                row.status === 'nm' ? 'No mark' : 'Not started'
                            }}</span
                        >
                        <span
                            v-else
                            class="font-display text-2xl font-bold tabular"
                            >{{ metres(row.best) }}</span
                        >
                    </li>
                </TransitionGroup>
            </ol>
        </section>

        <!-- Right: the entry panel (sticks to the bottom on phones). -->
        <section
            v-if="!readOnly && target"
            class="sticky bottom-0 z-10 -mx-4 flex flex-col gap-3 border-t border-white/10 bg-ink/95 p-4 backdrop-blur lg:top-20 lg:mx-0 lg:self-start lg:rounded-3xl lg:border"
        >
            <div
                class="flex h-20 items-center justify-end rounded-2xl border bg-black/40 px-4 font-display text-6xl font-bold tabular transition-colors"
                :class="
                    error
                        ? 'animate-[arena-shake_0.3s] border-bad'
                        : outOfRange
                          ? 'border-warning'
                          : 'border-white/10'
                "
            >
                <span :class="mark ? 'text-white' : 'text-white/25'">{{
                    mark || '0.00'
                }}</span>
                <span class="ml-1 text-2xl text-white/40">m</span>
            </div>
            <p v-if="error" class="-mt-1 text-sm text-red-300">{{ error }}</p>
            <p v-else-if="outOfRange" class="-mt-1 text-sm text-amber-300">
                Unusual for {{ settings.code }}: you will be asked to confirm.
            </p>

            <div v-if="settings.wind" class="flex items-center gap-2">
                <Wind class="size-5 text-white/50" />
                <button
                    type="button"
                    class="h-12 w-12 rounded-xl border border-white/15 text-xl font-bold hover:bg-white/10"
                    @click="toggleWindSign"
                >
                    ±
                </button>
                <input
                    v-model="wind"
                    inputmode="decimal"
                    placeholder="Wind +0.0"
                    class="h-12 min-w-0 flex-1 rounded-xl border border-white/15 bg-black/40 px-3 text-lg font-semibold text-white tabular placeholder:text-white/30 focus:border-gold focus:outline-none"
                />
                <span class="text-sm text-white/50">m/s</span>
            </div>

            <NumberPad ref="numberPad" v-model="mark" />

            <button
                type="button"
                class="flex h-16 items-center justify-center gap-2 rounded-2xl bg-gold font-display text-2xl font-bold text-ink uppercase shadow-lg shadow-gold/20 transition hover:brightness-110 active:scale-[0.98]"
                @click="saveMark"
            >
                <Check class="size-7" />
                {{ existing ? 'Correct mark' : 'Save mark' }}
            </button>
            <div class="grid grid-cols-3 gap-2">
                <button
                    type="button"
                    class="flex h-14 items-center justify-center gap-1 rounded-2xl bg-bad font-display text-xl font-bold text-white uppercase transition hover:bg-red-500 active:scale-95"
                    @click="save('X')"
                >
                    <X class="size-6" /> Foul
                </button>
                <button
                    type="button"
                    class="h-14 rounded-2xl border border-white/20 font-display text-xl font-bold uppercase transition hover:bg-white/10 active:scale-95"
                    @click="save('-')"
                >
                    – Pass
                </button>
                <button
                    type="button"
                    class="h-14 rounded-2xl border border-white/20 font-display text-xl font-bold text-white/80 uppercase transition hover:bg-white/10 active:scale-95"
                    @click="confirmRetire = true"
                >
                    Retire
                </button>
            </div>
            <button
                v-if="existing"
                type="button"
                class="flex h-12 items-center justify-center gap-2 rounded-2xl border border-bad/50 text-red-300 transition hover:bg-bad/15 active:scale-95"
                @click="confirmRemove = true"
            >
                <Trash2 class="size-4" /> Remove this attempt
            </button>
        </section>

        <PadConfirm
            v-model:open="confirmRange"
            :title="`${mark} m?`"
            :description="`That is outside the usual range for ${settings.code}. Save it anyway?`"
            confirm-label="Save mark"
            :danger="false"
            @confirm="save('mark')"
        />
        <PadConfirm
            v-model:open="confirmRetire"
            title="Retire athlete?"
            :description="`${athlete?.name ?? 'The athlete'} takes no more attempts in this flight.`"
            confirm-label="Retire"
            @confirm="save('r')"
        />
        <PadConfirm
            v-model:open="confirmRemove"
            title="Remove attempt?"
            :description="`Round ${target?.round} for ${athlete?.name ?? 'this athlete'} goes back to empty. The old entry stays in the history.`"
            confirm-label="Remove"
            @confirm="save('void')"
        />
    </div>
</template>
