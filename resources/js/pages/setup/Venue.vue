<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import {
    DoorOpen,
    Flag,
    MapPinned,
    Pencil,
    Plus,
    Save,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/arena/ConfirmDialog.vue';
import FormDialog from '@/components/arena/FormDialog.vue';
import FormField from '@/components/arena/FormField.vue';
import NativeSelect from '@/components/arena/NativeSelect.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SwitchField from '@/components/arena/SwitchField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { show, update } from '@/routes/setup/venue';
import * as areaRoutes from '@/routes/setup/venue/areas';
import type { Option, Venue, VenueArea } from '@/types/arena';
import type { RouteDefinition } from '@/wayfinder';

const props = defineProps<{
    venue: Venue;
    areas: VenueArea[];
    areaTypes: Option[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Venue', href: show() }],
    },
});

const lanes = ref(props.venue.lane_count);
const laneList = computed(() =>
    Array.from(
        { length: Math.min(Math.max(Number(lanes.value) || 0, 0), 10) },
        (_, i) => i + 1,
    ),
);

const areaOpen = ref(false);
const areaKey = ref(0);
const editingArea = ref<VenueArea | null>(null);

function openArea(area: VenueArea | null): void {
    editingArea.value = area;
    areaKey.value++;
    areaOpen.value = true;
}

const areaForm = computed(() =>
    editingArea.value
        ? areaRoutes.update.form([props.venue.id, editingArea.value.id])
        : areaRoutes.store.form(props.venue.id),
);

const confirmOpen = ref(false);
const deleting = ref<{
    name: string;
    action: RouteDefinition<'delete'>;
} | null>(null);

function askDelete(area: VenueArea): void {
    deleting.value = {
        name: area.name,
        action: areaRoutes.destroy([props.venue.id, area.id]),
    };
    confirmOpen.value = true;
}

const competitionTypes = ['track', 'lj_tj', 'hj', 'pv', 'sp', 'dt_ht', 'jt'];
</script>

<template>
    <Head title="Venue" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Meet setup"
            :title="venue.name"
            description="The stadium and its competition areas. Officials and devices are later assigned to these areas."
        />

        <div class="grid gap-6 lg:grid-cols-5">
            <!-- Details -->
            <Form
                v-bind="update.form(venue.id)"
                :options="{ preserveScroll: true }"
                class="grid animate-rise content-start gap-4 rounded-2xl border bg-card p-5 [--i:1] lg:col-span-3"
                v-slot="{ errors, processing, recentlySuccessful }"
            >
                <h2
                    class="font-display text-xl font-bold tracking-wide uppercase"
                >
                    Details
                </h2>
                <div class="grid gap-4 sm:grid-cols-3">
                    <FormField
                        label="Name"
                        for="v-name"
                        :error="errors.name"
                        class="sm:col-span-2"
                    >
                        <Input
                            id="v-name"
                            name="name"
                            :default-value="venue.name"
                            required
                        />
                    </FormField>
                    <FormField
                        label="Short name"
                        for="v-short"
                        optional
                        :error="errors.short_name"
                    >
                        <Input
                            id="v-short"
                            name="short_name"
                            :default-value="venue.short_name ?? ''"
                        />
                    </FormField>
                </div>
                <div class="grid gap-4 sm:grid-cols-3">
                    <FormField
                        label="Track lanes"
                        for="v-lanes"
                        :error="errors.lane_count"
                    >
                        <Input
                            id="v-lanes"
                            v-model="lanes"
                            type="number"
                            name="lane_count"
                            min="4"
                            max="10"
                            required
                        />
                    </FormField>
                    <FormField
                        label="Time zone"
                        for="v-tz"
                        :error="errors.timezone"
                        class="sm:col-span-2"
                    >
                        <Input
                            id="v-tz"
                            name="timezone"
                            :default-value="venue.timezone"
                            required
                        />
                    </FormField>
                </div>
                <FormField
                    label="Address"
                    for="v-address"
                    optional
                    :error="errors.address"
                >
                    <Input
                        id="v-address"
                        name="address"
                        :default-value="venue.address ?? ''"
                    />
                </FormField>
                <FormField
                    label="Notes"
                    for="v-notes"
                    optional
                    :error="errors.notes"
                >
                    <textarea
                        id="v-notes"
                        name="notes"
                        rows="3"
                        :value="venue.notes ?? ''"
                        class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                    />
                </FormField>
                <div class="flex items-center justify-end gap-3">
                    <Transition
                        enter-active-class="transition duration-300"
                        enter-from-class="opacity-0 translate-x-2"
                        leave-active-class="transition duration-500"
                        leave-to-class="opacity-0"
                    >
                        <span v-if="recentlySuccessful" class="text-sm text-ok"
                            >Saved</span
                        >
                    </Transition>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        <Save v-else class="size-4" />
                        Save details
                    </Button>
                </div>
            </Form>

            <!-- Track graphic -->
            <div
                class="relative flex animate-rise flex-col overflow-hidden rounded-2xl bg-ink p-5 text-white [--i:2] lg:col-span-2"
            >
                <div class="flex items-center justify-between">
                    <h2
                        class="font-display text-xl font-bold tracking-wide uppercase"
                    >
                        Straight
                    </h2>
                    <span class="text-sm text-white/60 tabular">
                        {{ laneList.length }} lanes ·
                        {{ venue.meets_count }} meets
                    </span>
                </div>
                <div
                    class="relative mt-4 flex-1 overflow-hidden rounded-xl bg-[#b3462e]"
                >
                    <TransitionGroup
                        tag="div"
                        class="flex h-full min-h-48 flex-col"
                        enter-active-class="transition-all duration-500"
                        enter-from-class="opacity-0 -translate-x-full"
                        leave-active-class="transition-all duration-300"
                        leave-to-class="opacity-0 translate-x-full"
                    >
                        <div
                            v-for="lane in laneList"
                            :key="lane"
                            class="relative flex flex-1 items-center border-b-2 border-white/80 first:border-t-2"
                        >
                            <span
                                class="w-8 text-center font-display text-lg font-bold text-white/90"
                                >{{ lane }}</span
                            >
                            <span
                                class="absolute inset-y-0 left-10 w-1/3 animate-[arena-lane_2.4s_ease-in-out_infinite] bg-gradient-to-r from-transparent via-white/20 to-transparent"
                                :style="{ animationDelay: `${lane * 120}ms` }"
                            />
                        </div>
                    </TransitionGroup>
                    <span
                        class="absolute inset-y-0 right-8 w-1 bg-white"
                        aria-hidden="true"
                    />
                    <Flag class="absolute top-2 right-2 size-4 text-gold" />
                </div>
            </div>
        </div>

        <!-- Areas -->
        <section class="animate-rise [--i:3]">
            <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2
                        class="font-display text-2xl font-bold tracking-wide uppercase"
                    >
                        Areas
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Where events happen and where people gather.
                    </p>
                </div>
                <Button @click="openArea(null)"
                    ><Plus class="size-4" /> Add area</Button
                >
            </div>

            <TransitionGroup
                tag="div"
                class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                move-class="transition duration-500"
                enter-active-class="transition duration-500"
                enter-from-class="opacity-0 scale-95"
                leave-active-class="transition duration-200 absolute"
                leave-to-class="opacity-0 scale-95"
            >
                <div
                    v-for="(area, i) in areas"
                    :key="area.id"
                    class="group flex card-lift animate-rise items-center gap-3 rounded-xl border bg-card p-3"
                    :class="{ 'opacity-60': !area.is_active }"
                    :style="{ '--i': i }"
                >
                    <div
                        class="grid size-11 shrink-0 place-items-center rounded-lg"
                        :class="
                            competitionTypes.includes(area.type)
                                ? 'bg-gold text-ink'
                                : 'bg-muted text-muted-foreground'
                        "
                    >
                        <MapPinned
                            v-if="competitionTypes.includes(area.type)"
                            class="size-5"
                        />
                        <DoorOpen v-else class="size-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-medium">{{ area.name }}</div>
                        <div class="text-xs text-muted-foreground">
                            {{ area.type_label
                            }}<span v-if="!area.is_active"> · not in use</span>
                        </div>
                    </div>
                    <div
                        class="flex shrink-0 gap-1 transition-opacity sm:opacity-0 sm:group-hover:opacity-100 sm:focus-within:opacity-100"
                    >
                        <Button
                            variant="ghost"
                            size="icon"
                            :aria-label="`Edit ${area.name}`"
                            @click="openArea(area)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="text-destructive hover:text-destructive"
                            :aria-label="`Delete ${area.name}`"
                            @click="askDelete(area)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </div>
            </TransitionGroup>
        </section>
    </div>

    <FormDialog
        v-model:open="areaOpen"
        :title="editingArea ? 'Edit area' : 'Add area'"
        :form="areaForm"
        :form-key="areaKey"
        :submit-label="editingArea ? 'Save' : 'Add area'"
    >
        <template #default="{ errors }">
            <FormField label="Name" for="area-name" :error="errors.name">
                <Input
                    id="area-name"
                    name="name"
                    :default-value="editingArea?.name"
                    placeholder="Long jump pit B"
                    required
                    autofocus
                />
            </FormField>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="Kind of area"
                    for="area-type"
                    :error="errors.type"
                >
                    <NativeSelect
                        id="area-type"
                        name="type"
                        :options="areaTypes"
                        :default-value="editingArea?.type ?? 'track'"
                    />
                </FormField>
                <FormField
                    label="Sort order"
                    for="area-sort"
                    optional
                    :error="errors.sort"
                >
                    <Input
                        id="area-sort"
                        type="number"
                        name="sort"
                        min="0"
                        :default-value="editingArea?.sort ?? ''"
                    />
                </FormField>
            </div>
            <SwitchField
                name="is_active"
                label="In use"
                description="Switch off an area that is closed for this season."
                :default-value="editingArea?.is_active ?? true"
            />
        </template>
    </FormDialog>

    <ConfirmDialog
        v-model:open="confirmOpen"
        :title="`Remove ${deleting?.name ?? 'area'}?`"
        description="Events already scheduled here will need another area."
        confirm-label="Remove"
        :action="deleting?.action ?? null"
    />
</template>
