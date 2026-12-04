<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { RoleOption, StaffUser } from '@/types/admin';

type Props = {
    roles: RoleOption[];
    errors: Record<string, string | undefined>;
    user?: StaffUser;
};

const props = defineProps<Props>();

const isEditing = props.user !== undefined;

function roleError(): string | undefined {
    return (
        props.errors.roles ??
        Object.entries(props.errors).find(([key]) =>
            key.startsWith('roles.'),
        )?.[1]
    );
}
</script>

<template>
    <div class="grid gap-6 md:grid-cols-2">
        <div class="grid gap-2">
            <Label for="name">Full name</Label>
            <Input
                id="name"
                name="name"
                :default-value="user?.name"
                required
                autocomplete="off"
            />
            <InputError :message="errors.name" />
        </div>

        <div class="grid gap-2">
            <Label for="email">Email address</Label>
            <Input
                id="email"
                type="email"
                name="email"
                :default-value="user?.email"
                required
                autocomplete="off"
            />
            <InputError :message="errors.email" />
        </div>

        <div class="grid gap-2">
            <Label for="phone">Phone (optional)</Label>
            <Input
                id="phone"
                type="tel"
                name="phone"
                :default-value="user?.phone ?? ''"
                autocomplete="off"
                placeholder="+263 …"
            />
            <InputError :message="errors.phone" />
        </div>

        <div v-if="isEditing" class="grid gap-2">
            <Label for="is_active">Account status</Label>
            <select
                id="is_active"
                name="is_active"
                class="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            >
                <option value="1" :selected="user?.is_active">Active</option>
                <option value="0" :selected="!user?.is_active">
                    Switched off (cannot sign in)
                </option>
            </select>
            <InputError :message="errors.is_active" />
        </div>
    </div>

    <fieldset class="grid gap-3">
        <legend class="mb-2 text-sm font-medium">Roles</legend>
        <p class="-mt-1 mb-1 text-sm text-muted-foreground">
            Choose every role this person will do. Rights for a single event
            (for example one field event) are assigned later, per meet.
        </p>
        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            <label
                v-for="role in roles"
                :key="role.value"
                class="flex min-h-11 cursor-pointer items-center gap-3 rounded-md border px-3 py-2 text-sm has-checked:border-gold has-checked:bg-gold/10"
            >
                <input
                    type="checkbox"
                    name="roles[]"
                    :value="role.value"
                    :checked="user?.roles.includes(role.value)"
                    class="size-4 accent-gold"
                />
                <span>{{ role.label }}</span>
            </label>
        </div>
        <InputError :message="roleError()" />
    </fieldset>

    <fieldset class="grid gap-6 md:grid-cols-2">
        <legend class="mb-2 text-sm font-medium">
            {{ isEditing ? 'Set a new password (optional)' : 'First password' }}
        </legend>
        <div class="grid gap-2">
            <Label for="password">Password</Label>
            <PasswordInput
                id="password"
                name="password"
                :required="!isEditing"
                autocomplete="new-password"
            />
            <InputError :message="errors.password" />
        </div>
        <div class="grid gap-2">
            <Label for="password_confirmation">Confirm password</Label>
            <PasswordInput
                id="password_confirmation"
                name="password_confirmation"
                :required="!isEditing"
                autocomplete="new-password"
            />
        </div>
    </fieldset>
</template>
