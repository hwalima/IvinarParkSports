<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();

const lanes = 8;
</script>

<template>
    <div class="grid min-h-svh bg-background lg:grid-cols-[1.1fr_1fr]">
        <!-- Brand panel (large screens) -->
        <aside
            class="relative hidden flex-col justify-between overflow-hidden bg-ink p-10 text-white lg:flex"
        >
            <!-- lanes with light streaks running down them -->
            <div
                class="absolute inset-y-0 right-0 flex w-3/5 translate-x-16 -skew-x-12 flex-col bg-[#b3462e]/90"
                aria-hidden="true"
            >
                <div
                    v-for="lane in lanes"
                    :key="lane"
                    class="relative flex-1 overflow-hidden border-b-2 border-white/70 first:border-t-2"
                >
                    <span
                        class="absolute inset-y-0 left-0 w-1/3 animate-[arena-lane_2.6s_ease-in-out_infinite] bg-gradient-to-r from-transparent via-white/25 to-transparent"
                        :style="{ animationDelay: `${lane * 140}ms` }"
                    />
                </div>
            </div>
            <div
                class="absolute inset-0 bg-gradient-to-r from-ink via-ink/90 to-ink/10"
                aria-hidden="true"
            />
            <span
                class="absolute inset-0 track-lines opacity-30"
                aria-hidden="true"
            />

            <Link
                :href="home()"
                class="relative flex animate-rise items-center gap-3"
            >
                <span
                    class="grid size-11 place-items-center rounded-xl bg-gold text-ink shadow-lg shadow-gold/20"
                >
                    <AppLogoIcon class="size-7" />
                </span>
                <span
                    class="font-display text-lg font-bold tracking-wide uppercase"
                    >{{ $page.props.venue.name }}</span
                >
            </Link>

            <div class="relative max-w-md animate-rise [--i:2]">
                <p
                    class="text-xs font-semibold tracking-[0.3em] text-gold uppercase"
                >
                    ARENA · Meet operations
                </p>
                <h2
                    class="mt-3 font-display text-6xl leading-[0.9] font-black uppercase"
                >
                    Every lane.<br />Every result.<br /><span class="text-gold"
                        >One place.</span
                    >
                </h2>
                <span
                    class="mt-6 block h-1 w-20 animate-sweep rounded-full bg-gold"
                />
            </div>

            <p class="relative animate-rise text-sm text-white/50 [--i:3]">
                Staff and officials only. Accounts are created by the meet
                administrator.
            </p>
        </aside>

        <!-- Form -->
        <main
            class="relative flex items-center justify-center overflow-hidden p-6 md:p-10"
        >
            <div
                class="pointer-events-none absolute -top-40 -right-40 size-96 rounded-full bg-gold/10 blur-3xl"
                aria-hidden="true"
            />
            <div class="relative w-full max-w-sm">
                <Link
                    :href="home()"
                    class="mb-10 flex animate-rise items-center gap-3 lg:hidden"
                >
                    <span
                        class="grid size-11 place-items-center rounded-xl bg-gold text-ink"
                    >
                        <AppLogoIcon class="size-7" />
                    </span>
                    <span
                        class="font-display text-lg font-bold tracking-wide uppercase"
                        >{{ $page.props.venue.name }}</span
                    >
                </Link>

                <div class="mb-8 animate-rise [--i:1]">
                    <h1
                        class="font-display text-3xl font-bold tracking-wide uppercase"
                    >
                        {{ title }}
                    </h1>
                    <span
                        class="mt-2 block h-1 w-12 animate-sweep rounded-full bg-gold"
                    />
                    <p
                        v-if="description"
                        class="mt-3 text-sm text-muted-foreground"
                    >
                        {{ description }}
                    </p>
                </div>

                <div class="animate-rise [--i:2]">
                    <slot />
                </div>
            </div>
        </main>
    </div>
</template>
