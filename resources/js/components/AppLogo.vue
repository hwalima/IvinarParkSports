<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const venue = usePage().props.venue;
</script>

<template>
    <div
        class="flex aspect-square size-8 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground"
    >
        <AppLogoIcon class="size-6" />
    </div>
    <div class="ml-1 grid flex-1 text-left leading-none">
        <span
            class="line-clamp-2 font-display text-sm leading-tight font-bold tracking-wide uppercase"
            >{{ venue.name }}</span
        >
        <span class="mt-0.5 h-0.5 w-10 bg-sidebar-primary" aria-hidden="true" />
    </div>
</template>
