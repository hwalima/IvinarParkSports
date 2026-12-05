<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { UserPlus } from '@lucide/vue';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import UserFields from '@/components/admin/UserFields.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { create, index } from '@/routes/admin/users';
import type { RoleOption } from '@/types/admin';
import type { Option } from '@/types/arena';

defineProps<{ roles: RoleOption[]; schools: Option[] }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Users', href: index() },
            { title: 'Add user', href: create() },
        ],
    },
});
</script>

<template>
    <Head title="Add user" />

    <div class="flex max-w-4xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Administration"
            title="Add user"
            description="Give the person their email and first password. They can change the password and turn on two-factor sign-in under Settings."
        />

        <Form
            v-bind="UserController.store.form()"
            class="animate-rise overflow-hidden rounded-2xl border bg-card [--i:1]"
            v-slot="{ errors, processing }"
        >
            <div
                class="h-1 bg-gradient-to-r from-gold via-gold/60 to-transparent"
            />
            <div class="p-5 md:p-6">
                <UserFields
                    :roles="roles"
                    :schools="schools"
                    :errors="errors"
                />
            </div>
            <div
                class="flex flex-col-reverse gap-2 border-t bg-muted/40 px-5 py-4 sm:flex-row sm:justify-end md:px-6"
            >
                <Button variant="ghost" as-child>
                    <Link prefetch :href="index()">Cancel</Link>
                </Button>
                <Button :disabled="processing" data-test="create-user-button">
                    <Spinner v-if="processing" />
                    <UserPlus v-else class="size-4" />
                    Create account
                </Button>
            </div>
        </Form>
    </div>
</template>
