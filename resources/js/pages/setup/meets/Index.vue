<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarDays,
    Clock,
    Layers,
    MapPin,
    Plus,
    Trophy,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import FormDialog from '@/components/arena/FormDialog.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import MeetFields from '@/components/setup/MeetFields.vue';
import MeetStatusBadge from '@/components/setup/MeetStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFilters } from '@/composables/useFilters';
import { daysUntil, formatDateRange } from '@/lib/format';
import { index, show, store } from '@/routes/setup/meets';
import type { Meet, MeetOptions } from '@/types/arena';

const props = defineProps<{
    meets: Meet[];
    filters: { search: string; level: string };
    options: MeetOptions;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Meets', href: index() }],
    },
});

const filters = useFilters(() => index().url, {
    search: props.filters.search,
    level: props.filters.level,
});

const levelTabs = computed(() => [
    { value: '', label: 'All' },
    ...props.options.levels,
]);

const creating = ref(false);
const createKey = ref(0);

function openCreate(): void {
    createKey.value++;
    creating.value = true;
}

const levelAccent: Record<string, string> = {
    district: 'from-ink-500 to-ink-700',
    provincial: 'from-info to-ink-700',
    national: 'from-gold to-ink',
};

function countdown(meet: Meet): string {
    const days = daysUntil(meet.starts_on);
    const end = daysUntil(meet.ends_on);

    if (days > 1) {
        return `In ${days} days`;
    }

    if (days === 1) {
        return 'Tomorrow';
    }

    if (days <= 0 && end >= 0) {
        return 'On now';
    }

    return 'Finished';
}
</script>

<template>
    <Head title="Meets" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Meet setup"
            title="Meets"
            description="Each meet has its own days, sessions and age groups. Create the District meet first; Provincial and National follow the same pattern."
        >
            <template #actions>
                <Button @click="openCreate">
                    <Plus class="size-4" />
                    New meet
                </Button>
            </template>
        </PageHeader>

        <div
            class="flex animate-rise flex-col gap-3 [--i:1] sm:flex-row sm:items-center sm:justify-between"
        >
            <SegmentedControl
                v-model="filters.level"
                :options="levelTabs"
                label="Filter by level"
            />
            <SearchInput v-model="filters.search" placeholder="Search meets" />
        </div>

        <TransitionGroup
            v-if="meets.length"
            tag="div"
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
            move-class="transition duration-500"
            enter-active-class="transition duration-500"
            enter-from-class="opacity-0 translate-y-3"
            leave-active-class="absolute opacity-0 transition duration-200"
        >
            <Link
                prefetch
                v-for="(meet, i) in meets"
                :key="meet.id"
                :href="show(meet.id)"
                class="group relative flex card-lift animate-rise flex-col overflow-hidden rounded-2xl border bg-card"
                :style="{ '--i': i + 2 }"
            >
                <div
                    class="relative h-24 overflow-hidden bg-gradient-to-br"
                    :class="levelAccent[meet.level]"
                >
                    <span
                        class="absolute inset-0 track-lines"
                        aria-hidden="true"
                    />
                    <Trophy
                        class="absolute -right-3 -bottom-4 size-24 text-white/10 transition-transform duration-500 group-hover:scale-110 group-hover:-rotate-6"
                    />
                    <div
                        class="absolute inset-x-4 top-3 flex items-center justify-between"
                    >
                        <span
                            class="rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-semibold tracking-wider text-white uppercase backdrop-blur"
                            >{{ meet.level_label }}</span
                        >
                        <MeetStatusBadge
                            :status="meet.status"
                            :label="meet.status_label"
                        />
                    </div>
                    <span
                        class="absolute bottom-2 left-4 font-display text-4xl font-bold text-white/90 tabular"
                        >{{ meet.competition_year }}</span
                    >
                </div>

                <div class="flex flex-1 flex-col gap-3 p-4">
                    <h2
                        class="font-display text-xl leading-tight font-bold tracking-wide uppercase"
                    >
                        {{ meet.name }}
                    </h2>
                    <dl class="grid gap-1.5 text-sm text-muted-foreground">
                        <div class="flex items-center gap-2">
                            <CalendarDays class="size-4 shrink-0" />
                            {{ formatDateRange(meet.starts_on, meet.ends_on) }}
                        </div>
                        <div class="flex items-center gap-2">
                            <MapPin class="size-4 shrink-0" />
                            <span class="truncate">{{ meet.venue_name }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <Layers class="size-4 shrink-0" />
                            {{ meet.sessions_count }} sessions ·
                            {{ meet.age_groups_count }} age groups
                        </div>
                    </dl>
                    <div
                        class="mt-auto flex items-center justify-between border-t pt-3 text-sm"
                    >
                        <span
                            class="inline-flex items-center gap-1.5 font-medium"
                        >
                            <Clock class="size-4 text-gold" />
                            {{ countdown(meet) }}
                        </span>
                        <span
                            class="inline-flex items-center gap-1 text-muted-foreground transition-all group-hover:gap-2 group-hover:text-foreground"
                        >
                            Open <ArrowRight class="size-4" />
                        </span>
                    </div>
                </div>
            </Link>
        </TransitionGroup>

        <EmptyState
            v-else
            :icon="Trophy"
            :title="
                filters.search || filters.level
                    ? 'No meets match'
                    : 'No meets yet'
            "
            :description="
                filters.search || filters.level
                    ? 'Try another search or level.'
                    : 'Create the first meet to start adding sessions, age groups and entries.'
            "
        >
            <Button
                v-if="!filters.search && !filters.level"
                @click="openCreate"
            >
                <Plus class="size-4" /> New meet
            </Button>
        </EmptyState>
    </div>

    <FormDialog
        v-model:open="creating"
        title="New meet"
        description="You can change any of this later."
        :form="store.form()"
        :form-key="createKey"
        submit-label="Create meet"
        size="lg"
    >
        <template #default="{ errors }">
            <MeetFields :options="options" :errors="errors" />
        </template>
    </FormDialog>
</template>
