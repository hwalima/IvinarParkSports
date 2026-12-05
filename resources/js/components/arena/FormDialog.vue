<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import type { RouteFormDefinition } from '@/wayfinder';

/**
 * Create/edit form in a dialog. On phones it rises from the bottom as a
 * sheet; on larger screens it zooms in at the centre. Closes on success.
 */
const props = withDefaults(
    defineProps<{
        title: string;
        description?: string;
        form: RouteFormDefinition<'post' | 'put' | 'patch' | 'get'>;
        submitLabel?: string;
        size?: 'md' | 'lg' | 'xl';
        formKey?: string | number;
    }>(),
    { description: undefined, submitLabel: 'Save', size: 'md', formKey: 0 },
);

const emit = defineEmits<{ success: [] }>();
const open = defineModel<boolean>('open', { default: false });

const width = computed(
    () =>
        ({
            md: 'sm:max-w-lg',
            lg: 'sm:max-w-2xl',
            xl: 'sm:max-w-4xl',
        })[props.size],
);

function onSuccess(): void {
    open.value = false;
    emit('success');
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            :class="
                cn(
                    'flex max-h-[92dvh] flex-col gap-0 overflow-hidden p-0',
                    'max-sm:top-auto max-sm:bottom-0 max-sm:left-0 max-sm:max-w-full max-sm:translate-x-0 max-sm:translate-y-0 max-sm:rounded-b-none max-sm:data-[state=closed]:slide-out-to-bottom max-sm:data-[state=open]:slide-in-from-bottom',
                    width,
                )
            "
        >
            <div
                class="h-1 w-full shrink-0 bg-gradient-to-r from-gold via-gold/60 to-transparent"
                aria-hidden="true"
            />
            <Form
                :key="formKey"
                v-bind="form"
                :options="{ preserveScroll: true }"
                class="flex min-h-0 flex-1 flex-col"
                v-slot="{ errors, processing }"
                @success="onSuccess"
            >
                <div class="px-6 pt-5 pb-2">
                    <DialogTitle
                        class="font-display text-2xl font-bold tracking-wide uppercase"
                    >
                        {{ title }}
                    </DialogTitle>
                    <DialogDescription v-if="description" class="mt-1">
                        {{ description }}
                    </DialogDescription>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto px-6 py-4">
                    <div class="grid gap-4">
                        <slot :errors="errors" :processing="processing" />
                    </div>
                </div>

                <div
                    class="flex shrink-0 flex-col-reverse gap-2 border-t bg-muted/40 px-6 py-4 sm:flex-row sm:justify-end"
                >
                    <Button type="button" variant="ghost" @click="open = false">
                        Cancel
                    </Button>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        {{ submitLabel }}
                    </Button>
                </div>
            </Form>
        </DialogContent>
    </Dialog>
</template>
