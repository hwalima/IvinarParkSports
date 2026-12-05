<script setup lang="ts">
import { computed } from 'vue';
import { initials } from '@/lib/format';
import { cn } from '@/lib/utils';

/**
 * Logo/photo if there is one, otherwise initials on the given colour.
 */
const props = withDefaults(
    defineProps<{
        name: string;
        colour?: string | null;
        src?: string | null;
        size?: 'sm' | 'md' | 'lg';
        shape?: 'circle' | 'square';
    }>(),
    { colour: null, src: null, size: 'md', shape: 'circle' },
);

/** Pick black or white text for the background colour. */
const textColour = computed(() => {
    const hex = props.colour?.replace('#', '');

    if (!hex || hex.length !== 6) {
        return '#fcb913';
    }

    const [r, g, b] = [0, 2, 4].map((i) => parseInt(hex.slice(i, i + 2), 16));

    return (r * 299 + g * 587 + b * 114) / 1000 > 150 ? '#0a0a0a' : '#ffffff';
});
</script>

<template>
    <div
        :class="
            cn(
                'grid shrink-0 place-items-center overflow-hidden font-display font-bold tracking-wide ring-2 ring-background',
                shape === 'circle' ? 'rounded-full' : 'rounded-xl',
                {
                    'size-8 text-xs': size === 'sm',
                    'size-10 text-sm': size === 'md',
                    'size-14 text-lg': size === 'lg',
                },
            )
        "
        :style="{
            background: src ? undefined : (colour ?? '#0a0a0a'),
            color: textColour,
        }"
    >
        <img v-if="src" :src="src" :alt="name" class="size-full object-cover" />
        <span v-else>{{ initials(name) }}</span>
    </div>
</template>
