<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Check,
    CircleAlert,
    Download,
    FileSpreadsheet,
    Lock,
    RotateCcw,
    Upload,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { entries as entriesPage } from '@/routes/events';
import { importMethod } from '@/routes/events/entries';
import {
    preview as previewRoute,
    store,
    template,
} from '@/routes/events/entries/import';
import type { CompetitionEvent, EntryImportRow } from '@/types/arena';

const props = defineProps<{
    event: CompetitionEvent;
    preview: {
        token: string;
        file_name: string;
        rows: EntryImportRow[];
        counts: { ok: number; error: number };
    } | null;
    maxRows: number;
    itemCount: number;
}>();

defineOptions({
    layout: (props: { event: CompetitionEvent }) => ({
        breadcrumbs: [
            { title: 'Entries', href: entriesPage(props.event.id) },
            { title: 'Import', href: importMethod(props.event.id) },
        ],
    }),
});

const step = computed(() => (props.preview ? 2 : 1));
const steps = ['Upload', 'Review', 'Done'];

/* ---------- upload ---------- */
const fileInput = ref<HTMLInputElement | null>(null);
const fileName = ref<string | null>(null);
const dragging = ref(false);

function onFile(event: Event): void {
    fileName.value =
        (event.target as HTMLInputElement).files?.[0]?.name ?? null;
}

function onDrop(event: DragEvent): void {
    dragging.value = false;
    const file = event.dataTransfer?.files?.[0];

    if (file && fileInput.value) {
        const transfer = new DataTransfer();
        transfer.items.add(file);
        fileInput.value.files = transfer.files;
        fileName.value = file.name;
    }
}

/* ---------- review ---------- */
const filter = ref<'all' | EntryImportRow['status']>('all');

const statusTabs = computed(() => [
    {
        value: 'all' as const,
        label: 'All',
        count: props.preview?.rows.length ?? 0,
    },
    { value: 'ok' as const, label: 'Ready', count: props.preview?.counts.ok },
    {
        value: 'error' as const,
        label: 'Problems',
        count: props.preview?.counts.error,
    },
]);

const rows = computed(() =>
    (props.preview?.rows ?? []).filter(
        (row) => filter.value === 'all' || row.status === filter.value,
    ),
);
</script>

<template>
    <Head :title="`Import entries · ${event.name}`" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            :eyebrow="event.name"
            title="Import entries"
            description="Enter a whole team from one sheet. Every row is checked against age groups and entry limits before anything is saved."
        >
            <template #actions>
                <Button variant="ghost" as-child>
                    <Link prefetch :href="entriesPage(event.id)"
                        ><ArrowLeft class="size-4" /> Entries</Link
                    >
                </Button>
            </template>
        </PageHeader>

        <div
            v-if="event.entries_locked"
            class="flex animate-rise items-center gap-3 rounded-2xl border border-warning/50 bg-warning/5 p-4 text-sm"
        >
            <Lock class="size-5 shrink-0 text-warning" />
            Entries are closed. Imported entries will be marked as late changes.
        </div>

        <!-- Stepper -->
        <ol class="flex animate-rise items-center gap-2 [--i:1]">
            <template v-for="(label, i) in steps" :key="label">
                <li class="flex items-center gap-2">
                    <span
                        :class="
                            cn(
                                'grid size-8 place-items-center rounded-full text-sm font-bold transition-all duration-500',
                                i + 1 < step && 'bg-ok text-white',
                                i + 1 === step &&
                                    'scale-110 bg-gold text-ink shadow-[0_0_0_4px] shadow-gold/25',
                                i + 1 > step &&
                                    'bg-muted text-muted-foreground',
                            )
                        "
                    >
                        <Check v-if="i + 1 < step" class="size-4" />
                        <template v-else>{{ i + 1 }}</template>
                    </span>
                    <span
                        :class="
                            cn(
                                'text-sm font-medium',
                                i + 1 > step && 'text-muted-foreground',
                            )
                        "
                        >{{ label }}</span
                    >
                </li>
                <li
                    v-if="i < steps.length - 1"
                    class="h-0.5 max-w-24 flex-1 overflow-hidden rounded bg-muted"
                    aria-hidden="true"
                >
                    <span
                        class="block h-full bg-ok transition-all duration-700"
                        :style="{ width: i + 1 < step ? '100%' : '0%' }"
                    />
                </li>
            </template>
        </ol>

        <Transition
            mode="out-in"
            enter-active-class="transition duration-400 ease-out"
            enter-from-class="opacity-0 translate-y-3"
            leave-active-class="transition duration-150"
            leave-to-class="opacity-0"
        >
            <!-- Step 1: upload -->
            <div v-if="!preview" key="upload" class="grid gap-6 lg:grid-cols-3">
                <Form
                    v-bind="previewRoute.form(event.id)"
                    class="grid gap-4 lg:col-span-2"
                    v-slot="{ errors, processing }"
                >
                    <label
                        :class="
                            cn(
                                'group relative flex cursor-pointer flex-col items-center justify-center gap-3 overflow-hidden rounded-2xl border-2 border-dashed px-6 py-14 text-center transition-all duration-300',
                                dragging
                                    ? 'scale-[1.01] border-gold bg-gold/10'
                                    : 'hover:border-gold/70 hover:bg-muted/50',
                                errors.file && 'border-destructive/60',
                            )
                        "
                        @dragover.prevent="dragging = true"
                        @dragleave="dragging = false"
                        @drop.prevent="onDrop"
                    >
                        <span
                            class="grid size-16 place-items-center rounded-2xl bg-ink text-gold transition-transform duration-500 group-hover:-translate-y-1 group-hover:rotate-3"
                        >
                            <FileSpreadsheet v-if="fileName" class="size-7" />
                            <Upload v-else class="size-7" />
                        </span>
                        <span v-if="fileName" class="font-medium">{{
                            fileName
                        }}</span>
                        <span v-else class="font-medium"
                            >Drop the Excel or CSV file here, or click to
                            choose</span
                        >
                        <span class="text-sm text-muted-foreground"
                            >Up to {{ maxRows }} rows and 5 MB per file</span
                        >
                        <input
                            ref="fileInput"
                            type="file"
                            name="file"
                            accept=".xlsx,.csv"
                            class="sr-only"
                            @change="onFile"
                        />
                    </label>
                    <InputError :message="errors.file" />

                    <div class="flex justify-end">
                        <Button
                            type="submit"
                            size="lg"
                            :disabled="processing || !fileName || !itemCount"
                        >
                            <Spinner v-if="processing" />
                            Check the file
                        </Button>
                    </div>
                </Form>

                <aside
                    class="relative overflow-hidden rounded-2xl bg-ink p-5 text-white"
                >
                    <span
                        class="absolute inset-0 gold-sheen"
                        aria-hidden="true"
                    />
                    <div class="relative grid gap-3">
                        <h2
                            class="font-display text-xl font-bold tracking-wide text-gold uppercase"
                        >
                            The layout
                        </h2>
                        <p class="text-sm text-white/75">
                            One row per athlete per event:
                        </p>
                        <ul class="grid gap-1.5 text-sm">
                            <li>
                                <span class="font-semibold"
                                    >Athlete number</span
                                >
                                <span class="text-white/60">
                                    (or first name, surname, date of birth and
                                    school)</span
                                >
                            </li>
                            <li>
                                <span class="font-semibold">Event</span>
                                <span class="text-white/60">
                                    (code like 100, LJ, SP or the name)</span
                                >
                            </li>
                            <li>
                                <span class="font-semibold">Age group</span>
                                <span class="text-white/60">
                                    (optional, worked out from the birth
                                    date)</span
                                >
                            </li>
                            <li>
                                <span class="font-semibold">Seed mark</span>
                                <span class="text-white/60">
                                    (optional: 12.45, 2:05.30 or 5.42)</span
                                >
                            </li>
                        </ul>
                        <p class="text-xs text-white/60">
                            The template's second sheet lists every event on
                            this programme.
                        </p>
                        <Button variant="secondary" class="mt-2" as-child>
                            <a :href="template(event.id).url"
                                ><Download class="size-4" /> Download
                                template</a
                            >
                        </Button>
                    </div>
                </aside>
            </div>

            <!-- Step 2: review -->
            <div v-else key="review" class="grid gap-5">
                <div class="grid grid-cols-2 gap-3">
                    <div class="rounded-2xl border p-4">
                        <div
                            class="font-display text-4xl font-bold text-ok tabular"
                        >
                            {{ preview.counts.ok }}
                        </div>
                        <div class="text-sm text-muted-foreground">
                            ready to enter
                        </div>
                    </div>
                    <div class="rounded-2xl border p-4">
                        <div
                            class="font-display text-4xl font-bold text-destructive tabular"
                        >
                            {{ preview.counts.error }}
                        </div>
                        <div class="text-sm text-muted-foreground">
                            need fixing
                        </div>
                    </div>
                </div>

                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <SegmentedControl
                        v-model="filter"
                        :options="statusTabs"
                        label="Show rows"
                    />
                    <span
                        class="inline-flex items-center gap-2 text-sm text-muted-foreground"
                    >
                        <FileSpreadsheet class="size-4" />
                        {{ preview.file_name }}
                    </span>
                </div>

                <div class="overflow-x-auto rounded-2xl border">
                    <table class="w-full min-w-[680px] text-sm">
                        <thead
                            class="bg-muted/60 text-left text-xs tracking-wider text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-3 py-2.5 font-semibold">Row</th>
                                <th class="px-3 py-2.5 font-semibold">
                                    Athlete
                                </th>
                                <th class="px-3 py-2.5 font-semibold">Event</th>
                                <th class="px-3 py-2.5 font-semibold">Seed</th>
                                <th class="px-3 py-2.5 font-semibold">
                                    Status
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in rows"
                                :key="row.line"
                                class="border-t align-top transition-colors hover:bg-muted/30"
                            >
                                <td
                                    class="px-3 py-2.5 text-muted-foreground tabular"
                                >
                                    {{ row.line }}
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="font-medium">
                                        {{ row.name || '—' }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{
                                            [row.athlete_number, row.school]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}
                                    </div>
                                </td>
                                <td class="px-3 py-2.5">{{ row.item }}</td>
                                <td class="px-3 py-2.5 tabular">
                                    {{ row.seed_mark || '—' }}
                                </td>
                                <td class="px-3 py-2.5">
                                    <span
                                        :class="
                                            cn(
                                                'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold',
                                                row.status === 'ok'
                                                    ? 'bg-ok/15 text-ok'
                                                    : 'bg-destructive/15 text-destructive',
                                            )
                                        "
                                    >
                                        <Check
                                            v-if="row.status === 'ok'"
                                            class="size-3"
                                        />
                                        <CircleAlert v-else class="size-3" />
                                        {{
                                            row.status === 'ok'
                                                ? 'Ready'
                                                : 'Problem'
                                        }}
                                    </span>
                                    <ul
                                        v-if="row.messages.length"
                                        class="mt-1 grid gap-0.5 text-xs text-muted-foreground"
                                    >
                                        <li
                                            v-for="message in row.messages"
                                            :key="message"
                                        >
                                            {{ message }}
                                        </li>
                                    </ul>
                                </td>
                            </tr>
                            <tr v-if="rows.length === 0">
                                <td
                                    colspan="5"
                                    class="px-3 py-8 text-center text-muted-foreground"
                                >
                                    No rows here.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    class="sticky bottom-3 z-10 flex flex-col gap-3 rounded-2xl border bg-background/90 p-3 shadow-lg backdrop-blur sm:flex-row sm:items-center sm:justify-between"
                >
                    <p class="px-1 text-sm text-muted-foreground">
                        <template v-if="preview.counts.ok">
                            {{ preview.counts.ok }} entries will be added. Rows
                            with problems are skipped.
                        </template>
                        <template v-else
                            >No rows are ready. Fix the sheet and upload it
                            again.</template
                        >
                    </p>
                    <div class="flex shrink-0 gap-2">
                        <Button variant="outline" as-child>
                            <Link prefetch :href="importMethod(event.id)"
                                ><RotateCcw class="size-4" /> Start again</Link
                            >
                        </Button>
                        <Form
                            v-bind="store.form(event.id)"
                            v-slot="{ processing }"
                        >
                            <input
                                type="hidden"
                                name="token"
                                :value="preview.token"
                            />
                            <Button
                                type="submit"
                                :disabled="
                                    processing || preview.counts.ok === 0
                                "
                            >
                                <Spinner v-if="processing" />
                                <Check v-else class="size-4" />
                                Enter {{ preview.counts.ok }}
                            </Button>
                        </Form>
                    </div>
                </div>
            </div>
        </Transition>
    </div>
</template>
