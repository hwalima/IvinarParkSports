<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ListChecks, Pencil, Plus, Trash2, Wind } from '@lucide/vue';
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
import { destroy, index, store, update } from '@/routes/setup/events';
import type { EventDefinition, Option } from '@/types/arena';
import type { RouteDefinition } from '@/wayfinder';

const props = defineProps<{
    events: EventDefinition[];
    types: Option[];
    areaTypes: Option[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Event catalogue', href: index() }],
    },
});

const search = ref('');
const kind = ref<'all' | 'track' | 'field' | 'other'>('all');

const fieldTypes = ['horizontal_jump', 'vertical_jump', 'throw'];

function kindOf(event: EventDefinition): 'track' | 'field' | 'other' {
    if (event.type === 'track' || event.type === 'relay') {
        return 'track';
    }

    return fieldTypes.includes(event.type) ? 'field' : 'other';
}

const kinds = computed(() => [
    { value: 'all' as const, label: 'All', count: props.events.length },
    {
        value: 'track' as const,
        label: 'Track',
        count: props.events.filter((e) => kindOf(e) === 'track').length,
    },
    {
        value: 'field' as const,
        label: 'Field',
        count: props.events.filter((e) => kindOf(e) === 'field').length,
    },
    {
        value: 'other' as const,
        label: 'Combined',
        count: props.events.filter((e) => kindOf(e) === 'other').length,
    },
]);

const visible = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.events.filter(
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

/* ---------- create / edit ---------- */
const open = ref(false);
const formKey = ref(0);
const editing = ref<EventDefinition | null>(null);
const chosenType = ref('track');

function openEvent(event: EventDefinition | null): void {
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

function askDelete(event: EventDefinition): void {
    deleting.value = { code: event.code, action: destroy(event.id) };
    confirmOpen.value = true;
}
</script>

<template>
    <Head title="Event catalogue" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Meet setup"
            title="Event catalogue"
            description="Every event ARENA knows how to run. A meet's programme picks from this list."
        >
            <template #actions>
                <Button @click="openEvent(null)"
                    ><Plus class="size-4" /> Add event</Button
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
                <h2
                    class="mb-3 flex items-center gap-3 text-xs font-semibold tracking-[0.2em] text-muted-foreground uppercase"
                >
                    {{ group.label }}
                    <span class="h-px flex-1 bg-border" />
                    <span class="tabular">{{ group.events.length }}</span>
                </h2>
                <TransitionGroup
                    tag="div"
                    class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4"
                    move-class="transition duration-500"
                    enter-active-class="transition duration-300"
                    enter-from-class="opacity-0 scale-95"
                >
                    <article
                        v-for="event in group.events"
                        :key="event.id"
                        class="group relative flex card-lift items-center gap-3 overflow-hidden rounded-xl border bg-card p-3"
                        :class="{ 'opacity-60': !event.is_active }"
                    >
                        <span
                            class="grid h-12 min-w-16 place-items-center rounded-lg px-2 font-display text-lg font-bold transition-colors"
                            :class="
                                event.is_active
                                    ? 'bg-ink text-gold group-hover:bg-gold group-hover:text-ink'
                                    : 'bg-muted text-muted-foreground'
                            "
                            >{{ event.code }}</span
                        >
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-medium">
                                {{ event.name }}
                            </div>
                            <div
                                class="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground"
                            >
                                <span>{{ unitLabel[event.unit] }}</span>
                                <span v-if="event.area_label"
                                    >· {{ event.area_label }}</span
                                >
                                <span v-if="event.relay_legs"
                                    >· {{ event.relay_legs }} legs</span
                                >
                                <span
                                    v-if="event.wind_required"
                                    class="inline-flex items-center gap-0.5 text-info"
                                    ><Wind class="size-3" /> wind</span
                                >
                                <span v-if="!event.is_active"
                                    >· switched off</span
                                >
                            </div>
                        </div>
                        <div
                            class="flex shrink-0 flex-col gap-0.5 transition-opacity sm:opacity-0 sm:group-hover:opacity-100 sm:focus-within:opacity-100"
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
                    </article>
                </TransitionGroup>
            </section>
        </div>

        <EmptyState
            v-else
            :icon="ListChecks"
            :title="
                events.length ? 'Nothing matches' : 'The catalogue is empty'
            "
            :description="
                events.length
                    ? 'Try a different search.'
                    : 'Add the events your meets will run.'
            "
        >
            <Button v-if="!events.length" @click="openEvent(null)"
                ><Plus class="size-4" /> Add event</Button
            >
        </EmptyState>
    </div>

    <FormDialog
        v-model:open="open"
        :title="editing ? `Edit ${editing.code}` : 'Add event'"
        :form="form"
        :form-key="formKey"
        :submit-label="editing ? 'Save' : 'Add event'"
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
                    label="Area"
                    for="ev-area"
                    optional
                    :error="errors.area_type"
                >
                    <NativeSelect
                        id="ev-area"
                        name="area_type"
                        :options="areaTypes"
                        placeholder="Any"
                        :default-value="editing?.area_type ?? ''"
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
                    description="Can be added to a meet."
                    :default-value="editing?.is_active ?? true"
                />
            </div>
        </template>
    </FormDialog>

    <ConfirmDialog
        v-model:open="confirmOpen"
        :title="`Remove ${deleting?.code ?? ''} from the catalogue?`"
        description="Meets that already use it keep their copy. You can switch an event off instead if you might need it again."
        confirm-label="Remove"
        :action="deleting?.action ?? null"
    />
</template>
