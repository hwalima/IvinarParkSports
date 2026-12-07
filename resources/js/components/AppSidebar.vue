<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Building2,
    DoorOpen,
    Medal,
    LayoutGrid,
    ListChecks,
    Smartphone,
    MapPinned,
    Ruler,
    CalendarRange,
    FileCheck2,
    MonitorPlay,
    Radio,
    Timer,
    UserRound,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as usersIndex } from '@/routes/admin/users';
import { index as athletesIndex } from '@/routes/registry/athletes';
import { index as organisationsIndex } from '@/routes/registry/organisations';
import { index as callRoomIndex } from '@/routes/callroom';
import { index as devicesIndex } from '@/routes/devices';
import { index as displaysIndex } from '@/routes/displays';
import { index as eventsIndex } from '@/routes/events';
import { index as liveIndex } from '@/routes/live';
import { index as judgeIndex } from '@/routes/judge';
import { index as meetsIndex } from '@/routes/meets';
import { index as resultsIndex } from '@/routes/results';
import { index as trackIndex } from '@/routes/track';
import { index as disciplinesIndex } from '@/routes/setup/disciplines';
import { show as venueShow } from '@/routes/setup/venue';
import type { NavGroup } from '@/types';

const page = usePage();

/**
 * Menu groups. Each link carries the permission that unlocks it. Hiding a
 * link is only a convenience: the server checks the permission every time.
 */
const allGroups: NavGroup[] = [
    {
        label: 'Overview',
        items: [
            {
                title: 'Dashboard',
                href: dashboard(),
                icon: LayoutGrid,
                exact: true,
            },
        ],
    },
    {
        label: 'Events & venue',
        items: [
            {
                title: 'Events',
                href: eventsIndex(),
                icon: CalendarRange,
                permission: 'events.manage',
            },
            {
                title: 'Venue',
                href: venueShow(),
                icon: MapPinned,
                permission: 'events.manage',
            },
            {
                title: 'Athletics disciplines',
                href: disciplinesIndex(),
                icon: ListChecks,
                permission: 'events.manage',
            },
        ],
    },
    {
        label: 'Competition',
        items: [
            {
                title: 'Meets',
                href: meetsIndex(),
                icon: Medal,
                permission: [
                    'entries.manage',
                    'entries.manage-own-school',
                    'competition.manage',
                    'assignments.manage',
                    'accreditation.manage',
                ],
            },
            {
                title: 'Call room',
                href: callRoomIndex(),
                icon: DoorOpen,
                permission: 'callroom.check-in',
            },
            {
                title: 'Judge pad',
                href: judgeIndex(),
                icon: Ruler,
                permission: 'results.enter-field',
            },
            {
                title: 'Track pads',
                href: trackIndex(),
                icon: Timer,
                permission: ['results.start', 'results.enter-track'],
            },
            {
                title: 'Results desk',
                href: resultsIndex(),
                icon: FileCheck2,
                permission: [
                    'results.confirm-track',
                    'results.confirm-field',
                    'results.publish',
                    'protests.rule',
                ],
            },
        ],
    },
    {
        label: 'Live & broadcast',
        items: [
            {
                title: 'Broadcast console',
                href: displaysIndex(),
                icon: MonitorPlay,
                permission: 'displays.control',
            },
            {
                title: 'Public live results',
                href: liveIndex(),
                icon: Radio,
            },
        ],
    },
    {
        label: 'Registry',
        items: [
            {
                title: 'Schools & regions',
                href: organisationsIndex(),
                icon: Building2,
                permission: 'registry.manage',
            },
            {
                title: 'Athletes',
                href: athletesIndex(),
                icon: UserRound,
                permission: 'registry.manage',
            },
        ],
    },
    {
        label: 'Administration',
        items: [
            {
                title: 'Users',
                href: usersIndex(),
                icon: Users,
                permission: 'users.manage',
            },
            {
                title: 'Devices',
                href: devicesIndex(),
                icon: Smartphone,
                permission: 'devices.manage',
            },
        ],
    },
];

const groups = computed<NavGroup[]>(() =>
    allGroups
        .map((group) => ({
            ...group,
            items: group.items.filter(
                (item) =>
                    !item.permission ||
                    (Array.isArray(item.permission)
                        ? item.permission
                        : [item.permission]
                    ).some((p) => page.props.auth.can?.[p] === true),
            ),
        }))
        .filter((group) => group.items.length > 0),
);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link prefetch :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :groups="groups" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
