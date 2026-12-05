<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { Save } from '@lucide/vue';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import FormField from '@/components/arena/FormField.vue';
import Monogram from '@/components/arena/Monogram.vue';
import DeleteUser from '@/components/DeleteUser.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { edit } from '@/routes/profile';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Profile settings',
                href: edit(),
            },
        ],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const roles = computed(() =>
    page.props.auth.roles.map((slug: string) =>
        slug
            .split('-')
            .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
            .join(' '),
    ),
);
</script>

<template>
    <Head title="Profile settings" />

    <h1 class="sr-only">Profile settings</h1>

    <div class="grid gap-6">
        <div
            class="relative -m-5 mb-0 flex items-center gap-4 overflow-hidden rounded-t-2xl bg-ink p-5 text-white md:-m-6 md:mb-0 md:p-6"
        >
            <span
                class="absolute inset-0 track-lines opacity-40"
                aria-hidden="true"
            />
            <Monogram
                :name="user.name"
                colour="#fcb913"
                size="lg"
                class="relative ring-4 ring-gold/25"
            />
            <div class="relative min-w-0">
                <div
                    class="truncate font-display text-2xl font-bold tracking-wide uppercase"
                >
                    {{ user.name }}
                </div>
                <div class="truncate text-sm text-white/60">
                    {{ user.email }}
                </div>
                <div class="mt-2 flex flex-wrap gap-1">
                    <Badge
                        v-for="role in roles"
                        :key="role"
                        class="bg-gold text-ink hover:bg-gold"
                        >{{ role }}</Badge
                    >
                </div>
            </div>
        </div>

        <Heading
            variant="small"
            title="Profile"
            description="The name officials see on results and in the audit log."
        />

        <Form
            v-bind="ProfileController.update.form()"
            :options="{ preserveScroll: true }"
            class="grid gap-4"
            v-slot="{ errors, processing, recentlySuccessful }"
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Name" for="name" :error="errors.name">
                    <Input
                        id="name"
                        name="name"
                        :default-value="user.name"
                        required
                        autocomplete="name"
                        placeholder="Full name"
                    />
                </FormField>
                <FormField
                    label="Email address"
                    for="email"
                    :error="errors.email"
                >
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        :default-value="user.email"
                        required
                        autocomplete="username"
                        placeholder="Email address"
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
                        >Saved</span
                    >
                </Transition>
                <Button
                    type="submit"
                    :disabled="processing"
                    data-test="update-profile-button"
                >
                    <Spinner v-if="processing" />
                    <Save v-else class="size-4" />
                    Save
                </Button>
            </div>
        </Form>
    </div>

    <DeleteUser />
</template>
