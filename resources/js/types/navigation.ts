import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
};

export type NavLink = NavItem & {
    /** Only highlight on this exact URL (not on sub-pages). */
    exact?: boolean;
    /** Permission that unlocks the link. The server checks it too. */
    permission?: string | string[];
};

export type NavGroup = {
    label: string;
    items: NavLink[];
};
