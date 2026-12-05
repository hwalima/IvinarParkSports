<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Palette, ShieldCheck, UserRound } from '@lucide/vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const items: (NavItem & { hint: string })[] = [
    {
        title: 'Profile',
        hint: 'Name and email',
        href: editProfile(),
        icon: UserRound,
    },
    {
        title: 'Security',
        hint: 'Password and two-factor',
        href: editSecurity(),
        icon: ShieldCheck,
    },
    {
        title: 'Appearance',
        hint: 'Light, dark or system',
        href: editAppearance(),
        icon: Palette,
    },
];

const { isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Your account"
            title="Settings"
            description="Your profile, how you sign in, and how ARENA looks on this device."
        />

        <div class="grid gap-6 lg:grid-cols-[15rem_1fr]">
            <nav
                aria-label="Settings"
                class="-mx-4 flex animate-rise [scrollbar-width:none] gap-2 overflow-x-auto px-4 [--i:1] lg:mx-0 lg:flex-col lg:self-start lg:px-0 [&::-webkit-scrollbar]:hidden"
            >
                <Link
                    v-for="item in items"
                    :key="toUrl(item.href)"
                    prefetch
                    :href="item.href"
                    class="group relative flex shrink-0 items-center gap-3 rounded-xl border px-3 py-2.5 transition-all duration-200 hover:border-gold/50 hover:bg-muted/50"
                    :class="
                        isCurrentOrParentUrl(item.href)
                            ? 'border-gold/60 bg-gold/10 shadow-[inset_3px_0_0_var(--color-gold)]'
                            : 'bg-card'
                    "
                >
                    <span
                        class="grid size-9 place-items-center rounded-lg transition-colors duration-200"
                        :class="
                            isCurrentOrParentUrl(item.href)
                                ? 'bg-gold text-ink'
                                : 'bg-muted text-muted-foreground group-hover:text-foreground'
                        "
                    >
                        <component :is="item.icon" class="size-4" />
                    </span>
                    <span class="flex flex-col">
                        <span class="text-sm font-semibold">{{
                            item.title
                        }}</span>
                        <span
                            class="hidden text-xs text-muted-foreground lg:block"
                            >{{ item.hint }}</span
                        >
                    </span>
                </Link>
            </nav>

            <section
                class="grid max-w-3xl content-start gap-6 [&>*:not(.sr-only)]:animate-rise [&>*:not(.sr-only)]:rounded-2xl [&>*:not(.sr-only)]:border [&>*:not(.sr-only)]:bg-card [&>*:not(.sr-only)]:p-5 md:[&>*:not(.sr-only)]:p-6 [&>*:nth-child(2)]:[--i:2] [&>*:nth-child(3)]:[--i:3]"
            >
                <slot />
            </section>
        </div>
    </div>
</template>
