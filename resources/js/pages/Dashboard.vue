<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    CalendarDays,
    ClipboardList,
    Megaphone,
    MonitorPlay,
    ScanLine,
    Timer,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { dashboard } from '@/routes';
import { index as usersIndex } from '@/routes/admin/users';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const roles = computed(() => page.props.auth.roles);
const canManageUsers = computed(
    () => page.props.auth.can?.['users.manage'] === true,
);

function roleLabel(slug: string): string {
    return slug
        .split('-')
        .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
        .join(' ');
}

// Phase 1 modules (blueprint §17). Each tile becomes a link as it ships.
const upcoming = [
    { icon: CalendarDays, title: 'Meet setup', week: 'Week 2' },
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
        <section
            class="relative overflow-hidden rounded-xl bg-ink p-6 text-white md:p-8"
        >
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
            <div class="mt-4 h-1 w-16 bg-gold" aria-hidden="true" />
            <div class="mt-5 flex flex-wrap gap-2">
                <Badge
                    v-for="role in roles"
                    :key="role"
                    class="border-gold/40 bg-transparent text-white"
                    variant="outline"
                >
                    {{ roleLabel(role) }}
                </Badge>
                <span v-if="roles.length === 0" class="text-sm text-white/60">
                    No role yet. Ask the Meet Director to assign one.
                </span>
            </div>
        </section>

        <section v-if="canManageUsers">
            <Link
                :href="usersIndex()"
                class="flex items-center gap-4 rounded-xl border p-5 transition hover:border-gold focus-visible:ring-4 focus-visible:ring-gold/40 focus-visible:outline-none"
            >
                <span
                    class="flex size-11 items-center justify-center rounded-lg bg-gold text-ink"
                >
                    <Users class="size-5" />
                </span>
                <span>
                    <span class="block font-semibold">Users</span>
                    <span class="text-sm text-muted-foreground"
                        >Create officials' accounts and assign roles.</span
                    >
                </span>
            </Link>
        </section>

        <section>
            <h2
                class="mb-3 text-sm font-semibold tracking-wide text-muted-foreground uppercase"
            >
                Coming in Phase 1
            </h2>
            <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <li
                    v-for="item in upcoming"
                    :key="item.title"
                    class="flex items-center gap-3 rounded-xl border border-dashed p-4 text-muted-foreground"
                >
                    <component :is="item.icon" class="size-5" />
                    <span class="flex-1 font-medium text-foreground">{{
                        item.title
                    }}</span>
                    <span class="text-xs">{{ item.week }}</span>
                </li>
            </ul>
        </section>
    </div>
</template>
