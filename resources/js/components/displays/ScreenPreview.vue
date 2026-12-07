<script setup lang="ts">
import { useElementSize } from '@vueuse/core';
import { computed, ref } from 'vue';

/**
 * The real screen page, shrunk into the card: what you see here is what
 * the screen shows, live.
 */
const props = defineProps<{
    url: string;
    width: number;
    height: number;
    version: number;
}>();

const box = ref<HTMLElement | null>(null);
const { width: boxWidth } = useElementSize(box);
const scale = computed(() => (boxWidth.value || 320) / props.width);
const loaded = ref(false);
</script>

<template>
    <div
        ref="box"
        class="relative w-full overflow-hidden rounded-lg bg-black ring-1 ring-black/10"
        :style="{ aspectRatio: `${width} / ${height}` }"
    >
        <iframe
            :key="`${url}-${width}-${height}`"
            :src="`${url}?preview=1`"
            :title="`Preview of ${url}`"
            loading="lazy"
            tabindex="-1"
            class="pointer-events-none absolute top-0 left-0 origin-top-left border-0 transition-opacity duration-500"
            :class="loaded ? 'opacity-100' : 'opacity-0'"
            :style="{
                width: `${width}px`,
                height: `${height}px`,
                transform: `scale(${scale})`,
            }"
            @load="loaded = true"
        />
        <div v-if="!loaded" class="absolute inset-0 animate-pulse bg-ink-800" />
    </div>
</template>
