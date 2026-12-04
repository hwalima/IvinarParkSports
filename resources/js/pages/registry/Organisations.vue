<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Building2,
    Mail,
    MoreVertical,
    Pencil,
    Phone,
    Plus,
    Trash2,
    UsersRound,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ColourInput from '@/components/arena/ColourInput.vue';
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
import { destroy, index, store, update } from '@/routes/registry/organisations';
import type { Paginated } from '@/types/admin';
import type { Option, Organisation, ParentOption } from '@/types/arena';
import type { RouteDefinition } from '@/wayfinder';

type OrgType = Organisation['type'];

const props = defineProps<{
    organisations: Paginated<Organisation>;
    type: OrgType;
    filters: { search: string; parent: number | null };
    counts: Partial<Record<OrgType, number>>;
    types: Option[];
    parents: ParentOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Schools & regions', href: index() }],
    },
});

const filters = useFilters(() => index().url, {
    type: props.type as string,
    search: props.filters.search,
    parent: props.filters.parent ? String(props.filters.parent) : '',
});

// A district filter makes no sense once you switch to the Provinces tab.
watch(
    () => filters.type,
    () => (filters.parent = ''),
);

const allowedParents: Record<OrgType, OrgType[]> = {
    province: [],
    district: ['province'],
    cluster: ['district'],
    school: ['district', 'cluster'],
};

const typeLabel = computed(
    () =>
        props.types.find((t) => t.value === props.type)?.label ??
        'Organisation',
);

const tabs = computed(() =>
    [...props.types].reverse().map((t) => ({
        value: t.value,
        label: t.value === 'school' ? 'Schools' : `${t.label}s`,
        count: props.counts[t.value as OrgType] ?? 0,
    })),
);

const parentChoices = computed(() =>
    props.parents.filter((p) =>
        allowedParents[props.type].includes(p.type as OrgType),
    ),
);

const parentFilterOptions = computed(() =>
    parentChoices.value.map((p) => ({ value: p.value, label: p.label })),
);

const parentChoicesLabelled = computed(() =>
    parentChoices.value.map((p) => ({
        value: p.value,
        label:
            allowedParents[props.type].length > 1
                ? `${p.label} (${props.types.find((t) => t.value === p.type)?.label})`
                : p.label,
    })),
);

/* ---------- create / edit ---------- */
const open = ref(false);
const formKey = ref(0);
const editing = ref<Organisation | null>(null);

function openForm(org: Organisation | null): void {
    editing.value = org;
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

function askDelete(org: Organisation): void {
    deleting.value = { name: org.name, action: destroy(org.id) };
    confirmOpen.value = true;
}
</script>

<template>
    <Head title="Schools & regions" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Registry"
            title="Schools & regions"
            description="Provinces contain districts, districts contain clusters and schools. Athletes belong to a school."
        >
            <template #actions>
                <Button @click="openForm(null)">
                    <Plus class="size-4" /> Add {{ typeLabel.toLowerCase() }}
                </Button>
            </template>
        </PageHeader>

        <div
            class="flex animate-rise flex-col gap-3 [--i:1] xl:flex-row xl:items-center xl:justify-between"
        >
            <SegmentedControl
                v-model="filters.type"
                :options="tabs"
                label="Kind of organisation"
            />
            <div class="flex flex-col gap-2 sm:flex-row">
                <NativeSelect
                    v-if="parentFilterOptions.length"
                    v-model="filters.parent"
                    :options="parentFilterOptions"
                    placeholder="Anywhere"
                    class="sm:w-52"
                    aria-label="Filter by parent"
                />
                <SearchInput
                    v-model="filters.search"
                    placeholder="Search name or code"
                />
            </div>
        </div>

        <TransitionGroup
            v-if="organisations.data.length"
            tag="div"
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
            move-class="transition duration-500"
            enter-active-class="transition duration-500"
            enter-from-class="opacity-0 translate-y-3"
        >
            <article
                v-for="(org, i) in organisations.data"
                :key="org.id"
                class="group relative flex card-lift animate-rise flex-col overflow-hidden rounded-2xl border bg-card"
                :style="{ '--i': i + 2 }"
            >
                <div
                    class="h-1.5"
                    :style="{
                        background: `linear-gradient(90deg, ${org.primary_colour ?? 'var(--color-ink)'}, ${org.secondary_colour ?? 'var(--color-gold)'})`,
                    }"
                />
                <div class="flex items-start gap-3 p-4">
                    <Monogram
                        :name="org.short_name ?? org.name"
                        :colour="org.primary_colour"
                        :src="org.logo_url"
                        size="lg"
                        shape="square"
                        class="transition-transform duration-300 group-hover:scale-105 group-hover:-rotate-3"
                    />
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <h2 class="truncate font-semibold">
                                {{ org.name }}
                            </h2>
                            <span
                                v-if="org.code"
                                class="rounded bg-muted px-1.5 py-0.5 font-mono text-[11px] font-semibold"
                                >{{ org.code }}</span
                            >
                        </div>
                        <p class="truncate text-sm text-muted-foreground">
                            {{ org.parent_name ?? 'Top level' }}
                        </p>
                        <div
                            class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted-foreground"
                        >
                            <span
                                v-if="type === 'school'"
                                class="inline-flex items-center gap-1"
                            >
                                <UsersRound class="size-3.5" />
                                <span class="tabular">{{
                                    org.athletes_count
                                }}</span>
                                athletes
                            </span>
                            <span v-else class="inline-flex items-center gap-1">
                                <Building2 class="size-3.5" />
                                <span class="tabular">{{
                                    org.children_count
                                }}</span>
                                below
                            </span>
                            <span
                                v-if="org.contact_phone"
                                class="inline-flex items-center gap-1"
                            >
                                <Phone class="size-3.5" />
                                {{ org.contact_phone }}
                            </span>
                            <span
                                v-if="org.contact_email"
                                class="inline-flex min-w-0 items-center gap-1"
                            >
                                <Mail class="size-3.5 shrink-0" /> <span
                                    class="truncate"
                                    >{{ org.contact_email }}</span
                                >
                            </span>
                        </div>
                    </div>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="-mt-1 -mr-2"
                                :aria-label="`Actions for ${org.name}`"
                            >
                                <MoreVertical class="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem @select="openForm(org)">
                                <Pencil class="size-4" /> Edit
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                variant="destructive"
                                @select="askDelete(org)"
                            >
                                <Trash2 class="size-4" /> Delete
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </article>
        </TransitionGroup>

        <EmptyState
            v-else
            :icon="Building2"
            :title="
                filters.search || filters.parent
                    ? 'Nothing matches'
                    : `No ${tabs.find((t) => t.value === type)?.label.toLowerCase()} yet`
            "
            :description="
                filters.search || filters.parent
                    ? 'Try another search or filter.'
                    : 'Add the first one to get started.'
            "
        >
            <Button
                v-if="!filters.search && !filters.parent"
                @click="openForm(null)"
            >
                <Plus class="size-4" /> Add {{ typeLabel.toLowerCase() }}
            </Button>
        </EmptyState>

        <Pagination
            :page="organisations"
            :noun="tabs.find((t) => t.value === type)?.label.toLowerCase()"
        />
    </div>

    <FormDialog
        v-model:open="open"
        :title="
            editing ? `Edit ${editing.name}` : `Add ${typeLabel.toLowerCase()}`
        "
        :form="form"
        :form-key="formKey"
        :submit-label="editing ? 'Save' : 'Add'"
        size="lg"
    >
        <template #default="{ errors }">
            <input type="hidden" name="type" :value="editing?.type ?? type" />

            <ImagePicker
                name="logo"
                remove-name="remove_logo"
                :current-url="editing?.logo_url"
                hint="Logo · PNG, JPG or WebP up to 1 MB"
            />
            <p v-if="errors.logo" class="-mt-2 text-sm text-destructive">
                {{ errors.logo }}
            </p>

            <div class="grid gap-4 sm:grid-cols-6">
                <FormField
                    label="Name"
                    for="org-name"
                    :error="errors.name"
                    class="sm:col-span-3"
                >
                    <Input
                        id="org-name"
                        name="name"
                        :default-value="editing?.name"
                        required
                        autofocus
                    />
                </FormField>
                <FormField
                    label="Short name"
                    for="org-short"
                    optional
                    :error="errors.short_name"
                    class="sm:col-span-2"
                >
                    <Input
                        id="org-short"
                        name="short_name"
                        :default-value="editing?.short_name ?? ''"
                    />
                </FormField>
                <FormField
                    label="Code"
                    for="org-code"
                    optional
                    :error="errors.code"
                    class="sm:col-span-1"
                >
                    <Input
                        id="org-code"
                        name="code"
                        :default-value="editing?.code ?? ''"
                        class="uppercase"
                    />
                </FormField>
            </div>

            <FormField
                v-if="allowedParents[type].length"
                label="Belongs to"
                for="org-parent"
                :error="errors.parent_id"
            >
                <NativeSelect
                    id="org-parent"
                    name="parent_id"
                    :options="parentChoicesLabelled"
                    placeholder="Choose…"
                    :default-value="editing?.parent_id ?? filters.parent"
                />
            </FormField>

            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="Main colour"
                    for="org-c1"
                    optional
                    :error="errors.primary_colour"
                >
                    <ColourInput
                        id="org-c1"
                        name="primary_colour"
                        :default-value="editing?.primary_colour"
                    />
                </FormField>
                <FormField
                    label="Second colour"
                    for="org-c2"
                    optional
                    :error="errors.secondary_colour"
                >
                    <ColourInput
                        id="org-c2"
                        name="secondary_colour"
                        :default-value="editing?.secondary_colour"
                    />
                </FormField>
            </div>

            <fieldset class="grid gap-4 rounded-xl border p-4">
                <legend class="px-1 text-sm font-medium">Contact person</legend>
                <FormField
                    label="Name"
                    for="org-cname"
                    optional
                    :error="errors.contact_name"
                >
                    <Input
                        id="org-cname"
                        name="contact_name"
                        :default-value="editing?.contact_name ?? ''"
                    />
                </FormField>
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label="Phone"
                        for="org-cphone"
                        optional
                        :error="errors.contact_phone"
                    >
                        <Input
                            id="org-cphone"
                            type="tel"
                            name="contact_phone"
                            :default-value="editing?.contact_phone ?? ''"
                        />
                    </FormField>
                    <FormField
                        label="Email"
                        for="org-cemail"
                        optional
                        :error="errors.contact_email"
                    >
                        <Input
                            id="org-cemail"
                            type="email"
                            name="contact_email"
                            :default-value="editing?.contact_email ?? ''"
                        />
                    </FormField>
                </div>
            </fieldset>
        </template>
    </FormDialog>

    <ConfirmDialog
        v-model:open="confirmOpen"
        :title="`Delete ${deleting?.name ?? ''}?`"
        description="This only works when nothing is filed under it: no athletes and no schools or districts."
        :action="deleting?.action ?? null"
    />
</template>
