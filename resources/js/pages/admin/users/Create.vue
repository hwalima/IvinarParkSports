<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import UserFields from '@/components/admin/UserFields.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { create, index } from '@/routes/admin/users';
import type { RoleOption } from '@/types/admin';

defineProps<{ roles: RoleOption[] }>();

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
        <Heading
            title="Add user"
            description="Give the person their email and first password. They can change the password and turn on two-factor sign-in under Settings."
        />

        <Form
            v-bind="UserController.store.form()"
            class="flex flex-col gap-8"
            v-slot="{ errors, processing }"
        >
            <UserFields :roles="roles" :errors="errors" />

            <div class="flex gap-3">
                <Button :disabled="processing" data-test="create-user-button"
                    >Create account</Button
                >
                <Button variant="ghost" as-child>
                    <Link :href="index()">Cancel</Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
