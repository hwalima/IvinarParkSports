<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import type { HTMLAttributes } from 'vue';
import { ref, watch } from 'vue';
import { cn } from '@/lib/utils';
import type { Option } from '@/types/arena';

/**
 * A real <select>: submits with plain forms and opens the phone's own
 * picker on mobile, styled to match the inputs. Works with v-model or
 * uncontrolled with `defaultValue`.
 */
const props = defineProps<{
    options: Option[];
    name?: string;
    id?: string;
    placeholder?: string;
    defaultValue?: string | number | null;
    invalid?: boolean;
    class?: HTMLAttributes['class'];
}>();

defineOptions({ inheritAttrs: false });

const model = defineModel<string>();

function initial(): string {
    if (model.value !== undefined) {
        return model.value;
    }

    if (
        props.defaultValue !== undefined &&
        props.defaultValue !== null &&
        props.defaultValue !== ''
    ) {
        return String(props.defaultValue);
    }

    return props.placeholder !== undefined
        ? ''
        : (props.options[0]?.value ?? '');
}

const value = ref(initial());

watch(model, (next) => {
    if (next !== undefined && next !== value.value) {
        value.value = next;
    }
});

watch(value, (next) => {
    if (next !== model.value) {
        model.value = next;
    }
});
</script>

<template>
    <div :class="cn('relative', props.class)">
        <select
            v-bind="$attrs"
            :id="id"
            v-model="value"
            :name="name"
            :aria-invalid="invalid || undefined"
            class="h-9 w-full appearance-none rounded-md border border-input bg-transparent py-1 pr-9 pl-3 text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive dark:bg-input/30 [&>option]:bg-background"
        >
            <option v-if="placeholder !== undefined" value="">
                {{ placeholder }}
            </option>
            <option
                v-for="option in options"
                :key="option.value"
                :value="option.value"
            >
                {{ option.label }}
            </option>
        </select>
        <ChevronDown
            class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground"
        />
    </div>
</template>
