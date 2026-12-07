<script setup lang="ts">
import { computed, ref } from 'vue';
import FormField from '@/components/arena/FormField.vue';
import NativeSelect from '@/components/arena/NativeSelect.vue';
import SwitchField from '@/components/arena/SwitchField.vue';
import { Input } from '@/components/ui/input';
import { formatTime } from '@/lib/format';
import type { DisplaySettings } from '@/lib/live/types';
import { SIZE_PRESETS } from './types';
import type { ConsoleDisplay, ConsoleUnit, LayoutOption } from './types';

const props = defineProps<{
    display: ConsoleDisplay | null;
    events: { id: number; name: string; status_label: string }[];
    units: ConsoleUnit[];
    layouts: LayoutOption[];
    defaults: DisplaySettings;
    errors: Record<string, string>;
}>();

const options = props.display?.options ?? props.defaults;
const layout = ref(props.display?.layout ?? 'auto');
const eventId = ref(
    props.display?.event_id ? String(props.display.event_id) : '',
);
const unitId = ref(props.display?.unit_id ? String(props.display.unit_id) : '');
const width = ref(String(props.display?.width ?? 1920));
const height = ref(String(props.display?.height ?? 1080));

const preset = computed({
    get: () => {
        const match = SIZE_PRESETS.findIndex(
            (p) =>
                String(p.width) === width.value &&
                String(p.height) === height.value,
        );

        return match >= 0 ? String(match) : 'custom';
    },
    set: (value: string) => {
        const p = SIZE_PRESETS[Number(value)];
        if (p) {
            width.value = String(p.width);
            height.value = String(p.height);
        }
    },
});

const unitOptions = computed(() =>
    props.units
        .filter((u) => !eventId.value || String(u.event_id) === eventId.value)
        .map((u) => ({
            value: String(u.id),
            label: `${u.scheduled_at ? formatTime(u.scheduled_at) + ' · ' : ''}${u.title}${u.label ? ' · ' + u.label : ''} (${u.status_label})`,
        })),
);
</script>

<template>
    <FormField
        label="Name"
        for="name"
        :error="errors.name"
        hint="So you can tell the screens apart, like Main LED or Pavilion TV."
    >
        <Input
            id="name"
            name="name"
            :default-value="display?.name"
            required
            maxlength="80"
            placeholder="Main LED"
        />
    </FormField>

    <fieldset class="grid gap-2">
        <legend class="mb-1 text-sm font-medium">What it shows</legend>
        <input type="hidden" name="layout" :value="layout" />
        <div class="grid gap-2 sm:grid-cols-2">
            <button
                v-for="option in layouts"
                :key="option.value"
                type="button"
                class="rounded-lg border p-3 text-left transition hover:border-gold focus-visible:ring-4 focus-visible:ring-gold/40 focus-visible:outline-none"
                :class="
                    layout === option.value
                        ? 'border-gold bg-gold/10 ring-1 ring-gold'
                        : ''
                "
                :aria-pressed="layout === option.value"
                @click="layout = option.value"
            >
                <span class="block text-sm font-semibold">{{
                    option.label
                }}</span>
                <span class="mt-0.5 block text-xs text-muted-foreground">{{
                    option.description
                }}</span>
            </button>
        </div>
        <p v-if="errors.layout" class="text-sm text-bad">{{ errors.layout }}</p>
    </fieldset>

    <div class="grid gap-4 sm:grid-cols-2">
        <FormField
            label="Meet"
            for="event_id"
            :error="errors.event_id"
            optional
            hint="Leave on automatic to follow whichever meet is on."
        >
            <NativeSelect
                id="event_id"
                v-model="eventId"
                name="event_id"
                placeholder="Automatic: the meet on today"
                :options="
                    events.map((e) => ({
                        value: String(e.id),
                        label: `${e.name} (${e.status_label})`,
                    }))
                "
            />
        </FormField>
        <FormField
            v-if="layout === 'unit'"
            label="Heat or flight"
            for="unit_id"
            :error="errors.unit_id"
        >
            <NativeSelect
                id="unit_id"
                v-model="unitId"
                name="unit_id"
                placeholder="Pick one"
                :options="unitOptions"
            />
        </FormField>
        <input v-else type="hidden" name="unit_id" :value="unitId" />
    </div>

    <FormField
        v-if="layout === 'message'"
        label="Message"
        for="message"
        :error="errors['options.message']"
        hint="Short and big: up to 160 characters."
    >
        <Input
            id="message"
            name="options[message]"
            :default-value="options.message"
            maxlength="160"
            placeholder="Prize giving at 4 pm"
        />
    </FormField>
    <input
        v-else
        type="hidden"
        name="options[message]"
        :value="options.message"
    />

    <div class="grid gap-4 sm:grid-cols-[1fr_auto_auto]">
        <FormField
            label="Screen size"
            for="preset"
            hint="The screen's real resolution, in pixels."
        >
            <NativeSelect
                id="preset"
                v-model="preset"
                :options="[
                    ...SIZE_PRESETS.map((p, i) => ({
                        value: String(i),
                        label: p.label,
                    })),
                    { value: 'custom', label: 'Custom size' },
                ]"
            />
        </FormField>
        <FormField label="Width" for="width" :error="errors.width">
            <Input
                id="width"
                v-model="width"
                name="width"
                type="number"
                min="320"
                max="7680"
                class="w-28 tabular"
            />
        </FormField>
        <FormField label="Height" for="height" :error="errors.height">
            <Input
                id="height"
                v-model="height"
                name="height"
                type="number"
                min="160"
                max="4320"
                class="w-28 tabular"
            />
        </FormField>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <FormField
            label="Rows per page"
            for="rows"
            :error="errors['options.rows']"
            hint="At most 8, so names stay big enough to read."
        >
            <Input
                id="rows"
                name="options[rows]"
                type="number"
                min="3"
                max="8"
                :default-value="options.rows"
                class="tabular"
            />
        </FormField>
        <FormField
            label="Seconds per page"
            for="rotate"
            :error="errors['options.rotate_seconds']"
            hint="Long lists turn the page instead of shrinking."
        >
            <Input
                id="rotate"
                name="options[rotate_seconds]"
                type="number"
                min="4"
                max="120"
                :default-value="options.rotate_seconds"
                class="tabular"
            />
        </FormField>
    </div>

    <div class="grid gap-2 sm:grid-cols-2">
        <SwitchField
            name="options[night]"
            label="Night mode"
            description="Dims the screen after dark."
            :default-value="options.night"
        />
        <SwitchField
            name="options[transparent]"
            label="Transparent"
            description="No background, for an OBS overlay."
            :default-value="options.transparent"
        />
        <SwitchField
            name="options[show_clock]"
            label="Show the clock"
            description="Time of day on idle screens."
            :default-value="options.show_clock"
        />
    </div>
</template>
