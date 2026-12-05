<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    FileSpreadsheet,
    Lock,
    MoreVertical,
    Pencil,
    Plus,
    Trash2,
    UserRound,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/arena/ConfirmDialog.vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import FormDialog from '@/components/arena/FormDialog.vue';
import FormField from '@/components/arena/FormField.vue';
import ImagePicker from '@/components/arena/ImagePicker.vue';
import Monogram from '@/components/arena/Monogram.vue';
import NativeSelect from '@/components/arena/NativeSelect.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import Pagination from '@/components/arena/Pagination.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useFilters } from '@/composables/useFilters';
import { formatDate } from '@/lib/format';
import {
    destroy,
    importMethod,
    index,
    store,
    update,
} from '@/routes/registry/athletes';
import type { Paginated } from '@/types/admin';
import type { Athlete, Option } from '@/types/arena';
import type { RouteDefinition } from '@/wayfinder';

const props = defineProps<{
    athletes: Paginated<Athlete>;
    filters: { search: string; school: number | null; gender: string | null };
    schools: Option[];
    genders: Option[];
    ageYear: number;
    totals: { all: number; female: number; male: number };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Athletes', href: index() }],
    },
});

const filters = useFilters(() => index().url, {
    search: props.filters.search,
    school: props.filters.school ? String(props.filters.school) : '',
    gender: props.filters.gender ?? '',
});

const genderTabs = computed(() => [
    { value: '', label: 'All', count: props.totals.all },
    { value: 'female', label: 'Girls', count: props.totals.female },
    { value: 'male', label: 'Boys', count: props.totals.male },
]);

const filtered = computed(() =>
    Boolean(filters.search || filters.school || filters.gender),
);

/* ---------- create / edit ---------- */
const open = ref(false);
const formKey = ref(0);
const editing = ref<Athlete | null>(null);

function openForm(athlete: Athlete | null): void {
    editing.value = athlete;
    formKey.value++;
    open.value = true;
}

const form = computed(() =>
    editing.value ? update.form(editing.value.id) : store.form(),
);

/* ---------- delete ---------- */
const confirmOpen = ref(false);
const deleting = ref<{
    name: string;
    action: RouteDefinition<'delete'>;
} | null>(null);

function askDelete(athlete: Athlete): void {
    deleting.value = {
        name: `${athlete.first_name} ${athlete.last_name}`,
        action: destroy(athlete.id),
    };
    confirmOpen.value = true;
}
</script>

<template>
    <Head title="Athletes" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Registry"
            title="Athletes"
            :description="`Everyone who can be entered into a meet. Ages are worked out on 31 December ${ageYear}.`"
        >
            <template #actions>
                <Button variant="outline" as-child>
                    <Link prefetch :href="importMethod()"
                        ><FileSpreadsheet class="size-4" /> Import from
                        Excel</Link
                    >
                </Button>
                <Button @click="openForm(null)"
                    ><Plus class="size-4" /> Add athlete</Button
                >
            </template>
        </PageHeader>

        <div
            class="flex animate-rise flex-col gap-3 [--i:1] xl:flex-row xl:items-center xl:justify-between"
        >
            <SegmentedControl
                v-model="filters.gender"
                :options="genderTabs"
                label="Filter by gender"
            />
            <div class="flex flex-col gap-2 sm:flex-row">
                <NativeSelect
                    v-model="filters.school"
                    :options="schools"
                    placeholder="All schools"
                    class="sm:w-60"
                    aria-label="Filter by school"
                />
                <SearchInput
                    v-model="filters.search"
                    placeholder="Name or athlete number"
                />
            </div>
        </div>

        <template v-if="athletes.data.length">
            <!-- Desktop table -->
            <div
                class="hidden animate-rise overflow-hidden rounded-2xl border [--i:2] md:block"
            >
                <table class="w-full text-sm">
                    <thead
                        class="bg-muted/60 text-left text-xs tracking-wider text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-4 py-3 font-semibold">Athlete</th>
                            <th class="px-4 py-3 font-semibold">Number</th>
                            <th class="px-4 py-3 font-semibold">Born</th>
                            <th class="px-4 py-3 font-semibold">School</th>
                            <th class="px-4 py-3">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <TransitionGroup
                        tag="tbody"
                        enter-active-class="transition duration-300"
                        enter-from-class="opacity-0"
                    >
                        <tr
                            v-for="(athlete, i) in athletes.data"
                            :key="athlete.id"
                            class="group animate-rise border-t transition-colors hover:bg-muted/40"
                            :style="{ '--i': i }"
                        >
                            <td class="px-4 py-2.5">
                                <div class="flex items-center gap-3">
                                    <Monogram
                                        :name="`${athlete.first_name} ${athlete.last_name}`"
                                        :src="athlete.photo_url"
                                        :colour="
                                            athlete.gender === 'female'
                                                ? '#fcb913'
                                                : '#0a0a0a'
                                        "
                                        size="sm"
                                    />
                                    <div>
                                        <div class="font-medium">
                                            {{
                                                athlete.last_name.toUpperCase()
                                            }}, {{ athlete.first_name }}
                                        </div>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ athlete.gender_label }} ·
                                            {{ athlete.age }} yrs
                                            <Lock
                                                v-if="athlete.has_id_number"
                                                class="ml-1 inline size-3"
                                                aria-label="ID on file"
                                            />
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-2.5 font-mono text-xs">
                                {{ athlete.athlete_number }}
                            </td>
                            <td
                                class="px-4 py-2.5 text-muted-foreground tabular"
                            >
                                {{ formatDate(athlete.dob, 'short') }}
                            </td>
                            <td class="px-4 py-2.5">
                                <span class="inline-flex items-center gap-2">
                                    <span
                                        class="size-2.5 rounded-full ring-1 ring-border"
                                        :style="{
                                            background:
                                                athlete.school_colour ??
                                                'var(--color-muted)',
                                        }"
                                    />
                                    {{ athlete.school_name }}
                                </span>
                            </td>
                            <td class="px-2 py-2.5 text-right">
                                <div
                                    class="flex justify-end gap-1 opacity-0 transition-opacity group-hover:opacity-100 focus-within:opacity-100"
                                >
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="size-8"
                                        :aria-label="`Edit ${athlete.first_name}`"
                                        @click="openForm(athlete)"
                                    >
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="size-8 text-destructive hover:text-destructive"
                                        :aria-label="`Delete ${athlete.first_name}`"
                                        @click="askDelete(athlete)"
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </TransitionGroup>
                </table>
            </div>

            <!-- Mobile cards -->
            <div class="grid gap-2 md:hidden">
                <div
                    v-for="(athlete, i) in athletes.data"
                    :key="athlete.id"
                    class="flex animate-rise items-center gap-3 rounded-xl border bg-card p-3"
                    :style="{ '--i': i }"
                >
                    <Monogram
                        :name="`${athlete.first_name} ${athlete.last_name}`"
                        :src="athlete.photo_url"
                        :colour="
                            athlete.gender === 'female' ? '#fcb913' : '#0a0a0a'
                        "
                    />
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-medium">
                            {{ athlete.first_name }} {{ athlete.last_name }}
                        </div>
                        <div class="truncate text-xs text-muted-foreground">
                            <span class="font-mono">{{
                                athlete.athlete_number
                            }}</span>
                            · {{ athlete.gender_label }} · {{ athlete.age }} yrs
                            · {{ athlete.school_name }}
                        </div>
                    </div>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="`Actions for ${athlete.first_name}`"
                            >
                                <MoreVertical class="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem @select="openForm(athlete)"
                                ><Pencil class="size-4" />
                                Edit</DropdownMenuItem
                            >
                            <DropdownMenuItem
                                variant="destructive"
                                @select="askDelete(athlete)"
                            >
                                <Trash2 class="size-4" /> Delete
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>
        </template>

        <EmptyState
            v-else
            :icon="UserRound"
            :title="filtered ? 'Nobody matches' : 'No athletes yet'"
            :description="
                filtered
                    ? 'Try another name, school or gender.'
                    : 'Add athletes one by one, or bring a whole school in from an Excel sheet.'
            "
        >
            <template v-if="!filtered">
                <Button as-child
                    ><Link prefetch :href="importMethod()"
                        ><FileSpreadsheet class="size-4" /> Import from
                        Excel</Link
                    ></Button
                >
                <Button variant="outline" @click="openForm(null)"
                    ><Plus class="size-4" /> Add athlete</Button
                >
            </template>
        </EmptyState>

        <Pagination :page="athletes" noun="athletes" />
    </div>

    <FormDialog
        v-model:open="open"
        :title="
            editing
                ? `Edit ${editing.first_name} ${editing.last_name}`
                : 'Add athlete'
        "
        :description="
            editing?.athlete_number
                ? `Athlete ${editing.athlete_number}`
                : 'An athlete number is given automatically.'
        "
        :form="form"
        :form-key="formKey"
        :submit-label="editing ? 'Save' : 'Add athlete'"
        size="lg"
    >
        <template #default="{ errors }">
            <ImagePicker
                name="photo"
                remove-name="remove_photo"
                shape="circle"
                :current-url="editing?.photo_url"
                hint="Photo · up to 2 MB"
            />
            <p v-if="errors.photo" class="-mt-2 text-sm text-destructive">
                {{ errors.photo }}
            </p>

            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="First name"
                    for="a-first"
                    :error="errors.first_name"
                >
                    <Input
                        id="a-first"
                        name="first_name"
                        :default-value="editing?.first_name"
                        required
                        autofocus
                    />
                </FormField>
                <FormField
                    label="Surname"
                    for="a-last"
                    :error="errors.last_name"
                >
                    <Input
                        id="a-last"
                        name="last_name"
                        :default-value="editing?.last_name"
                        required
                    />
                </FormField>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Gender" for="a-gender" :error="errors.gender">
                    <NativeSelect
                        id="a-gender"
                        name="gender"
                        :options="genders"
                        :default-value="editing?.gender ?? filters.gender"
                    />
                </FormField>
                <FormField
                    label="Date of birth"
                    for="a-dob"
                    :error="errors.dob"
                >
                    <Input
                        id="a-dob"
                        type="date"
                        name="dob"
                        :default-value="editing?.dob"
                        required
                    />
                </FormField>
            </div>
            <FormField
                label="School"
                for="a-school"
                :error="errors.organisation_id"
            >
                <NativeSelect
                    id="a-school"
                    name="organisation_id"
                    :options="schools"
                    placeholder="Choose a school…"
                    :default-value="editing?.organisation_id ?? filters.school"
                />
            </FormField>
            <FormField
                label="Birth certificate / ID number"
                for="a-id"
                optional
                :hint="
                    editing?.has_id_number
                        ? 'A number is on file. Leave blank to keep it.'
                        : 'Stored encrypted. Only used to settle age disputes.'
                "
                :error="errors.id_number"
            >
                <Input
                    id="a-id"
                    name="id_number"
                    autocomplete="off"
                    :placeholder="
                        editing?.has_id_number ? '•••••••• on file' : ''
                    "
                />
            </FormField>
        </template>
    </FormDialog>

    <ConfirmDialog
        v-model:open="confirmOpen"
        :title="`Delete ${deleting?.name ?? ''}?`"
        description="The athlete is removed from the registry. Past results keep their name."
        :action="deleting?.action ?? null"
    />
</template>
