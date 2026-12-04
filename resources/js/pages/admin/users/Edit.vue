<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import UserFields from '@/components/admin/UserFields.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/admin/users';
import type { RoleOption, StaffUser } from '@/types/admin';

const props = defineProps<{ user: StaffUser; roles: RoleOption[] }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Users', href: index() },
            { title: 'Edit user', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="`Edit ${props.user.name}`" />

    <div class="flex max-w-4xl flex-col gap-6 p-4 md:p-6">
        <Heading
            :title="props.user.name"
            description="Change details, roles or status. Every change is recorded in the audit log."
        />

        <Form
            v-bind="UserController.update.form(props.user.id)"
            class="flex flex-col gap-8"
            v-slot="{ errors, processing }"
        >
            <UserFields :roles="roles" :errors="errors" :user="props.user" />

            <div class="flex gap-3">
                <Button :disabled="processing" data-test="update-user-button"
                    >Save changes</Button
                >
                <Button variant="ghost" as-child>
                    <Link :href="index()">Cancel</Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
