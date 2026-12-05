<script setup lang="ts">
import { X } from '@lucide/vue';
import { ref } from 'vue';
import { Input } from '@/components/ui/input';

const props = defineProps<{
    name: string;
    id?: string;
    defaultValue?: string | null;
}>();

const colour = ref(props.defaultValue ?? '');
</script>

<template>
    <div class="flex items-center gap-2">
        <label
            class="relative size-9 shrink-0 cursor-pointer overflow-hidden rounded-md border shadow-xs transition-transform hover:scale-105"
            :style="{ background: colour || 'transparent' }"
        >
            <span
                v-if="!colour"
                class="absolute inset-0 bg-[repeating-linear-gradient(45deg,transparent_0_4px,var(--color-muted)_4px_8px)]"
            />
            <input
                type="color"
                class="absolute inset-0 cursor-pointer opacity-0"
                :value="colour || '#fcb913'"
                aria-label="Pick a colour"
                @input="colour = ($event.target as HTMLInputElement).value"
            />
        </label>
        <Input
            :id="id"
            v-model="colour"
            :name="name"
            placeholder="#0a0a0a"
            maxlength="7"
            class="font-mono uppercase"
        />
        <button
            v-if="colour"
            type="button"
            class="rounded p-1 text-muted-foreground hover:text-foreground"
            aria-label="Clear colour"
            @click="colour = ''"
        >
            <X class="size-4" />
        </button>
    </div>
</template>
