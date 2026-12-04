<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { TriangleAlert } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import type { RouteDefinition } from '@/wayfinder';

/**
 * "Are you sure?" before a delete (or any irreversible action). Errors from
 * the server (e.g. "this school still has athletes") show as a toast.
 */
const props = withDefaults(
    defineProps<{
        title: string;
        description?: string;
        confirmLabel?: string;
        action: RouteDefinition<'delete' | 'post' | 'put'> | null;
    }>(),
    { description: undefined, confirmLabel: 'Delete' },
);

const emit = defineEmits<{ done: [] }>();
const open = defineModel<boolean>('open', { default: false });
const busy = ref(false);

function confirm(): void {
    if (!props.action) {
        return;
    }

    router.visit(props.action.url, {
        method: props.action.method,
        preserveScroll: true,
        onStart: () => (busy.value = true),
        onSuccess: () => {
            open.value = false;
            emit('done');
        },
        onError: (errors) => {
            toast.error(Object.values(errors)[0] ?? 'That did not work.');
            open.value = false;
        },
        onFinish: () => (busy.value = false),
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md" :show-close-button="false">
            <div class="flex gap-4">
                <div
                    class="grid size-11 shrink-0 animate-in place-items-center rounded-full bg-destructive/10 text-destructive duration-500 zoom-in-50"
                >
                    <TriangleAlert class="size-5" />
                </div>
                <div class="grid gap-1.5">
                    <DialogTitle class="text-lg font-semibold">{{
                        title
                    }}</DialogTitle>
                    <DialogDescription v-if="description">{{
                        description
                    }}</DialogDescription>
                </div>
            </div>
            <div
                class="mt-2 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"
            >
                <Button variant="ghost" :disabled="busy" @click="open = false"
                    >Cancel</Button
                >
                <Button variant="destructive" :disabled="busy" @click="confirm">
                    <Spinner v-if="busy" />
                    {{ confirmLabel }}
                </Button>
            </div>
        </DialogContent>
    </Dialog>
</template>
