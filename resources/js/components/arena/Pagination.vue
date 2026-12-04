<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types/admin';

defineProps<{ page: Paginated<unknown>; noun?: string }>();
</script>

<template>
    <div
        v-if="page.total > 0"
        class="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground"
    >
        <span class="tabular"
            >{{ page.from }}–{{ page.to }} of {{ page.total }}
            {{ noun ?? 'records' }}</span
        >
        <div v-if="page.last_page > 1" class="flex items-center gap-2">
            <Button
                variant="outline"
                size="sm"
                :disabled="!page.prev_page_url"
                as-child
            >
                <Link
                    prefetch
                    :href="page.prev_page_url ?? '#'"
                    preserve-scroll
                    preserve-state
                >
                    <ChevronLeft class="size-4" /> Previous
                </Link>
            </Button>
            <span class="tabular"
                >{{ page.current_page }} / {{ page.last_page }}</span
            >
            <Button
                variant="outline"
                size="sm"
                :disabled="!page.next_page_url"
                as-child
            >
                <Link
                    prefetch
                    :href="page.next_page_url ?? '#'"
                    preserve-scroll
                    preserve-state
                >
                    Next <ChevronRight class="size-4" />
                </Link>
            </Button>
        </div>
    </div>
</template>
