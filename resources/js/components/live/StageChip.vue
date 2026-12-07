<script setup lang="ts">
import { STAGE_LABEL } from '@/lib/live/types';
import type { ItemStage } from '@/lib/live/types';

defineProps<{ stage: ItemStage; label?: string }>();

const tone: Record<ItemStage, string> = {
    upcoming: 'bg-muted text-muted-foreground',
    live: 'bg-bad text-white',
    started: 'bg-warning/15 text-warning',
    provisional: 'bg-warning/15 text-warning',
    official: 'bg-info/15 text-info',
    final: 'bg-ok/15 text-ok',
};
</script>

<template>
    <span
        class="inline-flex shrink-0 items-center gap-1.5 rounded-md px-2 py-0.5 text-[11px] font-bold tracking-wider whitespace-nowrap uppercase"
        :class="tone[stage]"
    >
        <span
            v-if="stage === 'live'"
            class="size-1.5 animate-pulse rounded-full bg-white"
        />
        {{ label ?? STAGE_LABEL[stage] }}
    </span>
</template>
