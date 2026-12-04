<script setup lang="ts">
import FormField from '@/components/arena/FormField.vue';
import NativeSelect from '@/components/arena/NativeSelect.vue';
import { Input } from '@/components/ui/input';
import type { Meet, MeetOptions } from '@/types/arena';

defineProps<{
    options: MeetOptions;
    errors: Record<string, string>;
    meet?: Meet | null;
}>();
</script>

<template>
    <FormField label="Meet name" for="meet-name" :error="errors.name">
        <Input
            id="meet-name"
            name="name"
            :default-value="meet?.name"
            placeholder="NASH District Athletics 2027"
            required
            autofocus
        />
    </FormField>

    <div class="grid gap-4 sm:grid-cols-3">
        <FormField label="Level" for="meet-level" :error="errors.level">
            <NativeSelect
                id="meet-level"
                name="level"
                :options="options.levels"
                :default-value="meet?.level ?? 'district'"
            />
        </FormField>
        <FormField label="Status" for="meet-status" :error="errors.status">
            <NativeSelect
                id="meet-status"
                name="status"
                :options="options.statuses"
                :default-value="meet?.status ?? 'draft'"
            />
        </FormField>
        <FormField label="Venue" for="meet-venue" :error="errors.venue_id">
            <NativeSelect
                id="meet-venue"
                name="venue_id"
                :options="options.venues"
                :default-value="meet?.venue_id ?? options.venues[0]?.value"
            />
        </FormField>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <FormField label="First day" for="meet-start" :error="errors.starts_on">
            <Input
                id="meet-start"
                type="date"
                name="starts_on"
                :default-value="meet?.starts_on"
                required
            />
        </FormField>
        <FormField label="Last day" for="meet-end" :error="errors.ends_on">
            <Input
                id="meet-end"
                type="date"
                name="ends_on"
                :default-value="meet?.ends_on"
                required
            />
        </FormField>
        <FormField
            label="Entries close"
            for="meet-deadline"
            optional
            :error="errors.entry_deadline"
        >
            <Input
                id="meet-deadline"
                type="datetime-local"
                name="entry_deadline"
                :default-value="meet?.entry_deadline ?? undefined"
            />
        </FormField>
    </div>

    <FormField label="Notes" for="meet-notes" optional :error="errors.notes">
        <textarea
            id="meet-notes"
            name="notes"
            rows="3"
            :value="meet?.notes ?? ''"
            class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
            placeholder="Anything officials should know"
        />
    </FormField>
</template>
