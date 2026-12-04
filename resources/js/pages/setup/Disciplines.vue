<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    ListChecks,
    MapPin,
    Medal,
    MoveHorizontal,
    MoveVertical,
    Pencil,
    Plus,
    Ruler,
    Target,
    Timer,
    Trash2,
    Trophy,
    Users,
    Wind,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/arena/ConfirmDialog.vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import FormDialog from '@/components/arena/FormDialog.vue';
import FormField from '@/components/arena/FormField.vue';
import NativeSelect from '@/components/arena/NativeSelect.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import SwitchField from '@/components/arena/SwitchField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { destroy, index, store, update } from '@/routes/setup/disciplines';
import type { Discipline, Option } from '@/types/arena';
import type { RouteDefinition } from '@/wayfinder';

const props = defineProps<{
    disciplines: Discipline[];
    types: Option[];
    spaceTypes: Option[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Athletics disciplines', href: index() }],
    },
});

const search = ref('');
const kind = ref<'all' | 'track' | 'field' | 'other'>('all');

const fieldTypes = ['horizontal_jump', 'vertical_jump', 'throw'];

function kindOf(event: Discipline): 'track' | 'field' | 'other' {
    if (event.type === 'track' || event.type === 'relay') {
        return 'track';
    }

    return fieldTypes.includes(event.type) ? 'field' : 'other';
}

const kinds = computed(() => [
    { value: 'all' as const, label: 'All', count: props.disciplines.length },
    {
        value: 'track' as const,
        label: 'Track',
        count: props.disciplines.filter((e) => kindOf(e) === 'track').length,
    },
    {
        value: 'field' as const,
        label: 'Field',
        count: props.disciplines.filter((e) => kindOf(e) === 'field').length,
    },
    {
        value: 'other' as const,
        label: 'Combined',
        count: props.disciplines.filter((e) => kindOf(e) === 'other').length,
    },
]);

const visible = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.disciplines.filter(
        (event) =>
            (kind.value === 'all' || kindOf(event) === kind.value) &&
            (!term ||
                event.code.toLowerCase().includes(term) ||
                event.name.toLowerCase().includes(term)),
    );
});

const groups = computed(() =>
    props.types
        .map((type) => ({
            ...type,
            events: visible.value.filter((e) => e.type === type.value),
        }))
        .filter((group) => group.events.length > 0),
);

const unitLabel: Record<string, string> = {
    time: 'Timed',
    distance: 'Distance',
    height: 'Height',
    points: 'Points',
};

const unitIcon: Record<string, Component> = {
    time: Timer,
    distance: Ruler,
    height: MoveVertical,
    points: Trophy,
};

const typeIcons: Record<string, Component> = {
    track: Timer,
    relay: Users,
    horizontal_jump: MoveHorizontal,
    vertical_jump: MoveVertical,
    throw: Target,
};

function typeIcon(type: string): Component {
    return typeIcons[type] ?? Medal;
}

/* ---------- create / edit ---------- */
const open = ref(false);
const formKey = ref(0);
const editing = ref<Discipline | null>(null);
const chosenType = ref('track');

function openEvent(event: Discipline | null): void {
    editing.value = event;
    chosenType.value = event?.type ?? 'track';
    formKey.value++;
    open.value = true;
}

const form = computed(() =>
    editing.value ? update.form(editing.value.id) : store.form(),
);

/* ---------- delete ---------- */
const confirmOpen = ref(false);
const deleting = ref<{
    code: string;
    action: RouteDefinition<'delete'>;
} | null>(null);

function askDelete(event: Discipline): void {
    deleting.value = { code: event.code, action: destroy(event.id) };
    confirmOpen.value = true;
}
</script>

<template>
    <Head title="Athletics disciplines" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Events & venue"
            title="Disciplines"
            description="Every athletics discipline ARENA knows how to run. A meet's programme picks from this list."
        >
            <template #actions>
                <Button @click="openEvent(null)"
                    ><Plus class="size-4" /> Add discipline</Button
                >
            </template>
        </PageHeader>

        <div
            class="flex animate-rise flex-col gap-3 [--i:1] sm:flex-row sm:items-center sm:justify-between"
        >
            <SegmentedControl
                v-model="kind"
                :options="kinds"
                label="Filter by kind"
            />
            <SearchInput v-model="search" placeholder="Search code or name" />
        </div>

        <div v-if="groups.length" class="grid gap-8">
            <section
                v-for="(group, g) in groups"
                :key="group.value"
                class="animate-rise"
                :style="{ '--i': g + 2 }"
            >
                <h2 class="mb-4 flex items-center gap-3">
                    <span
                        class="grid size-9 place-items-center rounded-xl bg-ink text-gold shadow-sm ring-1 ring-gold/30"
                    >
                        <component :is="typeIcon(group.value)" class="size-4" />
                    </span>
                    <span
                        class="font-display text-xl font-bold tracking-wide uppercase"
                        >{{ group.label }}</span
                    >
                    <span
                        class="h-px flex-1 bg-gradient-to-r from-border to-transparent"
                    />
                    <span
                        class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold text-muted-foreground tabular"
                        >{{ group.events.length }}</span
                    >
                </h2>
                <TransitionGroup
                    tag="div"
                    class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5"
                    move-class="transition duration-300"
                    enter-active-class="transition duration-200"
                    enter-from-class="opacity-0 scale-95"
                >
                    <article
                        v-for="event in group.events"
                        :key="event.id"
                        class="group relative flex card-lift flex-col gap-3 overflow-hidden rounded-2xl border bg-card p-4"
                        :class="{ 'opacity-60 grayscale': !event.is_active }"
                    >
                        <!-- gold rule that draws in on hover -->
                        <span
                            class="absolute inset-x-0 top-0 h-1 origin-left scale-x-0 bg-gradient-to-r from-gold via-gold/70 to-transparent transition-transform duration-500 group-hover:scale-x-100"
                            aria-hidden="true"
                        />
                        <!-- big faded code in the corner -->
                        <span
                            class="pointer-events-none absolute -right-2 -bottom-4 font-display text-6xl font-black text-foreground/[0.04] transition-transform duration-500 select-none group-hover:-translate-x-1 group-hover:-translate-y-1"
                            aria-hidden="true"
                            >{{ event.code }}</span
                        >

                        <div class="flex items-start justify-between gap-2">
                            <span
                                class="rounded-lg px-2.5 py-1 font-display text-xl leading-none font-bold transition-colors duration-300"
                                :class="
                                    event.is_active
                                        ? 'bg-ink text-gold group-hover:bg-gold group-hover:text-ink'
                                        : 'bg-muted text-muted-foreground'
                                "
                                >{{ event.code }}</span
                            >
                            <div
                                class="-mt-1 -mr-1 flex gap-0.5 transition-all duration-200 md:translate-x-1 md:opacity-0 md:group-hover:translate-x-0 md:group-hover:opacity-100 md:focus-within:translate-x-0 md:focus-within:opacity-100"
                            >
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="size-8"
                                    :aria-label="`Edit ${event.code}`"
                                    @click="openEvent(event)"
                                >
                                    <Pencil class="size-4" />
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="size-8 text-destructive hover:text-destructive"
                                    :aria-label="`Delete ${event.code}`"
                                    @click="askDelete(event)"
                                >
                                    <Trash2 class="size-4" />
                                </Button>
                            </div>
                        </div>

                        <div class="leading-snug font-medium">
                            {{ event.name }}
                        </div>

                        <div class="mt-auto flex flex-wrap gap-1.5">
                            <span class="chip">
                                <component
                                    :is="unitIcon[event.unit] ?? Timer"
                                    class="size-3"
                                />
                                {{ unitLabel[event.unit] }}
                            </span>
                            <span v-if="event.space_label" class="chip">
                                <MapPin class="size-3" />
                                {{ event.space_label }}
                            </span>
                            <span v-if="event.relay_legs" class="chip">
                                <Users class="size-3" />
                                {{ event.relay_legs }} legs
                            </span>
                            <span
                                v-if="event.wind_required"
                                class="chip bg-info/10! text-info!"
                            >
                                <Wind class="size-3" /> Wind
                            </span>
                            <span
                                v-if="!event.is_active"
                                class="chip bg-bad/10! text-bad!"
                                >Switched off</span
                            >
                        </div>
                    </article>
                </TransitionGroup>
            </section>
        </div>

        <EmptyState
            v-else
            :icon="ListChecks"
            :title="
                disciplines.length
                    ? 'Nothing matches'
                    : 'The catalogue is empty'
            "
            :description="
                disciplines.length
                    ? 'Try a different search.'
                    : 'Add the disciplines your meets will run.'
            "
        >
            <Button v-if="!disciplines.length" @click="openEvent(null)"
                ><Plus class="size-4" /> Add discipline</Button
            >
        </EmptyState>
    </div>

    <FormDialog
        v-model:open="open"
        :title="editing ? `Edit ${editing.code}` : 'Add discipline'"
        :form="form"
        :form-key="formKey"
        :submit-label="editing ? 'Save' : 'Add discipline'"
    >
        <template #default="{ errors }">
            <div class="grid gap-4 sm:grid-cols-3">
                <FormField
                    label="Code"
                    for="ev-code"
                    :error="errors.code"
                    hint="e.g. 100mH, 4x400m"
                >
                    <Input
                        id="ev-code"
                        name="code"
                        :default-value="editing?.code"
                        required
                        autofocus
                    />
                </FormField>
                <FormField
                    label="Name"
                    for="ev-name"
                    :error="errors.name"
                    class="sm:col-span-2"
                >
                    <Input
                        id="ev-name"
                        name="name"
                        :default-value="editing?.name"
                        placeholder="100 metres hurdles"
                        required
                    />
                </FormField>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Kind" for="ev-type" :error="errors.type">
                    <NativeSelect
                        id="ev-type"
                        v-model="chosenType"
                        name="type"
                        :options="types"
                    />
                </FormField>
                <FormField
                    label="Space"
                    for="ev-area"
                    optional
                    :error="errors.space_type"
                >
                    <NativeSelect
                        id="ev-area"
                        name="space_type"
                        :options="spaceTypes"
                        placeholder="Any"
                        :default-value="editing?.space_type ?? ''"
                    />
                </FormField>
            </div>
            <Transition
                enter-active-class="transition-all duration-300"
                enter-from-class="opacity-0 -translate-y-1"
                leave-active-class="transition-all duration-200"
                leave-to-class="opacity-0"
            >
                <FormField
                    v-if="chosenType === 'relay'"
                    label="Runners per team"
                    for="ev-legs"
                    :error="errors.relay_legs"
                >
                    <Input
                        id="ev-legs"
                        type="number"
                        name="relay_legs"
                        min="2"
                        max="8"
                        :default-value="editing?.relay_legs ?? 4"
                    />
                </FormField>
            </Transition>
            <FormField
                label="Sort order"
                for="ev-sort"
                optional
                :error="errors.sort"
            >
                <Input
                    id="ev-sort"
                    type="number"
                    name="sort"
                    min="0"
                    :default-value="editing?.sort ?? ''"
                />
            </FormField>
            <div class="grid gap-3 sm:grid-cols-2">
                <SwitchField
                    name="wind_required"
                    label="Wind reading"
                    description="Sprints up to 200m, LJ and TJ."
                    :default-value="editing?.wind_required ?? false"
                />
                <SwitchField
                    name="is_active"
                    label="Available"
                    description="Can be added to a meet's programme."
                    :default-value="editing?.is_active ?? true"
                />
            </div>
        </template>
    </FormDialog>

    <ConfirmDialog
        v-model:open="confirmOpen"
        :title="`Remove ${deleting?.code ?? ''} from the catalogue?`"
        description="Meets that already use it keep their copy. You can switch a discipline off instead if you might need it again."
        confirm-label="Remove"
        :action="deleting?.action ?? null"
    />
</template>
