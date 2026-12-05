<script setup lang="ts">
import { ImagePlus, Trash2 } from '@lucide/vue';
import { onBeforeUnmount, ref } from 'vue';
import { cn } from '@/lib/utils';

/**
 * Drag-and-drop or click to choose an image, with a live preview. Sends the
 * file under `name`, and `removeName=1` when the current image is removed.
 */
const props = withDefaults(
    defineProps<{
        name: string;
        removeName?: string;
        currentUrl?: string | null;
        shape?: 'circle' | 'square';
        hint?: string;
    }>(),
    {
        shape: 'square',
        removeName: undefined,
        currentUrl: null,
        hint: 'PNG, JPG or WebP',
    },
);

const input = ref<HTMLInputElement | null>(null);
const preview = ref<string | null>(props.currentUrl);
const removed = ref(false);
const dragging = ref(false);
let objectUrl: string | null = null;

function show(file: File | undefined): void {
    if (!file) {
        return;
    }

    if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
    }

    objectUrl = URL.createObjectURL(file);
    preview.value = objectUrl;
    removed.value = false;
}

function onChange(event: Event): void {
    show((event.target as HTMLInputElement).files?.[0]);
}

function onDrop(event: DragEvent): void {
    dragging.value = false;
    const file = event.dataTransfer?.files?.[0];

    if (file && input.value) {
        const transfer = new DataTransfer();
        transfer.items.add(file);
        input.value.files = transfer.files;
        show(file);
    }
}

function clear(): void {
    if (input.value) {
        input.value.value = '';
    }

    preview.value = null;
    removed.value = true;
}

onBeforeUnmount(() => {
    if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
    }
});
</script>

<template>
    <div class="flex items-center gap-4">
        <button
            type="button"
            :class="
                cn(
                    'group relative grid size-20 shrink-0 place-items-center overflow-hidden border-2 border-dashed transition-all duration-300',
                    shape === 'circle' ? 'rounded-full' : 'rounded-xl',
                    dragging
                        ? 'scale-105 border-gold bg-gold/10'
                        : 'border-border hover:border-gold hover:bg-muted/60',
                )
            "
            aria-label="Choose image"
            @click="input?.click()"
            @dragover.prevent="dragging = true"
            @dragleave="dragging = false"
            @drop.prevent="onDrop"
        >
            <Transition
                enter-active-class="transition duration-300"
                enter-from-class="opacity-0 scale-90"
                leave-active-class="transition duration-200"
                leave-to-class="opacity-0"
                mode="out-in"
            >
                <img
                    v-if="preview"
                    :key="preview"
                    :src="preview"
                    alt=""
                    class="size-full object-cover"
                />
                <ImagePlus
                    v-else
                    class="size-6 text-muted-foreground transition-transform group-hover:scale-110"
                />
            </Transition>
        </button>
        <div class="grid gap-1 text-sm">
            <button
                type="button"
                class="text-left font-medium underline-offset-4 hover:underline"
                @click="input?.click()"
            >
                {{ preview ? 'Change image' : 'Upload image' }}
            </button>
            <span class="text-xs text-muted-foreground"
                >{{ hint }} · or drag it onto the box</span
            >
            <button
                v-if="preview"
                type="button"
                class="inline-flex items-center gap-1 text-left text-xs text-destructive hover:underline"
                @click="clear"
            >
                <Trash2 class="size-3" /> Remove
            </button>
        </div>
        <input
            ref="input"
            type="file"
            :name="name"
            accept="image/png,image/jpeg,image/webp"
            class="hidden"
            @change="onChange"
        />
        <input
            v-if="removeName && removed"
            type="hidden"
            :name="removeName"
            value="1"
        />
    </div>
</template>
