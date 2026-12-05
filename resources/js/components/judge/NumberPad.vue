<script setup lang="ts">
import { Delete } from '@lucide/vue';

/**
 * A big-key number pad for measured marks: thumbs, gloves, sunlight.
 */
const value = defineModel<string>({ required: true });

const props = withDefaults(
    defineProps<{ maxLength?: number; disabled?: boolean }>(),
    {
        maxLength: 6,
        disabled: false,
    },
);

const keys = ['7', '8', '9', '4', '5', '6', '1', '2', '3', '.', '0'];

function press(key: string): void {
    if (props.disabled) {
        return;
    }
    if (key === '.' && value.value.includes('.')) {
        return;
    }
    if (value.value.length >= props.maxLength) {
        return;
    }
    // Two decimals at most: field marks are measured to the centimetre.
    const decimals = value.value.split('.')[1];
    if (decimals !== undefined && decimals.length >= 2) {
        return;
    }
    value.value = value.value === '' && key === '.' ? '0.' : value.value + key;
    navigator.vibrate?.(8);
}

function back(): void {
    if (!props.disabled) {
        value.value = value.value.slice(0, -1);
    }
}

defineExpose({ press, back });
</script>

<template>
    <div class="grid grid-cols-3 gap-2">
        <button
            v-for="key in keys"
            :key="key"
            type="button"
            :disabled="disabled"
            class="h-16 rounded-2xl border border-white/10 bg-white/[0.06] font-display text-3xl font-bold text-white transition duration-150 select-none hover:bg-white/10 active:scale-95 active:bg-gold active:text-ink disabled:opacity-40"
            @click="press(key)"
        >
            {{ key }}
        </button>
        <button
            type="button"
            :disabled="disabled"
            aria-label="Delete last digit"
            class="grid h-16 place-items-center rounded-2xl border border-white/10 bg-white/[0.06] text-white/80 transition duration-150 select-none hover:bg-white/10 active:scale-95 disabled:opacity-40"
            @click="back"
        >
            <Delete class="size-7" />
        </button>
    </div>
</template>
