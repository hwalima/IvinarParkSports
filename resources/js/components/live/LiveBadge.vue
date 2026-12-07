<script setup lang="ts">
import { computed } from 'vue';
import type { LiveStatus } from '@/lib/live/useLive';

/** "Live" with a pulse when the socket is up; "Auto-updating" when polling. */
const props = defineProps<{ status: LiveStatus }>();

const text = computed(
    () =>
        ({
            live: 'Live',
            polling: 'Auto-updating',
            offline: 'Reconnecting…',
        })[props.status],
);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-semibold tracking-wider uppercase"
        :class="
            status === 'offline'
                ? 'border-bad/40 text-bad'
                : 'border-ok/40 text-ok'
        "
        role="status"
    >
        <span class="relative flex size-2">
            <span
                v-if="status !== 'offline'"
                class="absolute inset-0 animate-ping rounded-full bg-ok/60"
            />
            <span
                class="relative size-2 rounded-full"
                :class="status === 'offline' ? 'bg-bad' : 'bg-ok'"
            />
        </span>
        {{ text }}
    </span>
</template>
