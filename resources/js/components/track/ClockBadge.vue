<script setup lang="ts">
import { Clock, RefreshCw } from '@lucide/vue';
import { computed } from 'vue';
import { clock } from '@/lib/judge/clock';

/**
 * How well this phone agrees with ARENA's clock. Tap to sync again.
 */
const quality = computed(() => {
    const rtt = clock.rtt.value;
    if (rtt === null) {
        return {
            tone: 'border-warning/60 bg-warning/15 text-amber-200',
            text: 'Clock not synced',
        };
    }
    const error = Math.max(1, Math.round(rtt / 2));

    return error <= 50
        ? {
              tone: 'border-ok/50 bg-ok/15 text-green-300',
              text: `Clock ±${error} ms`,
          }
        : {
              tone: 'border-warning/60 bg-warning/15 text-amber-200',
              text: `Clock ±${error} ms: weak network`,
          };
});
</script>

<template>
    <button
        type="button"
        class="inline-flex h-9 items-center gap-1.5 rounded-full border px-3 text-xs font-semibold transition"
        :class="quality.tone"
        title="Sync with ARENA's clock again"
        @click="clock.sync()"
    >
        <RefreshCw v-if="clock.syncing.value" class="size-3.5 animate-spin" />
        <Clock v-else class="size-3.5" />
        {{ quality.text }}
    </button>
</template>
