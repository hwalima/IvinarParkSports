<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import {
    Armchair,
    CalendarClock,
    CarFront,
    DoorOpen,
    Flag,
    Goal,
    LandPlot,
    MapPinned,
    MicVocal,
    Pencil,
    Plus,
    Save,
    Theater,
    Trash2,
    UsersRound,
    Warehouse,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/arena/ConfirmDialog.vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import FormDialog from '@/components/arena/FormDialog.vue';
import FormField from '@/components/arena/FormField.vue';
import NativeSelect from '@/components/arena/NativeSelect.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import SwitchField from '@/components/arena/SwitchField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { eventKindStyle } from '@/lib/eventKinds';
import { formatDate, formatTime } from '@/lib/format';
import { show as eventShow } from '@/routes/events';
import { show, update } from '@/routes/setup/venue';
import * as spaceRoutes from '@/routes/setup/venue/spaces';
import type { Option, Space, Venue, VenueBooking } from '@/types/arena';
import type { RouteDefinition } from '@/wayfinder';

const props = defineProps<{
    venue: Venue;
    spaces: Space[];
    spaceTypes: Option[];
    upcoming: VenueBooking[];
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

/* ---------- spaces ---------- */
const competitionTypes = ['track', 'lj_tj', 'hj', 'pv', 'sp', 'dt_ht', 'jt'];

const spaceIcons: Record<string, Component> = {
    pitch: Goal,
    field: LandPlot,
    hall: Warehouse,
    lounge: Armchair,
    stage: MicVocal,
    stand: Theater,
    parking: CarFront,
    call_room: DoorOpen,
    gate: DoorOpen,
};

function spaceIcon(type: string): Component {
    return competitionTypes.includes(type)
        ? MapPinned
        : (spaceIcons[type] ?? MapPinned);
}

const group = ref<'all' | 'athletics' | 'other'>('all');
const groupTabs = computed(() => [
    { value: 'all' as const, label: 'All', count: props.spaces.length },
    {
        value: 'athletics' as const,
        label: 'Athletics',
        count: props.spaces.filter((s) => competitionTypes.includes(s.type))
            .length,
    },
    {
        value: 'other' as const,
        label: 'Pitch, halls & more',
        count: props.spaces.filter((s) => !competitionTypes.includes(s.type))
            .length,
    },
]);

const visibleSpaces = computed(() =>
    props.spaces.filter((s) =>
        group.value === 'all'
            ? true
            : group.value === 'athletics'
              ? competitionTypes.includes(s.type)
              : !competitionTypes.includes(s.type),
    ),
);

const spaceOpen = ref(false);
const spaceKey = ref(0);
const editingSpace = ref<Space | null>(null);

function openSpace(space: Space | null): void {
    editingSpace.value = space;
    spaceKey.value++;
    spaceOpen.value = true;
}

const spaceForm = computed(() =>
    editingSpace.value
        ? spaceRoutes.update.form([props.venue.id, editingSpace.value.id])
        : spaceRoutes.store.form(props.venue.id),
);

const confirmOpen = ref(false);
const deleting = ref<{
    name: string;
    action: RouteDefinition<'delete'>;
} | null>(null);

function askDelete(space: Space): void {
    deleting.value = {
        name: space.name,
        action: spaceRoutes.destroy([props.venue.id, space.id]),
    };
    confirmOpen.value = true;
}

/* ---------- coming up ---------- */
const upcomingByDay = computed(() => {
    const days = new Map<string, VenueBooking[]>();

    for (const booking of props.upcoming) {
        const day = booking.starts_at.slice(0, 10);
        days.set(day, [...(days.get(day) ?? []), booking]);
    }

    return [...days.entries()];
});
</script>

<template>
    <Head title="Venue" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Events & venue"
            :title="venue.name"
            description="The stadium and every space in it that an event can book: the track, field areas, the pitch, halls, stands and parking."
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
                        {{ venue.events_count }} events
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

        <div class="grid gap-6 xl:grid-cols-[1fr_22rem]">
            <!-- Spaces -->
            <section class="animate-rise [--i:3]">
                <div
                    class="mb-4 flex flex-wrap items-end justify-between gap-3"
                >
                    <div>
                        <h2
                            class="font-display text-2xl font-bold tracking-wide uppercase"
                        >
                            Spaces
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            Everything an event can book. Two confirmed bookings
                            of a space never overlap.
                        </p>
                    </div>
                    <Button @click="openSpace(null)"
                        ><Plus class="size-4" /> Add space</Button
                    >
                </div>

                <div
                    class="-mx-4 mb-4 [scrollbar-width:none] overflow-x-auto px-4 sm:mx-0 sm:px-0 [&::-webkit-scrollbar]:hidden"
                >
                    <SegmentedControl
                        v-model="group"
                        :options="groupTabs"
                        label="Filter spaces"
                    />
                </div>

                <TransitionGroup
                    tag="div"
                    class="relative grid gap-3 sm:grid-cols-2 2xl:grid-cols-3"
                    move-class="transition duration-500"
                    enter-active-class="transition duration-500"
                    enter-from-class="opacity-0 scale-95"
                    leave-active-class="transition duration-200 absolute"
                    leave-to-class="opacity-0 scale-95"
                >
                    <div
                        v-for="(space, i) in visibleSpaces"
                        :key="space.id"
                        class="group flex card-lift animate-rise items-center gap-3 rounded-xl border bg-card p-3"
                        :class="{ 'opacity-60': !space.is_active }"
                        :style="{ '--i': i }"
                    >
                        <div
                            class="grid size-11 shrink-0 place-items-center rounded-lg transition-transform duration-300 group-hover:scale-105"
                            :class="
                                competitionTypes.includes(space.type)
                                    ? 'bg-gold text-ink'
                                    : 'bg-ink text-gold dark:bg-white/10'
                            "
                        >
                            <component
                                :is="spaceIcon(space.type)"
                                class="size-5"
                            />
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-medium">
                                {{ space.name }}
                            </div>
                            <div
                                class="flex flex-wrap items-center gap-x-1.5 text-xs text-muted-foreground"
                            >
                                <span>{{ space.type_label }}</span>
                                <span
                                    v-if="space.capacity"
                                    class="inline-flex items-center gap-0.5"
                                    >· <UsersRound class="size-3" />{{
                                        space.capacity.toLocaleString()
                                    }}</span
                                >
                                <span v-if="!space.is_active"
                                    >· not in use</span
                                >
                                <span v-else-if="!space.is_bookable"
                                    >· not bookable</span
                                >
                            </div>
                        </div>
                        <span
                            v-if="space.bookings_count"
                            class="chip shrink-0 bg-gold/15! text-foreground! group-hover:hidden"
                            :title="`${space.bookings_count} upcoming bookings`"
                            ><CalendarClock class="size-3" />{{
                                space.bookings_count
                            }}</span
                        >
                        <div
                            class="flex shrink-0 gap-1 transition-opacity sm:opacity-0 sm:group-hover:opacity-100 sm:focus-within:opacity-100"
                        >
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="`Edit ${space.name}`"
                                @click="openSpace(space)"
                            >
                                <Pencil class="size-4" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="text-destructive hover:text-destructive"
                                :aria-label="`Delete ${space.name}`"
                                @click="askDelete(space)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </div>
                </TransitionGroup>
            </section>

            <!-- Coming up -->
            <aside
                class="animate-rise self-start rounded-2xl border bg-card p-5 [--i:4] xl:sticky xl:top-4"
            >
                <h2
                    class="flex items-center gap-2 font-display text-xl font-bold tracking-wide uppercase"
                >
                    <CalendarClock class="size-5 text-gold" />
                    Coming up
                </h2>
                <p class="mb-4 text-sm text-muted-foreground">
                    The next bookings across every space.
                </p>

                <div v-if="upcoming.length" class="grid gap-5">
                    <section
                        v-for="[day, dayBookings] in upcomingByDay"
                        :key="day"
                    >
                        <h3
                            class="mb-2 text-xs font-semibold tracking-[0.2em] text-muted-foreground uppercase"
                        >
                            {{ formatDate(day) }}
                        </h3>
                        <ul class="grid gap-1.5">
                            <li
                                v-for="booking in dayBookings"
                                :key="booking.id"
                            >
                                <Link
                                    prefetch
                                    :href="eventShow(booking.event_id)"
                                    class="group flex items-center gap-3 rounded-lg p-2 transition-colors hover:bg-muted"
                                >
                                    <span
                                        class="size-2.5 shrink-0 rounded-full"
                                        :class="[
                                            eventKindStyle[booking.event_kind]
                                                .dot,
                                            {
                                                'ring-2 ring-warning ring-offset-2 ring-offset-card':
                                                    booking.status === 'hold',
                                            },
                                        ]"
                                    />
                                    <span class="min-w-0 flex-1">
                                        <span
                                            class="block truncate text-sm font-medium group-hover:underline"
                                            >{{ booking.event_name }}</span
                                        >
                                        <span
                                            class="block truncate text-xs text-muted-foreground tabular"
                                            >{{ booking.space_name }} ·
                                            {{
                                                formatTime(booking.starts_at)
                                            }}–{{ formatTime(booking.ends_at)
                                            }}<template
                                                v-if="booking.status === 'hold'"
                                            >
                                                · hold</template
                                            ></span
                                        >
                                    </span>
                                </Link>
                            </li>
                        </ul>
                    </section>
                </div>
                <EmptyState
                    v-else
                    :icon="CalendarClock"
                    title="Nothing booked"
                    description="Bookings made on an event's Spaces tab show here."
                />
            </aside>
        </div>
    </div>

    <FormDialog
        v-model:open="spaceOpen"
        :title="editingSpace ? 'Edit space' : 'Add space'"
        :form="spaceForm"
        :form-key="spaceKey"
        :submit-label="editingSpace ? 'Save' : 'Add space'"
    >
        <template #default="{ errors }">
            <FormField label="Name" for="space-name" :error="errors.name">
                <Input
                    id="space-name"
                    name="name"
                    :default-value="editingSpace?.name"
                    placeholder="VIP lounge"
                    required
                    autofocus
                />
            </FormField>
            <div class="grid gap-4 sm:grid-cols-3">
                <FormField
                    label="Kind of space"
                    for="space-type"
                    :error="errors.type"
                    class="sm:col-span-2"
                >
                    <NativeSelect
                        id="space-type"
                        name="type"
                        :options="spaceTypes"
                        :default-value="editingSpace?.type ?? 'hall'"
                    />
                </FormField>
                <FormField
                    label="Capacity"
                    for="space-capacity"
                    optional
                    hint="People"
                    :error="errors.capacity"
                >
                    <Input
                        id="space-capacity"
                        type="number"
                        name="capacity"
                        min="1"
                        :default-value="editingSpace?.capacity ?? ''"
                    />
                </FormField>
            </div>
            <FormField
                label="Sort order"
                for="space-sort"
                optional
                hint="Lower numbers are listed first."
                :error="errors.sort"
            >
                <Input
                    id="space-sort"
                    type="number"
                    name="sort"
                    min="0"
                    :default-value="editingSpace?.sort ?? ''"
                />
            </FormField>
            <div class="grid gap-3 sm:grid-cols-2">
                <SwitchField
                    name="is_bookable"
                    label="Bookable"
                    description="Events can book it for a time window."
                    :default-value="editingSpace?.is_bookable ?? true"
                />
                <SwitchField
                    name="is_active"
                    label="In use"
                    description="Switch off a space closed for the season."
                    :default-value="editingSpace?.is_active ?? true"
                />
            </div>
        </template>
    </FormDialog>

    <ConfirmDialog
        v-model:open="confirmOpen"
        :title="`Remove ${deleting?.name ?? 'space'}?`"
        description="Its bookings are removed too. Events that used it will need another space."
        confirm-label="Remove"
        :action="deleting?.action ?? null"
    />
</template>
