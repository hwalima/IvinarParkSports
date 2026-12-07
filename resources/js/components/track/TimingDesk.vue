<script setup lang="ts">
import {
    ArrowDown,
    ArrowUp,
    ListOrdered,
    Plus,
    Undo2,
    Wind,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import type { TrackStatus } from '@/lib/judge/timing';
import { formatTime, parseTime, ruleLabel } from '@/lib/judge/timing';
import type { ResultRow, TrackPad } from '@/lib/judge/track';

/**
 * The Chief Timekeeper's desk (blueprint 05 §7): every watch per lane, the
 * official time the rule gives, codes, wind and the finishing order. When it
 * all checks out, the heat goes to the Track Referee.
 */
const props = defineProps<{ pad: TrackPad; readOnly: boolean }>();

const mode = computed(() => props.pad.settings.value.mode);
const athletes = computed(() => props.pad.athletes.value);

const startedAt = computed(() => {
    const start = props.pad.start.value;

    return start
        ? new Date(start.at).toLocaleTimeString([], {
              hour: '2-digit',
              minute: '2-digit',
              second: '2-digit',
          })
        : null;
});

/* Wind ------------------------------------------------------------- */

const windText = ref(props.pad.wind.value ?? '');
watch(
    () => props.pad.wind.value,
    (next) => (windText.value = next ?? ''),
);

async function saveWind(): Promise<void> {
    const value = windText.value.trim().replace(',', '.');
    if (value !== '' && !/^[+-]?\d{1,2}(\.\d)?$/.test(value)) {
        toast.error('Wind must look like +1.2 or -0.4.');

        return;
    }
    if (value === (props.pad.wind.value ?? '')) {
        return;
    }
    await props.pad.setWind(value);
}

const assisted = computed(() => Number(props.pad.wind.value ?? 0) > 2);

/* Finishing order ---------------------------------------------------- */

const order = computed(() => props.pad.finish.value);
const unplaced = computed(() =>
    props.pad.snap.value.athletes.filter(
        (a) =>
            !order.value.includes(a.id) &&
            props.pad.performances.value.get(a.id)?.status !== 'dns',
    ),
);

async function move(index: number, by: number): Promise<void> {
    const next = [...order.value];
    const [item] = next.splice(index, 1);
    next.splice(Math.max(0, Math.min(next.length, index + by)), 0, item);
    await props.pad.setFinish(next);
}

async function add(id: number): Promise<void> {
    await props.pad.setFinish([...order.value, id]);
}

async function remove(id: number): Promise<void> {
    await props.pad.setFinish(order.value.filter((x) => x !== id));
}

async function fromTimes(): Promise<void> {
    const ranked = props.pad.results.value
        .filter((row) => row.status === 'ok' && row.time !== null)
        .map((row) => row.athlete);
    await props.pad.setFinish(ranked);
    toast.success('Finishing order set from the times.');
}

/* One athlete's result ----------------------------------------------- */

const editing = ref<ResultRow | null>(null);
const form = ref({
    status: 'ok' as TrackStatus,
    dq_rule: '',
    warned: false,
    time: '',
});

const RULES = [
    { code: 'TR16.8', label: 'False start' },
    { code: 'TR17.3', label: 'Out of lane' },
    { code: 'TR22.6', label: 'Hurdle' },
    { code: 'TR24.19', label: 'Relay zone' },
    { code: 'TR17.1', label: 'Obstruction' },
];

function edit(row: ResultRow): void {
    editing.value = row;
    form.value = {
        status: row.status,
        dq_rule: row.dq_rule ?? '',
        warned: row.warned,
        time: row.manual && row.time !== null ? formatTime(row.time, 2) : '',
    };
}

async function saveEdit(): Promise<void> {
    if (!editing.value) {
        return;
    }
    const time = form.value.time.trim();
    if (time !== '' && parseTime(time) === null) {
        toast.error('Type the time like 12.4 or 2:05.1.');

        return;
    }
    await props.pad.setAthlete(editing.value.athlete, {
        status: form.value.status,
        dq_rule: form.value.status === 'dq' ? form.value.dq_rule || null : null,
        warned: form.value.warned,
        time: time === '' ? null : time,
    });
    editing.value = null;
}

const statuses: { value: TrackStatus; label: string }[] = [
    { value: 'ok', label: 'Finished' },
    { value: 'dns', label: 'DNS' },
    { value: 'dnf', label: 'DNF' },
    { value: 'dq', label: 'DQ' },
];

const ruleTone: Record<string, string> = {
    agree: 'text-green-300',
    majority: 'text-green-300',
    single: 'text-amber-200',
    slower: 'text-amber-200',
    middle: 'text-amber-200',
    none: 'text-white/40',
};
</script>

<template>
    <div class="grid gap-4 xl:grid-cols-[1fr_22rem]">
        <section class="flex min-w-0 flex-col gap-3">
            <div
                class="flex flex-wrap items-center gap-3 rounded-2xl border border-white/10 bg-white/[0.04] p-3 text-sm"
            >
                <div>
                    <div
                        class="text-[10px] tracking-[0.2em] text-white/50 uppercase"
                    >
                        Start
                    </div>
                    <div class="font-semibold tabular">
                        {{ startedAt ?? 'Not started' }}
                        <span
                            v-if="pad.recalls.value"
                            class="ml-1 text-xs font-normal text-white/50"
                            >· {{ pad.recalls.value }} recall{{
                                pad.recalls.value === 1 ? '' : 's'
                            }}</span
                        >
                    </div>
                </div>
                <div class="h-8 w-px bg-white/10" />
                <div>
                    <div
                        class="text-[10px] tracking-[0.2em] text-white/50 uppercase"
                    >
                        Timed by
                    </div>
                    <div class="font-semibold">
                        {{ mode === 'lane' ? 'Lane' : 'Finishing place' }} ·
                        {{ pad.settings.value.watches }}
                        {{
                            pad.settings.value.watches === 1
                                ? 'watch'
                                : 'watches'
                        }}
                    </div>
                </div>
                <label
                    v-if="pad.settings.value.wind"
                    class="ml-auto flex items-center gap-2"
                >
                    <Wind class="size-4 text-white/50" />
                    <input
                        v-model="windText"
                        :disabled="readOnly"
                        inputmode="decimal"
                        placeholder="+0.0"
                        class="h-11 w-24 rounded-xl border bg-white/5 text-center font-semibold tabular outline-none focus:border-gold"
                        :class="
                            assisted ? 'border-amber-400' : 'border-white/15'
                        "
                        @blur="saveWind"
                        @keydown.enter="
                            ($event.target as HTMLInputElement).blur()
                        "
                    />
                    <span class="text-xs text-white/50">m/s</span>
                    <span
                        v-if="assisted"
                        class="rounded-full bg-amber-400/20 px-2 py-0.5 text-xs font-semibold text-amber-200"
                        >Wind-assisted</span
                    >
                </label>
            </div>

            <TransitionGroup
                tag="div"
                class="flex flex-col gap-2"
                move-class="transition duration-500"
            >
                <button
                    v-for="row in pad.results.value"
                    :key="row.athlete"
                    type="button"
                    :disabled="readOnly"
                    class="grid grid-cols-[3rem_1fr_auto] items-center gap-3 rounded-2xl border border-white/10 bg-white/[0.03] p-3 text-left transition enabled:hover:bg-white/[0.07] sm:grid-cols-[3rem_2.5rem_1fr_auto_7rem]"
                    @click="edit(row)"
                >
                    <div
                        class="grid size-12 place-items-center rounded-xl font-display text-2xl font-bold"
                        :class="
                            row.place === 1
                                ? 'bg-gold text-ink'
                                : row.place
                                  ? 'bg-white/10'
                                  : 'bg-transparent text-white/30'
                        "
                    >
                        {{ row.place ?? '–' }}
                    </div>
                    <div
                        class="hidden text-center font-display text-xl text-white/50 sm:block"
                    >
                        {{ row.lane ?? '' }}
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span
                                v-if="athletes.get(row.athlete)?.bib"
                                class="rounded bg-white/10 px-1.5 text-xs text-white/70 tabular"
                                >{{ athletes.get(row.athlete)?.bib }}</span
                            >
                            <span class="truncate font-semibold">{{
                                athletes.get(row.athlete)?.name
                            }}</span>
                            <span
                                v-if="row.warned"
                                class="h-5 w-3.5 shrink-0 rounded-sm bg-amber-400"
                                title="Warning card"
                            />
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 pt-1">
                            <span
                                v-for="(w, i) in row.watches"
                                :key="i"
                                class="rounded-md px-1.5 py-0.5 text-xs tabular"
                                :class="
                                    w === null
                                        ? 'bg-white/5 text-white/30'
                                        : 'bg-white/10 text-white/80'
                                "
                                :title="
                                    w === null
                                        ? 'No time'
                                        : `${formatTime(w, 2)} on watch ${i + 1}`
                                "
                                >W{{ i + 1 }}
                                {{ w === null ? '–' : formatTime(w, 2) }}</span
                            >
                            <span
                                v-if="mode === 'place' && row.target === null"
                                class="text-xs text-amber-200"
                                >Not in the finishing order</span
                            >
                        </div>
                    </div>
                    <div
                        class="hidden text-right text-xs sm:block"
                        :class="row.manual ? 'text-info' : ruleTone[row.rule]"
                    >
                        {{ row.manual ? 'Set by hand' : ruleLabel[row.rule] }}
                    </div>
                    <div class="text-right">
                        <div
                            v-if="row.status !== 'ok'"
                            class="inline-block rounded-full px-2.5 py-1 text-sm font-bold uppercase"
                            :class="
                                row.status === 'dq'
                                    ? 'bg-bad text-white'
                                    : 'bg-white/15'
                            "
                        >
                            {{ row.status }}
                            <span
                                v-if="row.dq_rule"
                                class="font-normal normal-case opacity-80"
                                >{{ row.dq_rule }}</span
                            >
                        </div>
                        <div
                            v-else
                            class="font-display text-3xl leading-none font-bold tabular"
                            :class="row.time === null ? 'text-white/25' : ''"
                        >
                            {{ row.time === null ? '—' : formatTime(row.time) }}
                        </div>
                    </div>
                </button>
            </TransitionGroup>
        </section>

        <aside
            class="flex h-fit flex-col gap-3 rounded-2xl border border-white/10 bg-white/[0.04] p-3 xl:sticky xl:top-20"
        >
            <div class="flex items-center gap-2">
                <ListOrdered class="size-5 text-gold" />
                <h2
                    class="flex-1 font-display text-xl font-bold tracking-wide uppercase"
                >
                    Finishing order
                </h2>
                <button
                    type="button"
                    :disabled="readOnly"
                    class="h-9 rounded-full border border-white/15 px-3 text-xs font-semibold transition hover:bg-white/10 disabled:opacity-30"
                    @click="fromTimes"
                >
                    From times
                </button>
            </div>
            <p class="text-xs text-white/50">
                {{
                    mode === 'place'
                        ? 'From the place judges. It decides whose time each place watch belongs to.'
                        : 'From the place judges. It splits athletes with the same time.'
                }}
            </p>
            <TransitionGroup
                tag="ol"
                class="flex flex-col gap-1.5"
                move-class="transition duration-300"
            >
                <li
                    v-for="(id, i) in order"
                    :key="id"
                    class="flex items-center gap-2 rounded-xl bg-white/[0.06] p-1.5"
                >
                    <span
                        class="grid size-9 shrink-0 place-items-center rounded-lg bg-white/10 font-display text-lg font-bold"
                        >{{ i + 1 }}</span
                    >
                    <span
                        class="min-w-0 flex-1 truncate text-sm font-semibold"
                        >{{ athletes.get(id)?.name }}</span
                    >
                    <button
                        type="button"
                        :disabled="readOnly || i === 0"
                        class="grid size-9 place-items-center rounded-lg transition hover:bg-white/10 disabled:opacity-20"
                        aria-label="Move up"
                        @click="move(i, -1)"
                    >
                        <ArrowUp class="size-4" />
                    </button>
                    <button
                        type="button"
                        :disabled="readOnly || i === order.length - 1"
                        class="grid size-9 place-items-center rounded-lg transition hover:bg-white/10 disabled:opacity-20"
                        aria-label="Move down"
                        @click="move(i, 1)"
                    >
                        <ArrowDown class="size-4" />
                    </button>
                    <button
                        type="button"
                        :disabled="readOnly"
                        class="grid size-9 place-items-center rounded-lg text-white/50 transition hover:bg-bad/20 hover:text-red-300 disabled:opacity-20"
                        aria-label="Take out of the order"
                        @click="remove(id)"
                    >
                        <X class="size-4" />
                    </button>
                </li>
            </TransitionGroup>
            <div v-if="unplaced.length" class="flex flex-col gap-1.5">
                <div
                    class="pt-1 text-[10px] tracking-[0.2em] text-white/40 uppercase"
                >
                    Not placed yet
                </div>
                <button
                    v-for="athlete in unplaced"
                    :key="athlete.id"
                    type="button"
                    :disabled="readOnly"
                    class="flex items-center gap-2 rounded-xl border border-dashed border-white/15 p-2 text-left text-sm transition hover:border-gold/60 hover:bg-white/5 disabled:opacity-40"
                    @click="add(athlete.id)"
                >
                    <Plus class="size-4 text-gold" />
                    <span class="truncate">{{ athlete.name }}</span>
                    <span
                        v-if="athlete.lane"
                        class="ml-auto text-xs text-white/40"
                        >Lane {{ athlete.lane }}</span
                    >
                </button>
            </div>
        </aside>

        <Dialog
            :open="editing !== null"
            @update:open="(open) => !open && (editing = null)"
        >
            <DialogContent
                v-if="editing"
                class="dark border-white/10 bg-ink-800 text-white sm:max-w-md"
            >
                <DialogTitle
                    class="font-display text-2xl font-bold tracking-wide uppercase"
                >
                    {{ athletes.get(editing.athlete)?.name }}
                </DialogTitle>
                <DialogDescription class="text-white/60">
                    <template v-if="editing.lane"
                        >Lane {{ editing.lane }} ·
                    </template>
                    Watches give
                    {{
                        editing.hand === null
                            ? 'no time yet'
                            : formatTime(editing.hand)
                    }}
                    ({{ ruleLabel[editing.rule].toLowerCase() }}).
                </DialogDescription>
                <form class="flex flex-col gap-4" @submit.prevent="saveEdit">
                    <div class="grid grid-cols-4 gap-2">
                        <button
                            v-for="option in statuses"
                            :key="option.value"
                            type="button"
                            class="h-12 rounded-xl border text-sm font-bold transition active:scale-95"
                            :class="
                                form.status === option.value
                                    ? option.value === 'dq'
                                        ? 'border-bad bg-bad text-white'
                                        : 'border-white bg-white text-ink'
                                    : 'border-white/15 hover:bg-white/10'
                            "
                            @click="form.status = option.value"
                        >
                            {{ option.label }}
                        </button>
                    </div>

                    <div
                        v-if="form.status === 'dq'"
                        class="flex flex-col gap-2"
                    >
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="rule in RULES"
                                :key="rule.code"
                                type="button"
                                class="rounded-full border px-3 py-1.5 text-xs font-semibold transition"
                                :class="
                                    form.dq_rule === rule.code
                                        ? 'border-bad bg-bad/20 text-red-200'
                                        : 'border-white/15 hover:bg-white/10'
                                "
                                @click="form.dq_rule = rule.code"
                            >
                                {{ rule.label }} · {{ rule.code }}
                            </button>
                        </div>
                        <input
                            v-model="form.dq_rule"
                            maxlength="32"
                            placeholder="Rule, like TR17.3"
                            class="h-12 rounded-xl border border-white/15 bg-white/5 px-3 outline-none focus:border-gold"
                        />
                    </div>

                    <label
                        v-if="form.status === 'ok'"
                        class="flex flex-col gap-1.5 text-sm text-white/60"
                    >
                        Time set by hand (leave empty to use the watches)
                        <div class="flex gap-2">
                            <input
                                v-model="form.time"
                                inputmode="decimal"
                                placeholder="12.4"
                                class="h-12 flex-1 rounded-xl border border-white/15 bg-white/5 px-3 font-display text-2xl font-bold text-white tabular outline-none focus:border-gold"
                            />
                            <button
                                v-if="form.time"
                                type="button"
                                class="grid size-12 place-items-center rounded-xl border border-white/15 transition hover:bg-white/10"
                                aria-label="Use the watches"
                                @click="form.time = ''"
                            >
                                <Undo2 class="size-5" />
                            </button>
                        </div>
                    </label>

                    <label
                        class="flex h-12 items-center gap-3 rounded-xl border border-white/10 px-3 text-sm"
                    >
                        <input
                            v-model="form.warned"
                            type="checkbox"
                            class="size-5 accent-amber-400"
                        />
                        Warning card (false start)
                    </label>

                    <button
                        type="submit"
                        class="h-14 rounded-2xl bg-gold font-bold text-ink transition active:scale-95"
                    >
                        Save
                    </button>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
