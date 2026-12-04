<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Plus, Search, ShieldCheck } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create, edit, index } from '@/routes/admin/users';
import type { Paginated, StaffUser } from '@/types/admin';

type Props = {
    users: Paginated<StaffUser>;
    filters: { search: string };
};

defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Users', href: index() }],
    },
});

function roleLabel(slug: string): string {
    return slug
        .split('-')
        .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
        .join(' ');
}

function lastSeen(iso: string | null): string {
    if (!iso) {
        return 'Never';
    }

    return new Intl.DateTimeFormat('en-ZW', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Africa/Harare',
    }).format(new Date(iso));
}
</script>

<template>
    <Head title="Users" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <Heading
                title="Users"
                description="Officials and staff who can sign in. There is no public sign-up: accounts are created here."
            />
            <Button as-child>
                <Link :href="create()">
                    <Plus class="size-4" />
                    Add user
                </Link>
            </Button>
        </div>

        <Form
            v-bind="index.form()"
            class="flex max-w-md gap-2"
            :options="{ preserveState: true }"
        >
            <Input
                name="search"
                :default-value="filters.search"
                placeholder="Search name or email"
                aria-label="Search users"
            />
            <Button type="submit" variant="secondary" aria-label="Search">
                <Search class="size-4" />
            </Button>
        </Form>

        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Name</th>
                        <th class="px-4 py-3 font-medium">Roles</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="hidden px-4 py-3 font-medium md:table-cell">
                            Last sign-in
                        </th>
                        <th class="px-4 py-3">
                            <span class="sr-only">Edit</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="user in users.data"
                        :key="user.id"
                        class="border-t"
                    >
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-1.5 font-medium">
                                {{ user.name }}
                                <ShieldCheck
                                    v-if="user.two_factor_enabled"
                                    class="size-4 text-ok"
                                    aria-label="Two-factor on"
                                />
                            </div>
                            <div class="text-muted-foreground">
                                {{ user.email }}
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                <Badge
                                    v-for="role in user.roles"
                                    :key="role"
                                    :variant="
                                        role === 'super-admin'
                                            ? 'default'
                                            : 'secondary'
                                    "
                                >
                                    {{ roleLabel(role) }}
                                </Badge>
                                <span
                                    v-if="user.roles.length === 0"
                                    class="text-muted-foreground"
                                    >No role</span
                                >
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <Badge v-if="user.is_active" variant="outline">
                                <span class="size-1.5 rounded-full bg-ok" />
                                Active
                            </Badge>
                            <Badge v-else variant="destructive">
                                Switched off
                            </Badge>
                        </td>
                        <td
                            class="hidden px-4 py-3 text-muted-foreground tabular md:table-cell"
                        >
                            {{ lastSeen(user.last_login_at) }}
                        </td>
                        <td class="px-4 py-3 text-right">
                            <Button variant="ghost" size="sm" as-child>
                                <Link :href="edit(user.id)">Edit</Link>
                            </Button>
                        </td>
                    </tr>
                    <tr v-if="users.data.length === 0">
                        <td
                            colspan="5"
                            class="px-4 py-10 text-center text-muted-foreground"
                        >
                            No users found.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="users.last_page > 1"
            class="flex items-center justify-between text-sm text-muted-foreground"
        >
            <span>{{ users.from }}–{{ users.to }} of {{ users.total }}</span>
            <div class="flex gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="!users.prev_page_url"
                    as-child
                >
                    <Link :href="users.prev_page_url ?? ''">Previous</Link>
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="!users.next_page_url"
                    as-child
                >
                    <Link :href="users.next_page_url ?? ''">Next</Link>
                </Button>
            </div>
        </div>
    </div>
</template>
