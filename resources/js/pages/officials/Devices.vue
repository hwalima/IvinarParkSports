<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Ban,
    Monitor,
    Pencil,
    RotateCcw,
    ShieldCheck,
    Smartphone,
    Tablet,
    Trash2,
} from '@lucide/vue';
import { useNow } from '@vueuse/core';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/arena/ConfirmDialog.vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import FormDialog from '@/components/arena/FormDialog.vue';
import FormField from '@/components/arena/FormField.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import SearchInput from '@/components/arena/SearchInput.vue';
import SegmentedControl from '@/components/arena/SegmentedControl.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    destroy,
    index as devicesIndex,
    restore,
    revoke,
    update,
} from '@/routes/devices';

/**
 * Every phone and tablet that has opened a pad (blueprint 04 §2). A lost or
 * stolen one is revoked here: it is signed out at once and nothing more is
 * accepted from it, even if someone signs in on it again.
 */
type Device = {
    id: number;
    name: string;
    type: string | null;
    type_label: string | null;
    user: { id: number; name: string } | null;
    user_agent: string | null;
    ip: string | null;
    last_seen_at: string | null;
    created_at: string;
    revoked_at: string | null;
    revoked_by: string | null;
    revoked_reason: string | null;
    results: number;
    assignments: number;
};

const props = defineProps<{ devices: Device[] }>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Devices', href: devicesIndex() }],
    },
});

type Tab = 'active' | 'revoked' | 'all';
const tab = ref<Tab>('active');
const search = ref('');
const now = useNow({ interval: 30_000 });

const tabs = computed(() => [
    {
        value: 'active' as Tab,
        label: 'In use',
        count: props.devices.filter((d) => !d.revoked_at).length,
    },
    {
        value: 'revoked' as Tab,
        label: 'Revoked',
        count: props.devices.filter((d) => d.revoked_at).length,
    },
    { value: 'all' as Tab, label: 'All', count: props.devices.length },
]);

const shown = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.devices.filter((d) => {
        if (tab.value === 'active' && d.revoked_at) {
            return false;
        }
        if (tab.value === 'revoked' && !d.revoked_at) {
            return false;
        }

        return (
            term === '' ||
            `${d.name} ${d.user?.name ?? ''} ${d.type_label ?? ''} ${d.ip ?? ''}`
                .toLowerCase()
                .includes(term)
        );
    });
});

function minutesAgo(iso: string | null): number | null {
    return iso
        ? Math.round((now.value.getTime() - Date.parse(iso)) / 60_000)
        : null;
}

function seen(device: Device): string {
    const minutes = minutesAgo(device.last_seen_at);
    if (minutes === null) {
        return 'Never seen';
    }
    if (minutes < 3) {
        return 'Online now';
    }
    if (minutes < 60) {
        return `Seen ${minutes} min ago`;
    }
    if (minutes < 60 * 24) {
        return `Seen ${Math.round(minutes / 60)} h ago`;
    }

    return `Seen ${new Date(device.last_seen_at!).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}`;
}

const online = (device: Device) =>
    !device.revoked_at && (minutesAgo(device.last_seen_at) ?? 99) < 3;

function icon(device: Device) {
    const ua = (device.user_agent ?? '').toLowerCase();
    if (ua.includes('ipad') || ua.includes('tablet')) {
        return Tablet;
    }
    if (
        ua.includes('mobi') ||
        ua.includes('android') ||
        ua.includes('iphone')
    ) {
        return Smartphone;
    }

    return Monitor;
}

// Dialogs
const renaming = ref<Device | null>(null);
const renameOpen = computed({
    get: () => renaming.value !== null,
    set: (open: boolean) => !open && (renaming.value = null),
});
const revoking = ref<Device | null>(null);
const revokeOpen = computed({
    get: () => revoking.value !== null,
    set: (open: boolean) => !open && (revoking.value = null),
});
const restoring = ref<Device | null>(null);
const restoreOpen = computed({
    get: () => restoring.value !== null,
    set: (open: boolean) => !open && (restoring.value = null),
});
const removing = ref<Device | null>(null);
const removeOpen = computed({
    get: () => removing.value !== null,
    set: (open: boolean) => !open && (removing.value = null),
});
</script>

<template>
    <Head title="Devices" />

    <div class="mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6">
        <PageHeader
            eyebrow="Administration"
            title="Devices"
            description="Every phone and tablet that has opened a pad. If one is lost or stolen, revoke it: it is signed out at once and nothing more is accepted from it. Results it already wrote stay, marked with the device."
        />

        <div
            class="flex animate-rise flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <SegmentedControl v-model="tab" :options="tabs" label="Show" />
            <SearchInput
                v-model="search"
                placeholder="Search device or official"
            />
        </div>

        <EmptyState
            v-if="shown.length === 0"
            :icon="Smartphone"
            :title="
                devices.length === 0 ? 'No devices yet' : 'No devices match'
            "
            :description="
                devices.length === 0
                    ? 'A device appears here the first time an official opens a pad on it.'
                    : 'Try another search or tab.'
            "
        />

        <TransitionGroup
            v-else
            tag="ul"
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
            enter-active-class="transition duration-300"
            enter-from-class="opacity-0 translate-y-2"
            leave-active-class="transition duration-200 absolute"
            leave-to-class="opacity-0"
        >
            <li
                v-for="(device, i) in shown"
                :key="device.id"
                class="flex card-lift animate-rise flex-col overflow-hidden rounded-2xl border bg-card"
                :class="device.revoked_at ? 'border-destructive/40' : ''"
                :style="{ '--i': i }"
            >
                <div class="flex items-start gap-3 p-4">
                    <div
                        class="relative grid size-12 shrink-0 place-items-center rounded-2xl"
                        :class="
                            device.revoked_at
                                ? 'bg-destructive/10 text-destructive'
                                : 'bg-ink text-gold'
                        "
                    >
                        <component :is="icon(device)" class="size-6" />
                        <span
                            v-if="online(device)"
                            class="absolute -top-0.5 -right-0.5 flex size-3"
                        >
                            <span
                                class="absolute inline-flex size-full animate-ping rounded-full bg-ok opacity-60"
                            />
                            <span
                                class="relative inline-flex size-3 rounded-full border-2 border-card bg-ok"
                            />
                        </span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h2
                            class="truncate font-display text-xl leading-tight font-bold uppercase"
                        >
                            {{ device.name }}
                        </h2>
                        <p class="truncate text-sm text-muted-foreground">
                            {{ device.user?.name ?? 'Nobody signed in' }}
                            <template v-if="device.type_label">
                                · {{ device.type_label }}</template
                            >
                        </p>
                    </div>
                    <Button
                        size="icon"
                        variant="ghost"
                        aria-label="Rename"
                        title="Rename"
                        @click="renaming = device"
                    >
                        <Pencil class="size-4" />
                    </Button>
                </div>

                <dl
                    class="grid grid-cols-3 gap-px border-y bg-border text-center text-xs"
                >
                    <div class="bg-card px-2 py-2.5">
                        <dt class="text-muted-foreground">Last seen</dt>
                        <dd
                            class="mt-0.5 font-semibold"
                            :class="online(device) ? 'text-ok' : ''"
                        >
                            {{ seen(device).replace('Seen ', '') }}
                        </dd>
                    </div>
                    <div class="bg-card px-2 py-2.5">
                        <dt class="text-muted-foreground">Results</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums">
                            {{ device.results }}
                        </dd>
                    </div>
                    <div class="bg-card px-2 py-2.5">
                        <dt class="text-muted-foreground">Assigned</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums">
                            {{ device.assignments }}
                        </dd>
                    </div>
                </dl>

                <div
                    v-if="device.revoked_at"
                    class="flex items-start gap-2 bg-destructive/5 px-4 py-3 text-sm"
                >
                    <Ban class="mt-0.5 size-4 shrink-0 text-destructive" />
                    <div class="min-w-0">
                        <div class="font-semibold text-destructive">
                            Revoked
                            {{
                                new Date(device.revoked_at).toLocaleString(
                                    'en-GB',
                                    {
                                        day: 'numeric',
                                        month: 'short',
                                        hour: '2-digit',
                                        minute: '2-digit',
                                    },
                                )
                            }}
                            <template v-if="device.revoked_by">
                                by {{ device.revoked_by }}</template
                            >
                        </div>
                        <div
                            v-if="device.revoked_reason"
                            class="text-muted-foreground"
                        >
                            {{ device.revoked_reason }}
                        </div>
                    </div>
                </div>
                <p
                    v-else
                    class="truncate px-4 py-3 text-xs text-muted-foreground"
                    :title="device.user_agent ?? ''"
                >
                    <span v-if="device.ip" class="tabular-nums"
                        >{{ device.ip }} ·
                    </span>
                    First used
                    {{
                        new Date(device.created_at).toLocaleDateString(
                            'en-GB',
                            { day: 'numeric', month: 'short', year: 'numeric' },
                        )
                    }}
                </p>

                <footer class="mt-auto flex flex-wrap gap-2 p-4 pt-0">
                    <Button
                        v-if="!device.revoked_at"
                        size="sm"
                        variant="destructive"
                        @click="revoking = device"
                    >
                        <Ban class="size-4" /> Revoke
                    </Button>
                    <Button
                        v-else
                        size="sm"
                        variant="outline"
                        @click="restoring = device"
                    >
                        <RotateCcw class="size-4" /> Allow again
                    </Button>
                    <Button
                        v-if="device.results === 0"
                        size="sm"
                        variant="ghost"
                        @click="removing = device"
                    >
                        <Trash2 class="size-4" /> Remove
                    </Button>
                </footer>
            </li>
        </TransitionGroup>

        <FormDialog
            v-model:open="renameOpen"
            title="Rename device"
            description="A name the officials will recognise, like “Starter tablet” or “Lane 3 phone”."
            :form="renaming ? update.form(renaming.id) : update.form(0)"
            :form-key="renaming?.id"
        >
            <template #default="{ errors }">
                <FormField label="Name" for="d-name" :error="errors.name">
                    <Input
                        id="d-name"
                        name="name"
                        required
                        maxlength="80"
                        :default-value="renaming?.name"
                    />
                </FormField>
            </template>
        </FormDialog>

        <FormDialog
            v-model:open="revokeOpen"
            :title="`Revoke ${revoking?.name ?? 'device'}?`"
            description="It is signed out at once. Its official must use another device. Changes still waiting on it are refused and stay on it for the referee to read."
            :form="revoking ? revoke.form(revoking.id) : revoke.form(0)"
            :form-key="revoking?.id"
            submit-label="Revoke device"
        >
            <template #default="{ errors }">
                <div
                    class="flex items-start gap-3 rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm"
                >
                    <ShieldCheck
                        class="mt-0.5 size-4 shrink-0 text-destructive"
                    />
                    <span
                        >The official's “remember me” sign-ins are also ended on
                        every device, so a lost phone cannot slip back in.</span
                    >
                </div>
                <FormField
                    label="Reason"
                    for="d-reason"
                    optional
                    :error="errors.reason || errors.status"
                >
                    <Input
                        id="d-reason"
                        name="reason"
                        maxlength="160"
                        placeholder="Lost at the long jump pit"
                    />
                </FormField>
            </template>
        </FormDialog>

        <ConfirmDialog
            v-model:open="restoreOpen"
            :title="`Allow ${restoring?.name ?? 'this device'} again?`"
            description="It can open pads again once its official signs in on it."
            confirm-label="Allow again"
            :action="restoring ? restore(restoring.id) : null"
        />

        <ConfirmDialog
            v-model:open="removeOpen"
            :title="`Remove ${removing?.name ?? 'this device'}?`"
            description="It wrote no results, so nothing is lost. If it opens a pad again it registers as a new device."
            confirm-label="Remove"
            :action="removing ? destroy(removing.id) : null"
        />
    </div>
</template>
