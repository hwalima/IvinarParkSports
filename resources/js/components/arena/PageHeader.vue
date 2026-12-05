<script setup lang="ts">
defineProps<{
    title: string;
    eyebrow?: string;
    description?: string;
}>();
</script>

<template>
    <header
        class="flex animate-rise flex-wrap items-end justify-between gap-x-6 gap-y-4"
    >
        <div class="min-w-0">
            <p
                v-if="eyebrow"
                class="mb-1 text-xs font-semibold tracking-[0.2em] text-muted-foreground uppercase"
            >
                {{ eyebrow }}
            </p>
            <h1
                class="font-display text-3xl leading-none font-bold tracking-wide uppercase md:text-4xl"
            >
                {{ title }}
            </h1>
            <span
                class="mt-3 block h-1 w-14 animate-sweep rounded-full bg-gold"
                aria-hidden="true"
            />
            <p
                v-if="description"
                class="mt-3 max-w-2xl text-sm text-muted-foreground"
            >
                {{ description }}
            </p>
            <slot name="meta" />
        </div>
        <div
            v-if="$slots.actions"
            class="flex w-full flex-wrap gap-2 sm:w-auto [&>*]:flex-1 sm:[&>*]:flex-none"
        >
            <slot name="actions" />
        </div>
    </header>
</template>
