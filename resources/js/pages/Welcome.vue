<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, Clock, ScanLine, Trophy } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { dashboard, login } from '@/routes';

const venue = usePage().props.venue;

const highlights = [
    {
        icon: Trophy,
        title: 'Live results',
        text: 'Track and field results the moment officials confirm them.',
    },
    {
        icon: Clock,
        title: 'Start lists & schedule',
        text: 'Heats, lanes, flights and call-room times for every event.',
    },
    {
        icon: ScanLine,
        title: 'Accreditation',
        text: 'Signed gate tags for athletes, officials and media.',
    },
];
</script>

<template>
    <Head :title="venue.name" />

    <div class="flex min-h-svh flex-col bg-ink text-white">
        <header
            class="mx-auto flex w-full max-w-6xl items-center justify-between gap-4 px-6 py-5"
        >
            <div class="flex items-center gap-3">
                <span
                    class="flex size-10 items-center justify-center rounded-md bg-gold text-ink"
                >
                    <AppLogoIcon class="size-7" />
                </span>
                <span
                    class="font-display text-lg leading-none font-bold tracking-wide uppercase sm:text-xl"
                    >{{ venue.name }}</span
                >
            </div>

            <nav>
                <Link
                    v-if="$page.props.auth.user"
                    :href="dashboard()"
                    class="inline-flex h-11 items-center gap-2 rounded-md bg-gold px-5 text-sm font-semibold text-ink hover:bg-gold/90 focus-visible:ring-4 focus-visible:ring-gold/40 focus-visible:outline-none"
                >
                    Dashboard
                    <ArrowRight class="size-4" />
                </Link>
                <Link
                    v-else
                    :href="login()"
                    class="inline-flex h-11 items-center gap-2 rounded-md bg-gold px-5 text-sm font-semibold text-ink hover:bg-gold/90 focus-visible:ring-4 focus-visible:ring-gold/40 focus-visible:outline-none"
                >
                    Officials sign in
                    <ArrowRight class="size-4" />
                </Link>
            </nav>
        </header>

        <main
            class="mx-auto flex w-full max-w-6xl flex-1 flex-col justify-center px-6 py-16"
        >
            <p
                class="mb-4 text-sm font-semibold tracking-[0.2em] text-gold uppercase"
            >
                Athletics meet management
            </p>
            <h1
                class="font-display text-6xl leading-[0.9] font-extrabold tracking-tight uppercase sm:text-8xl"
            >
                Ivinar Park<br />
                Sports Arena
            </h1>
            <div class="mt-6 h-1.5 w-24 bg-gold" aria-hidden="true" />
            <p class="mt-6 max-w-xl text-lg text-white/75">
                Home of the NASH 2027 District, Provincial and National
                athletics championships, hosted by {{ venue.host }}.
            </p>

            <ul class="mt-14 grid gap-4 sm:grid-cols-3">
                <li
                    v-for="item in highlights"
                    :key="item.title"
                    class="rounded-lg border border-ink-700 bg-ink-800 p-5"
                >
                    <component :is="item.icon" class="mb-3 size-6 text-gold" />
                    <h2 class="font-display text-xl font-bold uppercase">
                        {{ item.title }}
                    </h2>
                    <p class="mt-1 text-sm text-white/70">{{ item.text }}</p>
                </li>
            </ul>
            <p class="mt-6 text-sm text-white/50">
                Public results open on meet day.
            </p>
        </main>

        <footer
            class="mx-auto w-full max-w-6xl border-t border-ink-800 px-6 py-6 text-sm text-white/50"
        >
            © {{ new Date().getFullYear() }} {{ venue.host }}
        </footer>
    </div>
</template>
