<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CalendarDays, ChevronRight, MapPin, Trophy } from '@lucide/vue';
import { computed } from 'vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import { formatDateRange } from '@/lib/format';
import { event as eventRoute } from '@/routes/live';

type PublicEvent = {
    id: number;
    name: string;
    status: string;
    status_label: string;
    starts_on: string;
    ends_on: string;
    venue: string | null;
    items: number;
    live: boolean;
};

const props = defineProps<{ events: PublicEvent[]; reverb: boolean }>();

const today = new Date().toISOString().slice(0, 10);
const now = computed(() => props.events.filter((e) => e.live));
const upcoming = computed(() =>
    props.events.filter((e) => !e.live && e.starts_on > today),
);
const past = computed(() =>
    props.events.filter((e) => !e.live && e.starts_on <= today),
);
</script>

<template>
    <Head title="Live results" />

    <section
        class="relative mb-8 overflow-hidden rounded-2xl bg-ink track-lines px-6 py-8 text-white sm:px-10 sm:py-12"
    >
        <div
            class="absolute inset-0 gold-sheen opacity-60"
            aria-hidden="true"
        />
        <p
            class="relative animate-rise text-xs font-semibold tracking-[0.25em] text-gold uppercase"
        >
            Ivinar Park Sports Arena
        </p>
        <h1
            class="relative mt-2 animate-rise font-display text-5xl leading-[0.9] font-extrabold uppercase [--i:1] sm:text-7xl"
        >
            Live results
        </h1>
        <p
            class="relative mt-3 max-w-lg animate-rise text-sm text-white/70 [--i:2] sm:text-base"
        >
            Start lists, heats and results from every meet, updating as the
            officials enter them.
        </p>
    </section>

    <EmptyState
        v-if="events.length === 0"
        :icon="Trophy"
        title="No meets yet"
        description="Results appear here as soon as a meet's programme is out."
    />

    <template
        v-for="group in [
            { title: 'On now', list: now },
            { title: 'Coming up', list: upcoming },
            { title: 'Earlier meets', list: past },
        ]"
        :key="group.title"
    >
        <section v-if="group.list.length" class="mb-8">
            <h2
                class="mb-3 font-display text-xl font-bold tracking-wide uppercase"
            >
                {{ group.title }}
            </h2>
            <ul class="grid gap-3 sm:grid-cols-2">
                <li
                    v-for="(event, i) in group.list"
                    :key="event.id"
                    class="animate-rise"
                    :style="{ '--i': i }"
                >
                    <Link
                        :href="eventRoute(event.id)"
                        prefetch
                        class="group flex h-full card-lift items-center gap-4 rounded-xl border bg-card p-4 focus-visible:ring-4 focus-visible:ring-gold/40 focus-visible:outline-none"
                        :class="event.live ? 'border-bad/40' : ''"
                    >
                        <div class="min-w-0 flex-1">
                            <div
                                class="mb-1.5 flex flex-wrap items-center gap-2"
                            >
                                <span
                                    v-if="event.live"
                                    class="inline-flex items-center gap-1.5 rounded-md bg-bad px-2 py-0.5 text-[11px] font-bold tracking-wider text-white uppercase"
                                >
                                    <span
                                        class="size-1.5 animate-pulse rounded-full bg-white"
                                    />
                                    Live
                                </span>
                                <span
                                    v-else
                                    class="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    {{ event.status_label }}
                                </span>
                            </div>
                            <p
                                class="font-display text-xl leading-tight font-bold uppercase"
                            >
                                {{ event.name }}
                            </p>
                            <p
                                class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground"
                            >
                                <span class="inline-flex items-center gap-1">
                                    <CalendarDays class="size-3.5" />
                                    {{
                                        formatDateRange(
                                            event.starts_on,
                                            event.ends_on,
                                        )
                                    }}
                                </span>
                                <span
                                    v-if="event.venue"
                                    class="inline-flex items-center gap-1"
                                >
                                    <MapPin class="size-3.5" />
                                    {{ event.venue }}
                                </span>
                            </p>
                        </div>
                        <ChevronRight
                            class="size-5 shrink-0 text-muted-foreground transition group-hover:translate-x-1 group-hover:text-foreground"
                        />
                    </Link>
                </li>
            </ul>
        </section>
    </template>
</template>
