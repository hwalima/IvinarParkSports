<script setup lang="ts">
import { TriangleAlert } from '@lucide/vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

/**
 * "Are you sure?" on the pad, for removals, retirements and odd marks.
 */
withDefaults(
    defineProps<{
        title: string;
        description?: string;
        confirmLabel?: string;
        danger?: boolean;
    }>(),
    { description: undefined, confirmLabel: 'Confirm', danger: true },
);

const emit = defineEmits<{ confirm: [] }>();
const open = defineModel<boolean>('open', { default: false });

function confirm(): void {
    open.value = false;
    emit('confirm');
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="dark border-white/10 bg-ink-800 text-white sm:max-w-md"
            :show-close-button="false"
        >
            <div class="flex gap-4">
                <div
                    class="grid size-12 shrink-0 animate-in place-items-center rounded-full duration-500 zoom-in-50"
                    :class="
                        danger
                            ? 'bg-bad/20 text-red-300'
                            : 'bg-gold/20 text-gold'
                    "
                >
                    <TriangleAlert class="size-6" />
                </div>
                <div class="grid gap-1.5">
                    <DialogTitle
                        class="font-display text-2xl font-bold tracking-wide uppercase"
                        >{{ title }}</DialogTitle
                    >
                    <DialogDescription
                        v-if="description"
                        class="text-white/70"
                        >{{ description }}</DialogDescription
                    >
                </div>
            </div>
            <slot />
            <div class="mt-3 grid grid-cols-2 gap-3">
                <button
                    type="button"
                    class="h-14 rounded-2xl border border-white/15 font-semibold text-white/80 transition hover:bg-white/10 active:scale-95"
                    @click="open = false"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="h-14 rounded-2xl font-bold transition active:scale-95"
                    :class="
                        danger
                            ? 'bg-bad text-white hover:bg-red-500'
                            : 'bg-gold text-ink hover:brightness-110'
                    "
                    @click="confirm"
                >
                    {{ confirmLabel }}
                </button>
            </div>
        </DialogContent>
    </Dialog>
</template>
