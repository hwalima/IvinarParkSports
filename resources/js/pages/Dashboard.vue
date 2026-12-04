<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Building2,
    CalendarDays,
    ClipboardList,
    ListChecks,
    Megaphone,
    MonitorPlay,
    ScanLine,
    Timer,
    Trophy,
    UserRound,
    Users,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, onMounted, ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import { daysUntil, formatDateRange } from '@/lib/format';
import { dashboard } from '@/routes';
import { index as usersIndex } from '@/routes/admin/users';
import { index as athletesIndex } from '@/routes/registry/athletes';
import { index as organisationsIndex } from '@/routes/registry/organisations';
import { index as eventsIndex } from '@/routes/setup/events';
import { index as meetsIndex, show as meetShow } from '@/routes/setup/meets';

type Stats = {
    meets: number | null;
    events: number | null;
    schools: number | null;
    athletes: number | null;
    users: number | null;
};

const props = defineProps<{
    stats: Stats;
    nextMeet: {
        id: number;
        name: string;
        level: string;
        status: string;
        starts_on: string;
        ends_on: string;
    } | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const roles = computed(() => page.props.auth.roles);
const canMeets = computed(() => page.props.auth.can?.['meets.manage'] === true);

function roleLabel(slug: string): string {
    return slug
        .split('-')
        .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
        .join(' ');
}

const tiles = computed(() => {
    const all: {
        key: keyof Stats;
        label: string;
        icon: Component;
        href: ReturnType<typeof meetsIndex>;
    }[] = [
        { key: 'meets', label: 'Meets', icon: Trophy, href: meetsIndex() },
        {
            key: 'events',
            label: 'Events in catalogue',
            icon: ListChecks,
            href: eventsIndex(),
        },
        {
            key: 'schools',
            label: 'Schools',
            icon: Building2,
            href: organisationsIndex(),
        },
        {
            key: 'athletes',
            label: 'Athletes',
            icon: UserRound,
            href: athletesIndex(),
        },
        {
            key: 'users',
            label: 'Staff accounts',
            icon: Users,
            href: usersIndex(),
        },
    ];

    return all
        .filter((tile) => props.stats[tile.key] !== null)
        .map((tile) => ({ ...tile, value: props.stats[tile.key] as number }));
});

/* Numbers count up on first paint. */
const progress = ref(0);

onMounted(() => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        progress.value = 1;

        return;
    }

    const start = performance.now();
    const tick = (now: number) => {
        const t = Math.min((now - start) / 900, 1);
        progress.value = 1 - Math.pow(1 - t, 3);

        if (t < 1) {
            requestAnimationFrame(tick);
        }
    };
    requestAnimationFrame(tick);
});

const countdown = computed(() => {
    if (!props.nextMeet) {
        return null;
    }

    const days = daysUntil(props.nextMeet.starts_on);

    if (days > 0) {
        return {
            big: String(days),
            small: days === 1 ? 'day to go' : 'days to go',
        };
    }

    return { big: 'LIVE', small: 'the meet is on' };
});

// Phase 1 modules (blueprint §17). Each tile becomes a link as it ships.
const upcoming = [
    { icon: ClipboardList, title: 'Entries & start lists', week: 'Week 3' },
    { icon: Timer, title: 'Judge & timing pads', week: 'Weeks 4–5' },
    { icon: MonitorPlay, title: 'Scoreboards & LED', week: 'Week 6' },
    { icon: ScanLine, title: 'Accreditation & gates', week: 'Week 7' },
    { icon: Megaphone, title: 'Announcements', week: 'Week 8' },
];
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <section class="grid animate-rise gap-4 lg:grid-cols-5">
            <div
                class="relative overflow-hidden rounded-2xl bg-ink p-6 text-white md:p-8 lg:col-span-3"
            >
                <span class="absolute inset-0 track-lines" aria-hidden="true" />
                <span
                    class="absolute inset-0 gold-sheen opacity-60"
                    aria-hidden="true"
                />
                <div class="relative">
                    <p
                        class="text-xs font-semibold tracking-[0.2em] text-gold uppercase"
                    >
                        {{ page.props.venue.name }}
                    </p>
                    <h1
                        class="mt-2 font-display text-4xl font-extrabold uppercase md:text-5xl"
                    >
                        Welcome, {{ user.name.split(' ')[0] }}
                    </h1>
                    <div
                        class="mt-4 h-1 w-16 animate-sweep bg-gold"
                        aria-hidden="true"
                    />
                    <div class="mt-5 flex flex-wrap gap-2">
                        <Badge
                            v-for="role in roles"
                            :key="role"
                            class="border-gold/40 bg-transparent text-white"
                            variant="outline"
                        >
                            {{ roleLabel(role) }}
                        </Badge>
                        <span
                            v-if="roles.length === 0"
                            class="text-sm text-white/60"
                        >
                            No role yet. Ask the Meet Director to assign one.
                        </span>
                    </div>
                </div>
            </div>

            <component
                :is="nextMeet && canMeets ? Link : 'div'"
                v-bind="
                    nextMeet && canMeets ? { href: meetShow(nextMeet.id) } : {}
                "
                class="group relative flex flex-col justify-between overflow-hidden rounded-2xl border-2 border-gold bg-gold/5 p-6 lg:col-span-2"
                :class="{ 'card-lift': nextMeet && canMeets }"
            >
                <template v-if="nextMeet && countdown">
                    <div>
                        <p
                            class="text-xs font-semibold tracking-[0.2em] text-muted-foreground uppercase"
                        >
                            Next meet · {{ nextMeet.level }}
                        </p>
                        <h2
                            class="mt-1 font-display text-2xl leading-tight font-bold uppercase"
                        >
                            {{ nextMeet.name }}
                        </h2>
                        <p
                            class="mt-1 flex items-center gap-1.5 text-sm text-muted-foreground"
                        >
                            <CalendarDays class="size-4" />
                            {{
                                formatDateRange(
                                    nextMeet.starts_on,
                                    nextMeet.ends_on,
                                )
                            }}
                            · {{ nextMeet.status }}
                        </p>
                    </div>
                    <div class="mt-4 flex items-end justify-between">
                        <div>
                            <div
                                class="font-display text-6xl leading-none font-extrabold tabular"
                            >
                                {{ countdown.big }}
                            </div>
                            <div class="text-sm text-muted-foreground">
                                {{ countdown.small }}
                            </div>
                        </div>
                        <ArrowRight
                            v-if="canMeets"
                            class="size-6 transition-transform group-hover:translate-x-1"
                        />
                    </div>
                </template>
                <template v-else>
                    <div>
                        <p
                            class="text-xs font-semibold tracking-[0.2em] text-muted-foreground uppercase"
                        >
                            Next meet
                        </p>
                        <h2
                            class="mt-1 font-display text-2xl font-bold uppercase"
                        >
                            None scheduled
                        </h2>
                    </div>
                    <Link
                        prefetch
                        v-if="canMeets"
                        :href="meetsIndex()"
                        class="mt-4 inline-flex items-center gap-1.5 text-sm font-medium underline-offset-4 hover:underline"
                    >
                        Set up a meet <ArrowRight class="size-4" />
                    </Link>
                </template>
            </component>
        </section>

        <section
            v-if="tiles.length"
            class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5"
        >
            <Link
                prefetch
                v-for="(tile, i) in tiles"
                :key="tile.key"
                :href="tile.href"
                class="group flex card-lift animate-rise flex-col gap-3 rounded-2xl border bg-card p-4"
                :style="{ '--i': i + 1 }"
            >
                <span
                    class="grid size-10 place-items-center rounded-xl bg-ink text-gold transition-colors duration-300 group-hover:bg-gold group-hover:text-ink"
                >
                    <component :is="tile.icon" class="size-5" />
                </span>
                <div>
                    <div
                        class="font-display text-4xl leading-none font-bold tabular"
                    >
                        {{ Math.round(tile.value * progress) }}
                    </div>
                    <div class="mt-1 text-sm text-muted-foreground">
                        {{ tile.label }}
                    </div>
                </div>
            </Link>
        </section>

        <section class="animate-rise [--i:6]">
            <h2
                class="mb-3 text-xs font-semibold tracking-[0.2em] text-muted-foreground uppercase"
            >
                Coming in Phase 1
            </h2>
            <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
                <li
                    v-for="item in upcoming"
                    :key="item.title"
                    class="flex items-center gap-3 rounded-xl border border-dashed p-4 text-muted-foreground"
                >
                    <component :is="item.icon" class="size-5" />
                    <span class="flex-1 text-sm font-medium text-foreground">{{
                        item.title
                    }}</span>
                    <span class="text-xs whitespace-nowrap">{{
                        item.week
                    }}</span>
                </li>
            </ul>
        </section>
    </div>
</template>
