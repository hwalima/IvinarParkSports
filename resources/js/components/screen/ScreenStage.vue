<script setup lang="ts">
import { STAGE_LABEL } from '@/lib/live/types';
import type { ItemStage } from '@/lib/live/types';

defineProps<{ stage: ItemStage; label?: string }>();
</script>

<template>
    <span class="stage" :data-stage="stage">
        <span v-if="stage === 'live'" class="dot" />
        {{ label ?? STAGE_LABEL[stage] }}
    </span>
</template>

<style scoped>
.stage {
    display: inline-flex;
    align-items: center;
    gap: 0.35em;
    padding: 0.12em 0.55em;
    border-radius: 0.25em;
    font-family: var(--font-display);
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    background: #2e2e2e;
    color: #fff;
    white-space: nowrap;
}
.stage[data-stage='live'] {
    background: #dc2626;
}
.stage[data-stage='provisional'],
.stage[data-stage='started'] {
    background: #d97706;
}
.stage[data-stage='official'] {
    background: #2563eb;
}
.stage[data-stage='final'] {
    background: #16a34a;
}
.dot {
    width: 0.5em;
    height: 0.5em;
    border-radius: 50%;
    background: #fff;
    animation: pulse 1.2s ease-in-out infinite;
}
@keyframes pulse {
    50% {
        opacity: 0.25;
    }
}
</style>
