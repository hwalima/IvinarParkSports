<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { Save, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import UserFields from '@/components/admin/UserFields.vue';
import ConfirmDialog from '@/components/arena/ConfirmDialog.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { destroy, edit, index } from '@/routes/admin/users';
import type { RoleOption, StaffUser } from '@/types/admin';
import type { Option } from '@/types/arena';

const props = defineProps<{
    user: StaffUser;
    roles: RoleOption[];
    schools: Option[];
}>();

defineOptions({
    layout: (props: { user: StaffUser }) => ({
        breadcrumbs: [
            { title: 'Users', href: index() },
            { title: props.user.name, href: edit(props.user.id) },
        ],
    }),
});

const page = usePage();
const confirmOpen = ref(false);

const canDelete = computed(
    () =>
        props.user.id !== page.props.auth.user.id &&
        (!props.user.roles.includes('super-admin') ||
            page.props.auth.roles.includes('super-admin')),
);
</script>

<template>
    <Head :title="`Edit ${props.user.name}`" />

    <div class="flex max-w-4xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            eyebrow="Administration"
            :title="props.user.name"
            description="Change details, roles or status. Every change is recorded in the audit log."
        >
            <template v-if="canDelete" #actions>
                <Button
                    variant="ghost"
                    class="text-destructive hover:bg-destructive/10 hover:text-destructive"
                    @click="confirmOpen = true"
                >
                    <Trash2 class="size-4" /> Delete account
                </Button>
            </template>
        </PageHeader>

        <Form
            v-bind="UserController.update.form(props.user.id)"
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
                    :user="props.user"
                />
            </div>
            <div
                class="flex flex-col-reverse gap-2 border-t bg-muted/40 px-5 py-4 sm:flex-row sm:justify-end md:px-6"
            >
                <Button variant="ghost" as-child>
                    <Link prefetch :href="index()">Cancel</Link>
                </Button>
                <Button :disabled="processing" data-test="update-user-button">
                    <Spinner v-if="processing" />
                    <Save v-else class="size-4" />
                    Save changes
                </Button>
            </div>
        </Form>
    </div>

    <ConfirmDialog
        v-model:open="confirmOpen"
        :title="`Delete ${props.user.name}'s account?`"
        description="They will no longer be able to sign in. The audit log keeps a record of what they did. To pause the account instead, switch it off and save."
        :action="destroy(props.user.id)"
    />
</template>
