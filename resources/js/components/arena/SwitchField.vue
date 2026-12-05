<script setup lang="ts">
import { ref } from 'vue';
import { cn } from '@/lib/utils';

/**
 * An on/off switch that submits 1 or 0 under `name`, so "off" is sent too.
 */
const props = defineProps<{
    name: string;
    label: string;
    description?: string;
    defaultValue?: boolean;
}>();

const on = ref(props.defaultValue ?? false);
</script>

<template>
    <label
        class="flex cursor-pointer items-start justify-between gap-4 rounded-lg border p-3 transition-colors hover:bg-muted/50"
    >
        <span class="grid gap-0.5">
            <span class="text-sm font-medium">{{ label }}</span>
            <span v-if="description" class="text-xs text-muted-foreground">{{
                description
            }}</span>
        </span>
        <input type="hidden" :name="name" :value="on ? 1 : 0" />
        <button
            type="button"
            role="switch"
            :aria-checked="on"
            :aria-label="label"
            :class="
                cn(
                    'relative mt-0.5 inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors duration-300',
                    on ? 'bg-gold' : 'bg-muted-foreground/30',
                )
            "
            @click="on = !on"
        >
            <span
                :class="
                    cn(
                        'inline-block size-5 rounded-full bg-white shadow transition-transform duration-300 ease-[cubic-bezier(.2,.8,.2,1)]',
                        on ? 'translate-x-5.5' : 'translate-x-0.5',
                    )
                "
            />
        </button>
    </label>
</template>
