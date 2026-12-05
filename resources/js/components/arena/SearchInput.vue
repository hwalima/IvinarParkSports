<script setup lang="ts">
import { Search, X } from '@lucide/vue';
import { Input } from '@/components/ui/input';

defineProps<{ placeholder?: string }>();
const model = defineModel<string>({ default: '' });
</script>

<template>
    <div class="relative w-full sm:max-w-xs">
        <Search
            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
        />
        <Input
            v-model="model"
            type="search"
            :placeholder="placeholder ?? 'Search'"
            :aria-label="placeholder ?? 'Search'"
            class="pr-8 pl-9 [&::-webkit-search-cancel-button]:hidden"
        />
        <button
            v-if="model"
            type="button"
            class="absolute top-1/2 right-2 -translate-y-1/2 rounded p-1 text-muted-foreground transition hover:rotate-90 hover:text-foreground"
            aria-label="Clear search"
            @click="model = ''"
        >
            <X class="size-3.5" />
        </button>
    </div>
</template>
