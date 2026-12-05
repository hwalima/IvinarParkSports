<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    Camera,
    CheckCircle2,
    ClipboardCheck,
    Gavel,
    Hourglass,
    LockOpen,
    Megaphone,
    PenLine,
    Ruler,
    Send,
    Undo2,
    Wind,
} from '@lucide/vue';
import { useNow } from '@vueuse/core';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import type { ResultsUnit } from '@/components/results/types';
import { countdown, statusTone } from '@/components/results/types';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { metres } from '@/lib/judge/pad';
import type { Snapshot as FieldSnapshot } from '@/lib/judge/pad';
import { formatTime, ruleLabel } from '@/lib/judge/timing';
import type { TrackSnapshot } from '@/lib/judge/track';
import { pad as judgePad } from '@/routes/judge';
import { index as resultsIndex, transition } from '@/routes/results';
import { pad as trackPad } from '@/routes/track';

type FieldWithStandings = FieldSnapshot & {
    standings: {
        ranking: {
            key: number | string;
            place: number | null;
            best: number | null;
            status: string;
        }[];
    };
};

type Entry = {
    id: number;
    label: string;
    action: string | null;
    to: string | null;
    note: string | null;
    by: string;
    at: string | null;
};

const props = defineProps<{
    unit: ResultsUnit;
    snapshot: TrackSnapshot | FieldWithStandings;
    timeline: Entry[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Results desk', href: resultsIndex() }],
    },
});

const now = useNow({ interval: 1000 });

/* What the official can do -------------------------------------------- */

type Meta = {
    label: string;
    icon: Component;
    title: string;
    body: string;
    note?: 'required' | 'optional';
    primary?: boolean;
    danger?: boolean;
};

const ACTIONS: Record<string, Meta> = {
    sign: {
        label: 'Sign results',
        icon: PenLine,
        title: 'Sign these results?',
        body: 'They become official and the protest window opens.',
        note: 'optional',
        primary: true,
    },
    publish: {
        label: 'Publish',
        icon: Megaphone,
        title: 'Publish these results?',
        body: 'They go to the scoreboard and the public results.',
        primary: true,
    },
    finalise: {
        label: 'Close protest window',
        icon: CheckCircle2,
        title: 'Close the protest window now?',
        body: 'The results become final. No protest can be lodged after this.',
        note: 'optional',
    },
    finish: {
        label: 'Send to referee',
        icon: Send,
        title: 'Send to the referee?',
        body: 'The results become provisional. Officials can no longer change them.',
    },
    photo: {
        label: 'Call photo finish',
        icon: Camera,
        title: 'Wait for the photo finish?',
        body: 'Hand times stay as a backup until the photo finish arrives.',
    },
    protest: {
        label: 'Lodge protest',
        icon: Gavel,
        title: 'Lodge a protest',
        body: 'Who protests and about what. The results wait for the Jury of Appeal.',
        note: 'required',
        danger: true,
    },
    resolve: {
        label: 'Decide protest',
        icon: Gavel,
        title: 'Record the Jury’s decision',
        body: 'The results become final as they stand now. Reopen first if the decision changes them.',
        note: 'required',
        primary: true,
    },
    unsign: {
        label: 'Withdraw signature',
        icon: Undo2,
        title: 'Withdraw your signature?',
        body: 'The results go back to provisional.',
        note: 'optional',
        danger: true,
    },
    reopen: {
        label: 'Reopen for officials',
        icon: LockOpen,
        title: 'Reopen for officials?',
        body: 'Officials can change results again. Say why: it goes into the record.',
        note: 'required',
        danger: true,
    },
};

const actions = computed(() =>
    props.unit.actions
        .filter((a) => ACTIONS[a])
        .map((a) => ({ key: a, ...ACTIONS[a] }))
        .sort((a, b) => Number(!!b.primary) - Number(!!a.primary)),
);

const chosen = ref<(Meta & { key: string }) | null>(null);
const form = useForm({ action: '', note: '' });

function choose(action: Meta & { key: string }): void {
    chosen.value = action;
    form.clearErrors();
    form.action = action.key;
    form.note = '';
}

/** The lifecycle reports a wrong state under "status". */
const formError = computed(
    () => (form.errors as Record<string, string | undefined>).status,
);

function submit(): void {
    form.post(transition.url(props.unit.id), {
        preserveScroll: true,
        onSuccess: () => (chosen.value = null),
    });
}

/* Results table --------------------------------------------------------- */

const isTrack = computed(() => props.unit.kind === 'track');
const track = computed(() => props.snapshot as TrackSnapshot);
const field = computed(() => props.snapshot as FieldWithStandings);

const names = computed(
    () =>
        new Map(
            props.snapshot.athletes.map((a) => [
                String(a.id),
                { name: a.name, school: a.school, bib: a.bib },
            ]),
        ),
);

const rows = computed(() =>
    isTrack.value
        ? track.value.results.map((r) => ({
              key: String(r.athlete),
              place: r.place,
              lane: r.lane,
              mark:
                  r.status === 'ok'
                      ? r.time === null
                          ? '—'
                          : formatTime(r.time)
                      : r.status.toUpperCase(),
              extra:
                  r.status === 'dq'
                      ? (r.dq_rule ?? '')
                      : r.manual
                        ? 'Set by hand'
                        : r.time !== null
                          ? ruleLabel[r.rule]
                          : '',
              warned: r.warned,
              dim: r.status !== 'ok',
          }))
        : (field.value.standings?.ranking ?? []).map((r) => ({
              key: String(r.key),
              place: r.place,
              lane: null,
              mark:
                  r.status === 'ranked'
                      ? metres(r.best)
                      : r.status.toUpperCase(),
              extra: '',
              warned: false,
              dim: r.status !== 'ranked',
          })),
);

const padLink = computed(() =>
    isTrack.value ? trackPad([props.unit.id, 'desk']) : judgePad(props.unit.id),
);

function when(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleString([], {
              day: 'numeric',
              month: 'short',
              hour: '2-digit',
              minute: '2-digit',
          })
        : '';
}

const STAGES = [
    { key: 'in_progress', label: 'In progress' },
    { key: 'provisional', label: 'Provisional' },
    { key: 'official', label: 'Official' },
    { key: 'final', label: 'Final' },
    { key: 'published', label: 'Published' },
];
const stage = computed(() => {
    const map: Record<string, number> = {
        awaiting_photo_finish: 0,
        under_protest: 2,
    };
    const index = STAGES.findIndex((s) => s.key === props.unit.status);

    return index >= 0 ? index : (map[props.unit.status] ?? 0);
});
</script>

<template>
    <Head :title="`${unit.title} · ${unit.label}`" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            :eyebrow="unit.event.name"
            :title="unit.title"
            :description="unit.label"
        >
            <template #actions>
                <Link
                    :href="padLink"
                    class="inline-flex h-10 items-center gap-2 rounded-xl border px-4 text-sm font-semibold transition hover:border-gold hover:bg-gold/10"
                >
                    <component
                        :is="isTrack ? ClipboardCheck : Ruler"
                        class="size-4"
                    />
                    {{ isTrack ? 'Timing desk' : 'Judge pad' }}
                </Link>
            </template>
        </PageHeader>

        <!-- Where the results stand. -->
        <section
            class="flex animate-rise flex-col gap-4 rounded-2xl border bg-card p-4 [--i:1] md:p-5"
        >
            <ol class="grid grid-cols-5 gap-1.5">
                <li
                    v-for="(s, i) in STAGES"
                    :key="s.key"
                    class="flex flex-col gap-1.5"
                >
                    <div
                        class="h-1.5 rounded-full transition-colors duration-700"
                        :class="
                            i < stage
                                ? 'bg-ok'
                                : i === stage
                                  ? unit.status === 'under_protest'
                                      ? 'bg-bad'
                                      : 'bg-gold'
                                  : 'bg-muted'
                        "
                    />
                    <span
                        class="truncate text-[11px] font-medium sm:text-xs"
                        :class="
                            i <= stage
                                ? 'text-foreground'
                                : 'text-muted-foreground'
                        "
                        >{{ s.label }}</span
                    >
                </li>
            </ol>

            <div class="flex flex-wrap items-center gap-3">
                <span
                    class="rounded-full px-3 py-1 text-sm font-semibold"
                    :class="statusTone[unit.status] ?? 'bg-muted'"
                    >{{ unit.status_label }}</span
                >
                <span
                    v-if="unit.signed_by"
                    class="text-sm text-muted-foreground"
                    >Signed by {{ unit.signed_by }}
                    {{ when(unit.signed_at) }}</span
                >
                <span
                    v-if="unit.status === 'official' && unit.protest_until"
                    class="flex items-center gap-1.5 rounded-full bg-muted px-3 py-1 text-sm font-semibold tabular"
                >
                    <Hourglass class="size-4 text-gold" />
                    Protests: {{ countdown(unit.protest_until, now) }}
                </span>
                <span
                    v-if="unit.published_at"
                    class="text-sm text-muted-foreground"
                    >Published {{ when(unit.published_at) }}</span
                >
            </div>

            <div v-if="actions.length" class="flex flex-wrap gap-2">
                <Button
                    v-for="action in actions"
                    :key="action.key"
                    :variant="
                        action.primary
                            ? 'default'
                            : action.danger
                              ? 'outline'
                              : 'secondary'
                    "
                    class="h-11 gap-2 rounded-xl transition active:scale-95"
                    :class="action.danger ? 'text-bad hover:text-bad' : ''"
                    @click="choose(action)"
                >
                    <component :is="action.icon" class="size-4" />
                    {{ action.label }}
                </Button>
            </div>
            <p v-else class="text-sm text-muted-foreground">
                Nothing for you to do here right now.
            </p>
        </section>

        <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
            <!-- Results -->
            <section
                class="flex animate-rise flex-col overflow-hidden rounded-2xl border bg-card [--i:2]"
            >
                <div
                    class="flex items-center gap-3 border-b bg-ink track-lines px-4 py-3 text-white"
                >
                    <h2
                        class="flex-1 font-display text-xl font-bold tracking-wide uppercase"
                    >
                        Results
                    </h2>
                    <span
                        v-if="isTrack && track.wind"
                        class="flex items-center gap-1.5 text-sm"
                        ><Wind class="size-4 text-gold" />{{
                            track.wind
                        }}
                        m/s</span
                    >
                </div>
                <div
                    v-if="rows.length === 0"
                    class="p-8 text-center text-muted-foreground"
                >
                    No results yet.
                </div>
                <ol v-else class="divide-y">
                    <li
                        v-for="(row, i) in rows"
                        :key="row.key"
                        class="flex animate-rise items-center gap-3 px-4 py-3"
                        :style="{ '--i': Math.min(i + 3, 12) }"
                        :class="row.dim ? 'opacity-60' : ''"
                    >
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl font-display text-xl font-bold"
                            :class="
                                row.place === 1
                                    ? 'bg-gold text-ink'
                                    : row.place
                                      ? 'bg-muted'
                                      : 'text-muted-foreground'
                            "
                            >{{ row.place ?? '–' }}</span
                        >
                        <span
                            v-if="isTrack"
                            class="hidden w-12 text-center text-xs text-muted-foreground sm:block"
                            >{{ row.lane ? `Lane ${row.lane}` : '' }}</span
                        >
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <span
                                    v-if="names.get(row.key)?.bib"
                                    class="rounded bg-muted px-1.5 text-xs tabular"
                                    >{{ names.get(row.key)?.bib }}</span
                                >
                                <span class="truncate font-semibold">{{
                                    names.get(row.key)?.name
                                }}</span>
                                <span
                                    v-if="row.warned"
                                    class="h-4 w-3 shrink-0 rounded-sm bg-amber-400"
                                    title="Warning card"
                                />
                            </div>
                            <div class="truncate text-xs text-muted-foreground">
                                {{ names.get(row.key)?.school }}
                            </div>
                        </div>
                        <div class="text-right">
                            <div
                                class="font-display text-2xl leading-none font-bold tabular"
                            >
                                {{ row.mark }}
                            </div>
                            <div
                                v-if="row.extra"
                                class="pt-0.5 text-[11px] text-muted-foreground"
                            >
                                {{ row.extra }}
                            </div>
                        </div>
                    </li>
                </ol>
            </section>

            <!-- Record -->
            <section
                class="flex h-fit animate-rise flex-col gap-3 rounded-2xl border bg-card p-4 [--i:3]"
            >
                <h2
                    class="text-xs font-semibold tracking-[0.2em] text-muted-foreground uppercase"
                >
                    Record
                </h2>
                <ol
                    v-if="timeline.length"
                    class="relative flex flex-col gap-4 border-l pl-4"
                >
                    <li
                        v-for="entry in timeline"
                        :key="entry.id"
                        class="relative"
                    >
                        <span
                            class="absolute top-1.5 -left-[21px] size-2.5 rounded-full ring-4 ring-card"
                            :class="
                                entry.action === 'protest'
                                    ? 'bg-bad'
                                    : entry.action === 'publish'
                                      ? 'bg-ok'
                                      : 'bg-gold'
                            "
                        />
                        <div class="text-sm font-semibold">
                            {{ entry.label }}
                        </div>
                        <div class="text-xs text-muted-foreground">
                            {{ entry.by }} · {{ when(entry.at) }}
                        </div>
                        <div
                            v-if="entry.note"
                            class="mt-1 rounded-lg bg-muted px-2.5 py-1.5 text-sm"
                        >
                            {{ entry.note }}
                        </div>
                    </li>
                </ol>
                <p v-else class="text-sm text-muted-foreground">Nothing yet.</p>
            </section>
        </div>

        <Dialog
            :open="chosen !== null"
            @update:open="(open) => !open && (chosen = null)"
        >
            <DialogContent v-if="chosen" class="sm:max-w-md">
                <DialogTitle>{{ chosen.title }}</DialogTitle>
                <DialogDescription>{{ chosen.body }}</DialogDescription>
                <form class="flex flex-col gap-3" @submit.prevent="submit">
                    <label
                        v-if="chosen.note"
                        class="flex flex-col gap-1.5 text-sm font-medium"
                    >
                        {{
                            chosen.note === 'required'
                                ? 'Reason'
                                : 'Note (optional)'
                        }}
                        <textarea
                            v-model="form.note"
                            v-focus
                            rows="3"
                            maxlength="500"
                            class="rounded-xl border bg-background px-3 py-2 text-sm outline-none focus:border-gold focus:ring-2 focus:ring-gold/30"
                            :placeholder="
                                chosen.key === 'protest'
                                    ? 'Team manager of …, about lane …'
                                    : ''
                            "
                        />
                    </label>
                    <p
                        v-if="form.errors.note || formError"
                        class="text-sm text-bad"
                    >
                        {{ form.errors.note ?? formError }}
                    </p>
                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="ghost"
                            @click="chosen = null"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="form.processing"
                            :variant="chosen.danger ? 'destructive' : 'default'"
                        >
                            {{ chosen.label }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
