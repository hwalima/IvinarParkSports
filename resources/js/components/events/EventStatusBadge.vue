<script setup lang="ts">
import { cn } from '@/lib/utils';

defineProps<{ status: string; label: string }>();
</script>

<template>
    <span
        :class="
            cn(
                'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold',
                {
                    'bg-muted text-muted-foreground': status === 'draft',
                    'bg-ok/15 text-ok':
                        status === 'entries_open' || status === 'confirmed',
                    'bg-info/15 text-info': status === 'entries_closed',
                    'bg-gold text-ink': status === 'live',
                    'bg-ink text-white dark:bg-white dark:text-ink':
                        status === 'completed',
                    'bg-destructive/10 text-destructive line-through':
                        status === 'cancelled',
                },
            )
        "
    >
        <span
            v-if="status === 'live' || status === 'entries_open'"
            class="relative flex size-1.5"
        >
            <span
                class="absolute inline-flex size-full animate-ping rounded-full bg-current opacity-75"
            />
            <span
                class="relative inline-flex size-1.5 rounded-full bg-current"
            />
        </span>
        {{ label }}
    </span>
</template>
