import { CalendarDays, Goal, Handshake, Theater, Trophy } from '@lucide/vue';
import type { Component } from 'vue';
import type { EventKind } from '@/types/arena';

/**
 * How each kind of event looks across the app: one icon and one colour
 * story, so a football day never looks like an athletics meet.
 */
export const eventKindStyle: Record<
    EventKind,
    { icon: Component; gradient: string; dot: string; soft: string }
> = {
    athletics_meet: {
        icon: Trophy,
        gradient: 'from-[#b3462e] to-ink',
        dot: 'bg-[#b3462e]',
        soft: 'bg-[#b3462e]/10 text-[#b3462e] dark:text-[#e07a5f]',
    },
    football_tournament: {
        icon: Goal,
        gradient: 'from-emerald-600 to-ink',
        dot: 'bg-emerald-600',
        soft: 'bg-emerald-600/10 text-emerald-700 dark:text-emerald-400',
    },
    venue_hire: {
        icon: Handshake,
        gradient: 'from-info to-ink',
        dot: 'bg-info',
        soft: 'bg-info/10 text-info',
    },
    ticketed_show: {
        icon: Theater,
        gradient: 'from-fuchsia-600 to-ink',
        dot: 'bg-fuchsia-600',
        soft: 'bg-fuchsia-600/10 text-fuchsia-700 dark:text-fuchsia-400',
    },
    general: {
        icon: CalendarDays,
        gradient: 'from-ink-500 to-ink',
        dot: 'bg-ink-500',
        soft: 'bg-muted text-muted-foreground',
    },
};
