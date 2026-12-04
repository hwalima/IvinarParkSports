<script setup lang="ts">
import { Check } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import FormField from '@/components/arena/FormField.vue';
import NativeSelect from '@/components/arena/NativeSelect.vue';
import { Input } from '@/components/ui/input';
import { eventKindStyle } from '@/lib/eventKinds';
import type { ArenaEvent, EventKind, EventOptions } from '@/types/arena';

/**
 * One form for every kind of event. Picking a kind shows only the fields
 * that kind needs: level for athletics, entry deadline for competitions,
 * organiser and expected crowd for hire and shows.
 */
const props = defineProps<{
    options: EventOptions;
    errors: Record<string, string>;
    event?: ArenaEvent | null;
    initialKind?: EventKind;
}>();

const kind = ref<EventKind>(
    props.event?.kind ?? props.initialKind ?? 'athletics_meet',
);
const detail = computed(
    () =>
        props.options.kinds.find((k) => k.value === kind.value) ??
        props.options.kinds[0],
);

const statusOptions = computed(() =>
    props.options.statuses.filter((s) =>
        detail.value.statuses.includes(s.value),
    ),
);
const status = ref(props.event?.status ?? 'draft');

watch(kind, () => {
    if (!detail.value.statuses.includes(status.value)) {
        status.value = 'draft';
    }
});

const placeholder = computed(
    () =>
        ({
            athletics_meet: 'NASH District Athletics 2027',
            football_tournament: 'Insiza Schools Football Cup',
            venue_hire: 'Mining Co. year-end function',
            ticketed_show: 'Gospel Festival 2027',
            general: 'Heads of Schools Meeting',
        })[kind.value],
);
</script>

<template>
    <fieldset class="grid gap-2">
        <legend class="mb-2 text-sm font-medium">Kind of event</legend>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-5">
            <label
                v-for="k in options.kinds"
                :key="k.value"
                class="group relative flex cursor-pointer flex-col items-center gap-1.5 rounded-xl border p-3 text-center transition-all duration-200 hover:-translate-y-0.5 hover:border-gold/60 hover:shadow-md has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50"
                :class="
                    kind === k.value
                        ? 'border-gold bg-gold/10 ring-1 ring-gold/40'
                        : 'bg-card'
                "
            >
                <input
                    v-model="kind"
                    type="radio"
                    name="kind"
                    :value="k.value"
                    class="sr-only"
                />
                <span
                    class="grid size-9 place-items-center rounded-lg bg-gradient-to-br text-white transition-transform duration-300 group-hover:scale-110"
                    :class="eventKindStyle[k.value].gradient"
                >
                    <component
                        :is="eventKindStyle[k.value].icon"
                        class="size-4"
                    />
                </span>
                <span class="text-xs leading-tight font-semibold">{{
                    k.label
                }}</span>
                <Transition
                    enter-active-class="transition duration-200"
                    enter-from-class="scale-50 opacity-0"
                >
                    <span
                        v-if="kind === k.value"
                        class="absolute top-1.5 right-1.5 grid size-4 place-items-center rounded-full bg-gold text-ink"
                    >
                        <Check class="size-2.5" />
                    </span>
                </Transition>
            </label>
        </div>
        <p class="text-xs text-muted-foreground">{{ detail.description }}</p>
        <p v-if="errors.kind" class="text-sm text-destructive">
            {{ errors.kind }}
        </p>
    </fieldset>

    <FormField label="Name" for="event-name" :error="errors.name">
        <Input
            id="event-name"
            name="name"
            :default-value="event?.name"
            :placeholder="placeholder"
            required
        />
    </FormField>

    <div
        v-if="!detail.is_athletics"
        class="grid animate-rise gap-4 sm:grid-cols-[2fr_1fr]"
    >
        <FormField
            :label="kind === 'venue_hire' ? 'Hired by' : 'Organiser'"
            for="event-organiser"
            optional
            :error="errors.organiser"
        >
            <Input
                id="event-organiser"
                name="organiser"
                :default-value="event?.organiser ?? ''"
                placeholder="Company, school or person"
            />
        </FormField>
        <FormField
            label="Expected crowd"
            for="event-attendance"
            optional
            :error="errors.expected_attendance"
        >
            <Input
                id="event-attendance"
                type="number"
                name="expected_attendance"
                min="1"
                :default-value="event?.expected_attendance ?? ''"
                placeholder="500"
            />
        </FormField>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <FormField
            v-if="detail.is_athletics"
            label="Level"
            for="event-level"
            :error="errors.level"
        >
            <NativeSelect
                id="event-level"
                name="level"
                :options="options.levels"
                :default-value="event?.level ?? 'district'"
            />
        </FormField>
        <FormField label="Status" for="event-status" :error="errors.status">
            <NativeSelect
                id="event-status"
                v-model="status"
                name="status"
                :options="statusOptions"
            />
        </FormField>
        <FormField label="Venue" for="event-venue" :error="errors.venue_id">
            <NativeSelect
                id="event-venue"
                name="venue_id"
                :options="options.venues"
                :default-value="event?.venue_id ?? options.venues[0]?.value"
            />
        </FormField>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <FormField
            label="First day"
            for="event-start"
            :error="errors.starts_on"
        >
            <Input
                id="event-start"
                type="date"
                name="starts_on"
                :default-value="event?.starts_on"
                required
            />
        </FormField>
        <FormField label="Last day" for="event-end" :error="errors.ends_on">
            <Input
                id="event-end"
                type="date"
                name="ends_on"
                :default-value="event?.ends_on"
                required
            />
        </FormField>
        <FormField
            v-if="detail.uses_entries"
            label="Entries close"
            for="event-deadline"
            optional
            :error="errors.entry_deadline"
        >
            <Input
                id="event-deadline"
                type="datetime-local"
                name="entry_deadline"
                :default-value="event?.entry_deadline ?? undefined"
            />
        </FormField>
    </div>

    <FormField label="Notes" for="event-notes" optional :error="errors.notes">
        <textarea
            id="event-notes"
            name="notes"
            rows="3"
            :value="event?.notes ?? ''"
            class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
            placeholder="Anything staff and officials should know"
        />
    </FormField>
</template>
