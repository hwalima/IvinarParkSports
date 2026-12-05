<script setup lang="ts">
import { CloudOff, LogIn, RefreshCw } from '@lucide/vue';
import { useNow } from '@vueuse/core';
import { computed } from 'vue';
import type { WorkerStatus } from '@/lib/judge/outbox';

/**
 * Is this pad's work safe on the server? Green: everything sent.
 * Gold with a count: changes saved on this device, still to send.
 */
const props = defineProps<{
    status: WorkerStatus;
    online: boolean;
    unsent: number;
    lastSync: number | null;
}>();

const emit = defineEmits<{ retry: [] }>();
const now = useNow({ interval: 5000 });

const ago = computed(() => {
    if (props.lastSync === null) {
        return '';
    }
    const seconds = Math.max(
        0,
        Math.round((now.value.getTime() - props.lastSync) / 1000),
    );

    return seconds < 10
        ? 'just now'
        : seconds < 60
          ? `${seconds}s ago`
          : `${Math.round(seconds / 60)}m ago`;
});

const tone = computed(() => {
    if (props.status === 'signed-out') {
        return 'border-bad/60 bg-bad/15 text-red-200';
    }
    if (!props.online || props.status === 'offline') {
        return 'border-warning/60 bg-warning/15 text-amber-200';
    }
    if (props.unsent > 0) {
        return 'border-gold/60 bg-gold/15 text-gold';
    }

    return 'border-ok/50 bg-ok/15 text-green-300';
});
</script>

<template>
    <button
        type="button"
        class="inline-flex h-10 items-center gap-2 rounded-full border px-3 text-xs font-semibold transition-colors duration-300"
        :class="tone"
        :title="
            unsent > 0 ? 'Tap to send now' : 'All changes are on the server'
        "
        @click="emit('retry')"
    >
        <template v-if="status === 'signed-out'">
            <LogIn class="size-4" />
            Signed out: sign in again
        </template>
        <template v-else-if="!online || status === 'offline'">
            <CloudOff class="size-4" />
            Offline
            <span
                v-if="unsent > 0"
                class="rounded-full bg-black/30 px-1.5 tabular"
                >{{ unsent }} saved here</span
            >
        </template>
        <template v-else-if="unsent > 0 || status === 'sending'">
            <RefreshCw
                class="size-4"
                :class="status === 'sending' ? 'animate-spin' : ''"
            />
            Sending
            <span
                v-if="unsent > 0"
                class="rounded-full bg-black/30 px-1.5 tabular"
                >{{ unsent }}</span
            >
        </template>
        <template v-else>
            <span class="relative flex size-2.5">
                <span
                    class="absolute inline-flex size-full animate-ping rounded-full bg-green-400 opacity-60"
                />
                <span
                    class="relative inline-flex size-2.5 rounded-full bg-green-400"
                />
            </span>
            Synced <span class="font-normal opacity-70">{{ ago }}</span>
        </template>
    </button>
</template>
