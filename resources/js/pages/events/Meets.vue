<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    CalendarDays,
    ClipboardList,
    FileText,
    IdCard,
    ListOrdered,
    Lock,
    Medal,
    UserCog,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import EventStatusBadge from '@/components/events/EventStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { daysUntil, formatDate, formatDateRange } from '@/lib/format';
import { entries, programme, startLists } from '@/routes/events';
import { index as meetsIndex } from '@/routes/meets';
import { index as accreditationIndex } from '@/routes/accreditation';
import { index as officialsIndex } from '@/routes/officials';
import type { CompetitionEvent } from '@/types/arena';

type Meet = CompetitionEvent & {
    items_count: number;
    entries_count: number;
    is_past: boolean;
};

const props = defineProps<{
    meets: Meet[];
    scope: 'all' | 'school';
    can: {
        programme: boolean;
        startLists: boolean;
        entries: boolean;
        officials: boolean;
        accreditation: boolean;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Meets', href: meetsIndex() }],
    },
});

type Tab = 'upcoming' | 'past';
const tab = ref<Tab>('upcoming');
const search = ref('');

const tabs = computed(() => [
    {
        value: 'upcoming' as Tab,
        label: 'Upcoming',
        count: props.meets.filter((m) => !m.is_past).length,
    },
    {
        value: 'past' as Tab,
        label: 'Past',
        count: props.meets.filter((m) => m.is_past).length,
    },
]);

const shown = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.meets
        .filter((m) => m.is_past === (tab.value === 'past'))
        .filter((m) => term === '' || m.name.toLowerCase().includes(term))
        .sort((a, b) =>
            tab.value === 'past'
                ? b.starts_on.localeCompare(a.starts_on)
                : a.starts_on.localeCompare(b.starts_on),
        );
});

function countdown(meet: Meet): string {
    const days = daysUntil(meet.starts_on);

    if (days > 1) {
        return `In ${days} days`;
    }

    if (days === 1) {
        return 'Tomorrow';
    }

    return days === 0 || !meet.is_past ? 'On now' : 'Finished';
}
</script>

<template>
    <Head title="Meets" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Competition"
            title="Meets"
            :description="
                scope === 'school'
                    ? 'Enter your school’s athletes and check start lists.'
                    : 'Every athletics meet: programme, entries and start lists.'
            "
        />

        <div
            class="flex animate-rise flex-col gap-3 [--i:1] sm:flex-row sm:items-center sm:justify-between"
        >
            <SegmentedControl v-model="tab" :options="tabs" />
            <SearchInput
                v-model="search"
                placeholder="Search meets"
                class="sm:w-72"
            />
        </div>

        <TransitionGroup
            v-if="shown.length > 0"
            tag="div"
            class="grid gap-4 md:grid-cols-2"
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="opacity-0 translate-y-2"
            leave-active-class="transition duration-150 absolute"
            leave-to-class="opacity-0"
        >
            <article
                v-for="(meet, i) in shown"
                :key="meet.id"
                class="group relative flex animate-rise flex-col overflow-hidden rounded-2xl border bg-card transition duration-300 hover:-translate-y-0.5 hover:border-gold/60 hover:shadow-lg"
                :style="{ '--i': Math.min(i + 2, 8) }"
            >
                <header
                    class="relative overflow-hidden bg-ink track-lines p-5 text-white"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div
                                class="flex items-center gap-2 text-xs tracking-wider text-gold uppercase"
                            >
                                <Medal class="size-3.5" />
                                {{ meet.level_label ?? 'Athletics meet' }}
                            </div>
                            <h2
                                class="mt-1 line-clamp-2 font-display text-xl leading-tight font-bold"
                            >
                                {{ meet.name }}
                            </h2>
                            <p
                                class="mt-1 flex items-center gap-1.5 text-sm text-white/70"
                            >
                                <CalendarDays class="size-4" />
                                {{
                                    formatDateRange(
                                        meet.starts_on,
                                        meet.ends_on,
                                    )
                                }}
                            </p>
                        </div>
                        <div class="shrink-0 text-right">
                            <EventStatusBadge
                                :status="meet.status"
                                :label="meet.status_label"
                            />
                            <div class="mt-2 text-xs text-gold tabular">
                                {{ countdown(meet) }}
                            </div>
                        </div>
                    </div>
                </header>

                <div class="grid grid-cols-2 divide-x border-b">
                    <div class="p-4">
                        <div class="font-display text-2xl font-bold tabular">
                            {{ meet.items_count }}
                        </div>
                        <div class="text-xs text-muted-foreground">
                            events on the programme
                        </div>
                    </div>
                    <div class="p-4">
                        <div class="font-display text-2xl font-bold tabular">
                            {{ meet.entries_count }}
                        </div>
                        <div class="text-xs text-muted-foreground">
                            {{
                                scope === 'school'
                                    ? 'entries from your school'
                                    : 'entries'
                            }}
                        </div>
                    </div>
                </div>

                <div
                    class="flex items-center gap-2 px-4 pt-3 text-xs"
                    :class="meet.entries_locked ? 'text-warning' : 'text-ok'"
                >
                    <Lock v-if="meet.entries_locked" class="size-3.5" />
                    <span v-if="meet.entries_locked">Entries closed</span>
                    <span v-else-if="meet.entry_deadline">
                        Entries close
                        {{ formatDate(meet.entry_deadline, 'short') }}
                    </span>
                    <span v-else>Entries open</span>
                </div>

                <footer class="mt-auto flex flex-wrap gap-2 p-4">
                    <Button v-if="can.entries" size="sm" as-child>
                        <Link :href="entries(meet.id)">
                            <ClipboardList class="size-4" /> Entries
                        </Link>
                    </Button>
                    <Button
                        v-if="can.programme"
                        size="sm"
                        variant="outline"
                        as-child
                    >
                        <Link :href="programme(meet.id)">
                            <ListOrdered class="size-4" /> Programme
                        </Link>
                    </Button>
                    <Button
                        v-if="can.startLists && meet.items_count > 0"
                        size="sm"
                        variant="ghost"
                        as-child
                    >
                        <a :href="startLists(meet.id).url" target="_blank">
                            <FileText class="size-4" /> Start lists
                        </a>
                    </Button>
                    <Button
                        v-if="can.officials"
                        size="sm"
                        variant="outline"
                        as-child
                    >
                        <Link :href="officialsIndex(meet.id)">
                            <UserCog class="size-4" /> Officials
                        </Link>
                    </Button>
                    <Button
                        v-if="can.accreditation"
                        size="sm"
                        variant="outline"
                        as-child
                    >
                        <Link :href="accreditationIndex(meet.id)">
                            <IdCard class="size-4" /> Accreditation
                        </Link>
                    </Button>
                </footer>
            </article>
        </TransitionGroup>

        <EmptyState
            v-else
            :icon="Medal"
            :title="
                search
                    ? 'No meets match your search'
                    : tab === 'past'
                      ? 'No past meets yet'
                      : 'No upcoming meets'
            "
            description="Athletics meets appear here once the Meet Director creates them."
        />
    </div>
</template>
