<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Check,
    CircleAlert,
    Copy,
    Download,
    FileSpreadsheet,
    RotateCcw,
    Upload,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/arena/FormField.vue';
import NativeSelect from '@/components/arena/NativeSelect.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import { importMethod, index } from '@/routes/registry/athletes';
import {
    preview as previewRoute,
    store,
    template,
} from '@/routes/registry/athletes/import';
import type { ImportRow, Option } from '@/types/arena';

const props = defineProps<{
    schools: Option[];
    preview: {
        token: string;
        file_name: string;
        rows: ImportRow[];
        counts: { ok: number; duplicate: number; error: number };
    } | null;
    maxRows: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Athletes', href: index() },
            { title: 'Import', href: importMethod() },
        ],
    },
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
const show = ref<'all' | ImportRow['status']>('all');

const statusTabs = computed(() => {
    const counts = props.preview?.counts ?? { ok: 0, duplicate: 0, error: 0 };

    return [
        {
            value: 'all' as const,
            label: 'All',
            count: props.preview?.rows.length ?? 0,
        },
        { value: 'ok' as const, label: 'Ready', count: counts.ok },
        {
            value: 'duplicate' as const,
            label: 'Already in',
            count: counts.duplicate,
        },
        { value: 'error' as const, label: 'Problems', count: counts.error },
    ];
});

const rows = computed(() =>
    (props.preview?.rows ?? []).filter(
        (row) => show.value === 'all' || row.status === show.value,
    ),
);

const statusStyle: Record<ImportRow['status'], string> = {
    ok: 'bg-ok/15 text-ok',
    duplicate: 'bg-info/15 text-info',
    error: 'bg-destructive/15 text-destructive',
};
</script>

<template>
    <Head title="Import athletes" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Registry"
            title="Import athletes"
            description="Bring a whole school's team in from an Excel sheet. Nothing is saved until you check the rows and press Import."
        >
            <template #actions>
                <Button variant="ghost" as-child>
                    <Link prefetch :href="index()"
                        ><ArrowLeft class="size-4" /> Athletes</Link
                    >
                </Button>
            </template>
        </PageHeader>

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
                    v-bind="previewRoute.form()"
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
                            >Up to {{ maxRows }} athletes and 5 MB per
                            file</span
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

                    <FormField
                        label="School for rows without one"
                        for="default-school"
                        optional
                        hint="Handy when the whole sheet is one school's team."
                        :error="errors.default_school"
                    >
                        <NativeSelect
                            id="default-school"
                            name="default_school"
                            :options="schools"
                            placeholder="None: every row names its school"
                        />
                    </FormField>

                    <div class="flex justify-end">
                        <Button
                            type="submit"
                            size="lg"
                            :disabled="processing || !fileName"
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
                            One athlete per row, with these columns in the first
                            row:
                        </p>
                        <ul class="grid gap-1.5 text-sm">
                            <li>
                                <span class="font-semibold">First name</span>,
                                <span class="font-semibold">Surname</span>
                            </li>
                            <li>
                                <span class="font-semibold">Gender</span> <span
                                    class="text-white/60"
                                    >(F/M, Girl/Boy)</span
                                >
                            </li>
                            <li>
                                <span class="font-semibold"
                                    >Date of birth</span
                                > <span class="text-white/60"
                                    >(2011-03-14 or 14/03/2011)</span
                                >
                            </li>
                            <li>
                                <span class="font-semibold">School</span> <span
                                    class="text-white/60"
                                    >(code or full name)</span
                                >
                            </li>
                            <li>
                                <span class="font-semibold"
                                    >ID number</span
                                > <span class="text-white/60">(optional)</span>
                            </li>
                        </ul>
                        <Button variant="secondary" class="mt-2" as-child>
                            <a :href="template().url"
                                ><Download class="size-4" /> Download
                                template</a
                            >
                        </Button>
                    </div>
                </aside>
            </div>

            <!-- Step 2: review -->
            <div v-else key="review" class="grid gap-5">
                <div class="grid grid-cols-3 gap-3">
                    <div class="rounded-2xl border p-4">
                        <div
                            class="font-display text-4xl font-bold text-ok tabular"
                        >
                            {{ preview.counts.ok }}
                        </div>
                        <div class="text-sm text-muted-foreground">
                            ready to import
                        </div>
                    </div>
                    <div class="rounded-2xl border p-4">
                        <div
                            class="font-display text-4xl font-bold text-info tabular"
                        >
                            {{ preview.counts.duplicate }}
                        </div>
                        <div class="text-sm text-muted-foreground">
                            already registered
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
                        v-model="show"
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
                    <table class="w-full min-w-[640px] text-sm">
                        <thead
                            class="bg-muted/60 text-left text-xs tracking-wider text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="px-3 py-2.5 font-semibold">Row</th>
                                <th class="px-3 py-2.5 font-semibold">
                                    Athlete
                                </th>
                                <th class="px-3 py-2.5 font-semibold">Born</th>
                                <th class="px-3 py-2.5 font-semibold">
                                    School
                                </th>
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
                                        {{ row.first_name }} {{ row.last_name }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ row.gender_label ?? '—' }}
                                    </div>
                                </td>
                                <td class="px-3 py-2.5 tabular">
                                    {{ formatDate(row.dob, 'short') }}
                                </td>
                                <td class="px-3 py-2.5">
                                    {{ row.school_name || '—' }}
                                </td>
                                <td class="px-3 py-2.5">
                                    <span
                                        :class="
                                            cn(
                                                'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold',
                                                statusStyle[row.status],
                                            )
                                        "
                                    >
                                        <Check
                                            v-if="row.status === 'ok'"
                                            class="size-3"
                                        />
                                        <Copy
                                            v-else-if="
                                                row.status === 'duplicate'
                                            "
                                            class="size-3"
                                        />
                                        <CircleAlert v-else class="size-3" />
                                        {{
                                            statusTabs.find(
                                                (t) => t.value === row.status,
                                            )?.label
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
                            {{ preview.counts.ok }} athletes will be added. The
                            other rows are skipped. Fix them in the sheet and
                            import it again later.
                        </template>
                        <template v-else
                            >No rows are ready. Fix the sheet and upload it
                            again.</template
                        >
                    </p>
                    <div class="flex shrink-0 gap-2">
                        <Button variant="outline" as-child>
                            <Link prefetch :href="importMethod()"
                                ><RotateCcw class="size-4" /> Start again</Link
                            >
                        </Button>
                        <Form v-bind="store.form()" v-slot="{ processing }">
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
                                Import {{ preview.counts.ok }}
                            </Button>
                        </Form>
                    </div>
                </div>
            </div>
        </Transition>
    </div>
</template>
