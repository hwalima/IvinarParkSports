<script setup lang="ts">
import type { PerformanceRow, TrackAthlete } from '@/lib/judge/track';

/**
 * One athlete in a heat: lane, bib, name and any code against them.
 */
defineProps<{
    athlete: TrackAthlete;
    row?: PerformanceRow;
    disabled?: boolean;
    active?: boolean;
}>();

const emit = defineEmits<{ select: [] }>();
</script>

<template>
    <button
        type="button"
        :disabled="disabled"
        class="flex min-h-16 w-full items-center gap-3 rounded-2xl border p-2 text-left transition active:scale-[0.99] disabled:cursor-default"
        :class="[
            active
                ? 'border-gold bg-gold/10'
                : 'border-white/10 bg-white/[0.03] enabled:hover:bg-white/[0.07]',
            row?.status === 'dns' || row?.status === 'dq' ? 'opacity-60' : '',
        ]"
        @click="emit('select')"
    >
        <div
            class="grid size-12 shrink-0 place-items-center rounded-xl font-display text-2xl font-bold"
            :class="active ? 'bg-gold text-ink' : 'bg-white/10'"
        >
            {{ athlete.lane ?? athlete.position }}
        </div>
        <div class="min-w-0 flex-1">
            <div class="flex items-center gap-2">
                <span
                    v-if="athlete.bib"
                    class="rounded bg-white/10 px-1.5 text-xs text-white/70 tabular"
                    >{{ athlete.bib }}</span
                >
                <span
                    class="truncate font-semibold"
                    :class="row?.status === 'dns' ? 'line-through' : ''"
                    >{{ athlete.name }}</span
                >
            </div>
            <div class="truncate text-xs text-white/50">
                {{ athlete.school }}
            </div>
        </div>
        <div class="flex shrink-0 items-center gap-1.5">
            <span
                v-if="row?.warned"
                class="h-7 w-5 rounded-sm bg-amber-400 shadow"
                title="Warning card"
            />
            <span
                v-if="row && row.status !== 'ok'"
                class="rounded-full px-2 py-0.5 text-xs font-bold uppercase"
                :class="
                    row.status === 'dq'
                        ? 'bg-bad text-white'
                        : 'bg-white/15 text-white'
                "
                >{{ row.status }}</span
            >
            <span
                v-if="row?.pending"
                class="size-2 rounded-full bg-gold"
                title="Not sent yet"
            />
            <slot />
        </div>
    </button>
</template>
