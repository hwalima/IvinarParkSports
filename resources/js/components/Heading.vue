<script setup lang="ts">
type Props = {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
};

withDefaults(defineProps<Props>(), {
    variant: 'default',
});
</script>

<template>
    <header :class="variant === 'small' ? 'space-y-1' : 'mb-8 space-y-1'">
        <h2
            class="flex items-center gap-2 font-display font-bold tracking-wide uppercase"
            :class="variant === 'small' ? 'text-xl' : 'text-2xl'"
        >
            <span class="h-5 w-1 rounded-full bg-gold" aria-hidden="true" />
            {{ title }}
        </h2>
        <p v-if="description" class="text-sm text-muted-foreground">
            {{ description }}
        </p>
    </header>
</template>
