<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { clock } from '@/lib/judge/clock';
import { formatTime } from '@/lib/judge/timing';

/**
 * The race clock: time since the START on the synced clock, drawn every
 * frame while the race runs. Shows tenths, like a hand-held watch.
 *
 * Once the heat is closed (provisional or later) the race is over: the
 * clock stops ticking instead of counting up for ever (blueprint 05 §10).
 */
const props = withDefaults(
    defineProps<{
        start: number | null;
        size?: 'xl' | 'lg' | 'md';
        stopped?: boolean;
    }>(),
    { size: 'xl', stopped: false },
);

const text = ref('0.0');
let frame = 0;

function draw(): void {
    if (props.stopped) {
        text.value = 'Race over';

        return;
    }
    if (props.start === null) {
        text.value = '0.0';

        return;
    }
    const ms = Math.max(0, clock.now() - props.start);
    text.value = formatTime(ms, 1) || '0.0';
    frame = requestAnimationFrame(draw);
}

function restart(): void {
    cancelAnimationFrame(frame);
    draw();
}

onMounted(restart);
watch(() => [props.start, props.stopped], restart);
onBeforeUnmount(() => cancelAnimationFrame(frame));
</script>

<template>
    <div
        class="font-display leading-none font-bold tracking-tight tabular transition-colors duration-500"
        :class="[
            stopped || start === null ? 'text-white/25' : 'text-white',
            stopped
                ? 'text-5xl uppercase sm:text-6xl'
                : size === 'xl'
                  ? 'text-7xl sm:text-8xl'
                  : size === 'lg'
                    ? 'text-5xl sm:text-6xl'
                    : 'text-3xl',
        ]"
        aria-live="off"
    >
        {{ text }}
    </div>
</template>
