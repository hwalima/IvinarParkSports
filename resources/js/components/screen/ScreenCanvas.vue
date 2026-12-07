<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * A fixed canvas (the screen's real pixel size, e.g. 1920×1080 or an LED
 * panel's 1536×768) scaled to fill the window. Every size inside is in
 * --u, one hundredth of the canvas height, so layouts look the same on any
 * screen. 3% safe margins keep text off the bezel.
 */
const props = defineProps<{
    width: number;
    height: number;
    night: boolean;
    transparent: boolean;
}>();

const scale = ref(1);
const fit = () => {
    scale.value = Math.min(
        window.innerWidth / props.width,
        window.innerHeight / props.height,
    );
};

onMounted(() => {
    fit();
    window.addEventListener('resize', fit);
});
onBeforeUnmount(() => window.removeEventListener('resize', fit));

const style = computed(() => ({
    width: `${props.width}px`,
    height: `${props.height}px`,
    transform: `translate(-50%, -50%) scale(${scale.value})`,
    '--u': `${props.height / 100}px`,
    '--w': `${props.width / 100}px`,
}));
</script>

<template>
    <div class="stage" :class="{ clear: transparent }">
        <div
            class="canvas"
            :class="{ night, clear: transparent }"
            :style="style"
        >
            <slot />
        </div>
    </div>
</template>

<style scoped>
.stage {
    position: fixed;
    inset: 0;
    overflow: hidden;
    background: #000;
    cursor: none;
}
.stage.clear {
    background: transparent;
}
.canvas {
    position: absolute;
    left: 50%;
    top: 50%;
    padding: calc(var(--u) * 3) calc(var(--w) * 3);
    box-sizing: border-box;
    overflow: hidden;
    background: #0a0a0a;
    color: #fff;
    transform-origin: center;
    transition: filter 0.6s ease;
}
.canvas.clear {
    background: transparent;
    text-shadow: 0 0.04em 0.12em rgb(0 0 0 / 0.8);
}
/* Night mode: an LED at full brightness glares after dark. */
.canvas.night {
    filter: brightness(0.62) saturate(0.9);
}
</style>
