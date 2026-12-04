<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { KeyRound } from '@lucide/vue';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import FormField from '@/components/arena/FormField.vue';
import Heading from '@/components/Heading.vue';
import type { Props as ManageTwoFactorProps } from '@/components/ManageTwoFactor.vue';
import ManageTwoFactor from '@/components/ManageTwoFactor.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { edit } from '@/routes/security';

// oxfmt-ignore
type Props = {
    passwordRules: string;
} &
    ManageTwoFactorProps;

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Security settings',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Security settings" />

    <h1 class="sr-only">Security settings</h1>

    <div class="grid gap-6">
        <Heading
            variant="small"
            title="Password"
            description="Use a long, random password that you don't use anywhere else."
        />

        <Form
            v-bind="SecurityController.update.form()"
            :options="{
                preserveScroll: true,
            }"
            reset-on-success
            :reset-on-error="[
                'password',
                'password_confirmation',
                'current_password',
            ]"
            class="grid gap-4"
            v-slot="{ errors, processing, recentlySuccessful }"
        >
            <FormField
                label="Current password"
                for="current_password"
                :error="errors.current_password"
            >
                <PasswordInput
                    id="current_password"
                    name="current_password"
                    autocomplete="current-password"
                    placeholder="Current password"
                />
            </FormField>

            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="New password"
                    for="password"
                    :error="errors.password"
                >
                    <PasswordInput
                        id="password"
                        name="password"
                        autocomplete="new-password"
                        placeholder="New password"
                        :passwordrules="props.passwordRules"
                    />
                </FormField>
                <FormField
                    label="Confirm new password"
                    for="password_confirmation"
                    :error="errors.password_confirmation"
                >
                    <PasswordInput
                        id="password_confirmation"
                        name="password_confirmation"
                        autocomplete="new-password"
                        placeholder="Type it again"
                        :passwordrules="props.passwordRules"
                    />
                </FormField>
            </div>

            <div class="flex items-center justify-end gap-3">
                <Transition
                    enter-active-class="transition duration-300"
                    enter-from-class="opacity-0 translate-x-2"
                    leave-active-class="transition duration-500"
                    leave-to-class="opacity-0"
                >
                    <span v-if="recentlySuccessful" class="text-sm text-ok"
                        >Password changed</span
                    >
                </Transition>
                <Button
                    type="submit"
                    :disabled="processing"
                    data-test="update-password-button"
                >
                    <Spinner v-if="processing" />
                    <KeyRound v-else class="size-4" />
                    Change password
                </Button>
            </div>
        </Form>
    </div>

    <ManageTwoFactor
        :canManageTwoFactor="canManageTwoFactor"
        :requiresConfirmation="requiresConfirmation"
        :twoFactorEnabled="twoFactorEnabled"
    />
</template>
