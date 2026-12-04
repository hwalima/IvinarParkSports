<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

defineProps<{
    label: string;
    for?: string;
    error?: string;
    hint?: string;
    optional?: boolean;
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <div :class="cn('grid content-start gap-1.5', $props.class)">
        <Label :for="$props.for" class="flex items-baseline gap-1.5">
            {{ label }}
            <span
                v-if="optional"
                class="text-xs font-normal text-muted-foreground"
                >optional</span
            >
        </Label>
        <slot />
        <p v-if="hint && !error" class="text-xs text-muted-foreground">
            {{ hint }}
        </p>
        <InputError :message="error" />
    </div>
</template>
