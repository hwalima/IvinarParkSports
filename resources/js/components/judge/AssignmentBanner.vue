<script setup lang="ts">
import { Eye, UserCheck } from '@lucide/vue';
import type { PadAssignment } from '@/lib/judge/device';

/**
 * One writer per heat or flight (blueprint 05 §11). Shows whether this
 * official writes here, or only watches because someone else is assigned.
 */
defineProps<{ assignment: PadAssignment | null | undefined }>();
</script>

<template>
    <Transition
        appear
        enter-active-class="transition duration-300"
        enter-from-class="opacity-0 -translate-y-2"
    >
        <div
            v-if="assignment?.assigned && !assignment.writer"
            class="flex items-start gap-3 rounded-2xl border border-warning/60 bg-warning/10 p-4"
        >
            <Eye class="mt-0.5 size-5 shrink-0 text-amber-300" />
            <div class="min-w-0 flex-1">
                <div class="font-semibold">Watch only</div>
                <div class="text-sm text-white/70">
                    {{ assignment.message }}
                </div>
            </div>
        </div>
        <div
            v-else-if="assignment?.assigned"
            class="flex items-center gap-2 px-1 text-sm text-white/60"
        >
            <UserCheck class="size-4 text-emerald-300" />
            You are the assigned writer here.
        </div>
    </Transition>
</template>
