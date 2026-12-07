<script setup lang="ts">
import { computed } from 'vue';
import { raceClock, useServerNow } from '@/lib/live/clock';
import { clockTime } from '@/lib/format';

/** The race clock while a heat runs, otherwise the time of day. */
const props = defineProps<{ startAt?: number | null }>();

const now = useServerNow(100);

const text = computed(() =>
    props.startAt ? raceClock(now.value - props.startAt) : clockTime(now.value),
);
</script>

<template>
    <span class="clock" :class="{ running: startAt }">{{ text }}</span>
</template>

<style scoped>
.clock {
    font-family: var(--font-display);
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    letter-spacing: 0.02em;
}
.running {
    color: var(--color-gold);
}
</style>
