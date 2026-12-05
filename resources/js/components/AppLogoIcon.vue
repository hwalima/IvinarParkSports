<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<!--
    ARENA mark: a running track seen from above, with the finish line.
    Draws in currentColor so it works in gold, ink or white.
-->
<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 40"
        fill="none"
        :class="className"
        v-bind="$attrs"
    >
        <rect
            x="2.5"
            y="8.5"
            width="35"
            height="23"
            rx="11.5"
            stroke="currentColor"
            stroke-width="3"
            fill="none"
        />
        <rect
            x="9"
            y="15"
            width="22"
            height="10"
            rx="5"
            stroke="currentColor"
            stroke-width="2.5"
            fill="none"
        />
        <path
            d="M26 7v9.5"
            stroke="currentColor"
            stroke-width="3"
            stroke-linecap="square"
        />
    </svg>
</template>
