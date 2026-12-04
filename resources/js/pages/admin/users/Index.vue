<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Pencil,
    Plus,
    ShieldCheck,
    Trash2,
    UserRoundX,
    Users,
} from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDialog from '@/components/arena/ConfirmDialog.vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import Monogram from '@/components/arena/Monogram.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import Pagination from '@/components/arena/Pagination.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useFilters } from '@/composables/useFilters';
import { create, destroy, edit, index } from '@/routes/admin/users';
import type { Paginated, StaffUser } from '@/types/admin';
import type { RouteDefinition } from '@/wayfinder';

const props = defineProps<{
    users: Paginated<StaffUser>;
    filters: { search: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Users', href: index() }],
    },
});

const page = usePage();
const filters = useFilters(() => index().url, { search: props.filters.search });

function roleLabel(slug: string): string {
    return slug
        .split('-')
        .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
        .join(' ');
}

function lastSeen(iso: string | null): string {
    if (!iso) {
        return 'Never signed in';
    }

    return new Intl.DateTimeFormat('en-ZW', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Africa/Harare',
    }).format(new Date(iso));
}

function canDelete(user: StaffUser): boolean {
    const me = page.props.auth.user;

    if (user.id === me.id) {
        return false;
    }

    return (
        !user.roles.includes('super-admin') ||
        page.props.auth.roles.includes('super-admin')
    );
}

const confirmOpen = ref(false);
const deleting = ref<{
    name: string;
    action: RouteDefinition<'delete'>;
} | null>(null);

function askDelete(user: StaffUser): void {
    deleting.value = { name: user.name, action: destroy(user.id) };
    confirmOpen.value = true;
}
</script>

<template>
    <Head title="Users" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Administration"
            title="Users"
            description="Officials and staff who can sign in. There is no public sign-up: accounts are created here."
        >
            <template #actions>
                <Button as-child>
                    <Link prefetch :href="create()"
                        ><Plus class="size-4" /> Add user</Link
                    >
                </Button>
            </template>
        </PageHeader>

        <div class="animate-rise [--i:1]">
            <SearchInput
                v-model="filters.search"
                placeholder="Search name or email"
            />
        </div>

        <TransitionGroup
            v-if="users.data.length"
            tag="div"
            class="grid gap-3"
            move-class="transition duration-500"
            enter-active-class="transition duration-300"
            enter-from-class="opacity-0 translate-y-2"
        >
            <article
                v-for="(user, i) in users.data"
                :key="user.id"
                class="group flex card-lift animate-rise flex-col gap-3 rounded-2xl border bg-card p-4 sm:flex-row sm:items-center"
                :style="{ '--i': i + 2 }"
            >
                <div class="flex min-w-0 flex-1 items-center gap-3">
                    <div class="relative">
                        <Monogram
                            :name="user.name"
                            :colour="user.is_active ? '#0a0a0a' : '#6b6b6b'"
                        />
                        <span
                            class="absolute -right-0.5 -bottom-0.5 size-3 rounded-full ring-2 ring-background"
                            :class="
                                user.is_active ? 'bg-ok' : 'bg-muted-foreground'
                            "
                            :title="user.is_active ? 'Active' : 'Switched off'"
                        />
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 font-medium">
                            <span class="truncate">{{ user.name }}</span>
                            <ShieldCheck
                                v-if="user.two_factor_enabled"
                                class="size-4 shrink-0 text-ok"
                                aria-label="Two-factor on"
                            />
                            <span
                                v-if="user.id === page.props.auth.user.id"
                                class="text-xs text-muted-foreground"
                                >(you)</span
                            >
                        </div>
                        <div class="truncate text-sm text-muted-foreground">
                            {{ user.email }}
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap gap-1 sm:w-64">
                    <Badge
                        v-for="role in user.roles"
                        :key="role"
                        :class="
                            role === 'super-admin'
                                ? 'bg-gold text-ink hover:bg-gold'
                                : ''
                        "
                        :variant="
                            role === 'super-admin' ? 'default' : 'secondary'
                        "
                    >
                        {{ roleLabel(role) }}
                    </Badge>
                    <span
                        v-if="user.roles.length === 0"
                        class="text-sm text-muted-foreground"
                        >No role</span
                    >
                    <Badge v-if="!user.is_active" variant="destructive"
                        >Switched off</Badge
                    >
                </div>

                <div
                    class="hidden w-44 text-sm text-muted-foreground tabular lg:block"
                >
                    {{ lastSeen(user.last_login_at) }}
                </div>

                <div class="flex gap-1 sm:justify-end">
                    <Button variant="ghost" size="sm" as-child>
                        <Link prefetch :href="edit(user.id)"
                            ><Pencil class="size-4" /> Edit</Link
                        >
                    </Button>
                    <Button
                        v-if="canDelete(user)"
                        variant="ghost"
                        size="icon"
                        class="text-destructive hover:text-destructive"
                        :aria-label="`Delete ${user.name}`"
                        @click="askDelete(user)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </article>
        </TransitionGroup>

        <EmptyState
            v-else
            :icon="filters.search ? UserRoundX : Users"
            :title="filters.search ? 'Nobody matches' : 'No users yet'"
            :description="
                filters.search
                    ? 'Try another name or email.'
                    : 'Create accounts for your officials.'
            "
        />

        <Pagination :page="users" noun="users" />
    </div>

    <ConfirmDialog
        v-model:open="confirmOpen"
        :title="`Delete ${deleting?.name ?? ''}'s account?`"
        description="They will no longer be able to sign in. The audit log keeps a record of what they did. To pause an account instead, edit it and switch it off."
        :action="deleting?.action ?? null"
    />
</template>
