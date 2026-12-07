<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, Radio } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { dashboard, login } from '@/routes';
import { index as liveIndex } from '@/routes/live';

/** The public results portal: spectators, parents and coaches, mostly on phones. */
const page = usePage();
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background text-foreground">
        <header
            class="sticky top-0 z-30 bg-ink/95 text-white backdrop-blur supports-[backdrop-filter]:bg-ink/80"
        >
            <div
                class="mx-auto flex w-full max-w-5xl items-center justify-between gap-3 px-4 py-3 sm:px-6"
            >
                <Link
                    :href="liveIndex()"
                    class="flex min-w-0 items-center gap-3"
                >
                    <span
                        class="grid size-9 shrink-0 place-items-center rounded-md bg-gold text-ink"
                    >
                        <AppLogoIcon class="size-6" />
                    </span>
                    <span class="min-w-0">
                        <span
                            class="block truncate font-display text-base leading-none font-bold tracking-wide uppercase sm:text-lg"
                        >
                            {{ page.props.venue.name }}
                        </span>
                        <span
                            class="mt-0.5 flex items-center gap-1 text-[11px] font-semibold tracking-[0.2em] text-gold uppercase"
                        >
                            <Radio class="size-3" /> Live results
                        </span>
                    </span>
                </Link>
                <Link
                    :href="page.props.auth.user ? dashboard() : login()"
                    class="inline-flex h-10 shrink-0 items-center gap-1.5 rounded-md border border-white/15 px-3 text-sm font-semibold text-white/90 transition hover:border-gold hover:text-gold focus-visible:ring-4 focus-visible:ring-gold/40 focus-visible:outline-none"
                >
                    {{ page.props.auth.user ? 'Dashboard' : 'Officials' }}
                    <ArrowRight class="size-4" />
                </Link>
            </div>
            <span
                class="block h-0.5 bg-gradient-to-r from-gold via-gold/60 to-transparent"
            />
        </header>

        <main
            class="mx-auto w-full max-w-5xl flex-1 px-4 py-6 sm:px-6 sm:py-10"
        >
            <slot />
        </main>

        <footer class="border-t py-6 text-center text-xs text-muted-foreground">
            Results are provisional until marked official. ·
            {{ page.props.venue.name }}
        </footer>
    </div>
</template>
