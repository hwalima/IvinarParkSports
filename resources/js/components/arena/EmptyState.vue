<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{
    icon: Component;
    title: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="flex animate-rise flex-col items-center rounded-2xl border border-dashed px-6 py-14 text-center"
    >
        <div class="relative mb-5">
            <span
                class="absolute inset-0 animate-ping rounded-full bg-gold/25 [animation-duration:2.4s]"
            />
            <div
                class="relative grid size-14 place-items-center rounded-full bg-ink text-gold"
            >
                <component :is="icon" class="size-6" />
            </div>
        </div>
        <h3 class="font-display text-xl font-bold tracking-wide uppercase">
            {{ title }}
        </h3>
        <p
            v-if="description"
            class="mt-1 max-w-sm text-sm text-muted-foreground"
        >
            {{ description }}
        </p>
        <div v-if="$slots.default" class="mt-5 flex flex-wrap gap-2">
            <slot />
        </div>
    </div>
</template>
