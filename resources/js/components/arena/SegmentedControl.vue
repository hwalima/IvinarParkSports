<script setup lang="ts" generic="T extends string">
import { useResizeObserver } from '@vueuse/core';
import { nextTick, onMounted, ref, watch } from 'vue';

/**
 * Pill tabs with a gold indicator that glides to the chosen option.
 */
const props = defineProps<{
    options: { value: T; label: string; count?: number | null }[];
    label?: string;
}>();

const model = defineModel<T>({ required: true });
const root = ref<HTMLElement | null>(null);
const indicator = ref({ left: 0, width: 0, ready: false });

function measure(): void {
    const el = root.value?.querySelector<HTMLElement>(
        `[data-value="${CSS.escape(String(model.value))}"]`,
    );

    if (el) {
        indicator.value = {
            left: el.offsetLeft,
            width: el.offsetWidth,
            ready: true,
        };
    }
}

onMounted(measure);
watch(
    () => [model.value, props.options],
    () => nextTick(measure),
    { deep: true },
);
useResizeObserver(root, measure);
</script>

<template>
    <div
        class="max-w-full shrink-0 [scrollbar-width:none] overflow-x-auto [&::-webkit-scrollbar]:hidden"
    >
        <div
            ref="root"
            role="tablist"
            :aria-label="label"
            class="relative inline-flex rounded-full border bg-muted/60 p-1"
        >
            <span
                class="absolute top-1 bottom-1 rounded-full bg-ink shadow-md transition-all duration-400 ease-[cubic-bezier(.2,.8,.2,1)] dark:bg-gold"
                :class="indicator.ready ? 'opacity-100' : 'opacity-0'"
                :style="{
                    left: `${indicator.left}px`,
                    width: `${indicator.width}px`,
                }"
                aria-hidden="true"
            />
            <button
                v-for="option in options"
                :key="option.value"
                type="button"
                role="tab"
                :data-value="option.value"
                :aria-selected="model === option.value"
                class="relative z-10 inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-sm font-medium whitespace-nowrap transition-colors duration-300"
                :class="
                    model === option.value
                        ? 'text-white dark:text-ink'
                        : 'text-muted-foreground hover:text-foreground'
                "
                @click="model = option.value"
            >
                {{ option.label }}
                <span
                    v-if="option.count !== undefined && option.count !== null"
                    class="rounded-full px-1.5 text-xs tabular transition-colors"
                    :class="
                        model === option.value
                            ? 'bg-gold text-ink dark:bg-ink dark:text-gold'
                            : 'bg-background'
                    "
                    >{{ option.count }}</span
                >
            </button>
        </div>
    </div>
</template>
