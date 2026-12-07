<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    CalendarClock,
    Copy,
    ExternalLink,
    KeyRound,
    LayoutList,
    Megaphone,
    Monitor,
    MonitorPlay,
    Moon,
    Pencil,
    Plus,
    Radio,
    ScanEye,
    Sparkles,
    Target,
    Trash2,
    Trophy,
} from '@lucide/vue';
import { useNow } from '@vueuse/core';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import ConfirmDialog from '@/components/arena/ConfirmDialog.vue';
import EmptyState from '@/components/arena/EmptyState.vue';
import FormDialog from '@/components/arena/FormDialog.vue';
import NativeSelect from '@/components/arena/NativeSelect.vue';
import PageHeader from '@/components/arena/PageHeader.vue';
import DisplayFields from '@/components/displays/DisplayFields.vue';
import ScreenPreview from '@/components/displays/ScreenPreview.vue';
import type {
    ConsoleDisplay,
    ConsoleUnit,
    LayoutOption,
} from '@/components/displays/types';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatTime } from '@/lib/format';
import type { DisplaySettings } from '@/lib/live/types';
import {
    destroy,
    index as displaysIndex,
    store,
    switchMethod,
    token,
    update,
} from '@/routes/displays';

const props = defineProps<{
    displays: ConsoleDisplay[];
    events: { id: number; name: string; status_label: string }[];
    units: ConsoleUnit[];
    current_event: { id: number; name: string } | null;
    layouts: LayoutOption[];
    defaults: DisplaySettings;
    reverb: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Broadcast console', href: displaysIndex() }],
    },
});

const icons: Record<string, Component> = {
    auto: Sparkles,
    unit: Target,
    results: Trophy,
    schedule: CalendarClock,
    message: Megaphone,
    idle: Monitor,
};

const now = useNow({ interval: 15_000 });
const previews = ref(true);

// Create / edit
const creating = ref(false);
const createKey = ref(0);
const editing = ref<ConsoleDisplay | null>(null);
const editOpen = computed({
    get: () => editing.value !== null,
    set: (open: boolean) => {
        if (!open) {
            editing.value = null;
        }
    },
});

const openCreate = () => {
    createKey.value++;
    creating.value = true;
};

// Delete / new link
const removing = ref<ConsoleDisplay | null>(null);
const removeOpen = computed({
    get: () => removing.value !== null,
    set: (open: boolean) => !open && (removing.value = null),
});
const relinking = ref<ConsoleDisplay | null>(null);
const relinkOpen = computed({
    get: () => relinking.value !== null,
    set: (open: boolean) => !open && (relinking.value = null),
});

// Quick switches
const busy = ref<number | null>(null);
const quick = (display: ConsoleDisplay, data: Record<string, unknown>) => {
    busy.value = display.id;
    router.patch(switchMethod.url(display.id), data as Record<string, string>, {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => (busy.value = null),
    });
};

const unitsFor = (display: ConsoleDisplay) =>
    props.units
        .filter(
            (u) =>
                String(u.event_id) ===
                String(display.event_id ?? props.current_event?.id ?? ''),
        )
        .map((u) => ({
            value: String(u.id),
            label: `${u.scheduled_at ? formatTime(u.scheduled_at) + ' · ' : ''}${u.title}${u.label ? ' · ' + u.label : ''} · ${u.status_label}`,
        }));

const messages = ref<Record<number, string>>(
    Object.fromEntries(props.displays.map((d) => [d.id, d.options.message])),
);

const copy = async (display: ConsoleDisplay) => {
    try {
        await navigator.clipboard.writeText(display.url);
        toast.success(`Link for ${display.name} copied.`);
    } catch {
        toast.error('Could not copy. Long-press the link to copy it.');
    }
};

const seen = (display: ConsoleDisplay) => {
    if (!display.last_seen_at) {
        return 'Never opened';
    }
    const minutes = Math.round(
        (now.value.getTime() - Date.parse(display.last_seen_at)) / 60_000,
    );

    return minutes < 2
        ? 'On air'
        : minutes < 60
          ? `Seen ${minutes} min ago`
          : 'Offline';
};
</script>

<template>
    <Head title="Broadcast console" />

    <div class="mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6">
        <PageHeader
            eyebrow="Live & broadcast"
            title="Broadcast console"
            description="Every screen at the venue. Open a screen's link on the LED player, a TV or OBS, then switch what it shows from here: it changes on the screen straight away."
        >
            <template #meta>
                <p
                    class="mt-3 flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                >
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 font-semibold"
                    >
                        <Radio
                            class="size-3.5"
                            :class="reverb ? 'text-ok' : 'text-warning'"
                        />
                        {{
                            reverb
                                ? 'Instant updates (Reverb)'
                                : 'Screens refresh every few seconds'
                        }}
                    </span>
                    <span v-if="current_event"
                        >Meet on now:
                        <strong class="text-foreground">{{
                            current_event.name
                        }}</strong></span
                    >
                </p>
            </template>
            <template #actions>
                <Button variant="outline" @click="previews = !previews">
                    <ScanEye class="size-4" />
                    {{ previews ? 'Hide previews' : 'Show previews' }}
                </Button>
                <Button @click="openCreate"
                    ><Plus class="size-4" /> Add a screen</Button
                >
            </template>
        </PageHeader>

        <EmptyState
            v-if="displays.length === 0"
            :icon="MonitorPlay"
            title="No screens yet"
            description="Add the LED screen, a TV or an OBS overlay. Each gets its own link to open on that device."
        >
            <Button @click="openCreate"
                ><Plus class="size-4" /> Add a screen</Button
            >
        </EmptyState>

        <ul v-else class="grid gap-5 lg:grid-cols-2">
            <li
                v-for="(display, i) in displays"
                :key="display.id"
                class="card-lift animate-rise overflow-hidden rounded-2xl border bg-card"
                :style="{ '--i': i }"
            >
                <div class="flex items-start justify-between gap-3 p-4 pb-3">
                    <div class="min-w-0">
                        <h2
                            class="truncate font-display text-2xl leading-none font-bold uppercase"
                        >
                            {{ display.name }}
                        </h2>
                        <p
                            class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                        >
                            <span
                                class="inline-flex items-center gap-1.5 font-semibold"
                                :class="display.online ? 'text-ok' : ''"
                            >
                                <span
                                    class="size-2 rounded-full"
                                    :class="
                                        display.online
                                            ? 'animate-pulse bg-ok'
                                            : 'bg-muted-foreground/40'
                                    "
                                />
                                {{ seen(display) }}
                            </span>
                            <span class="tabular"
                                >{{ display.width }} ×
                                {{ display.height }}</span
                            >
                            <span>{{
                                display.event?.name ?? 'Follows the meet on now'
                            }}</span>
                        </p>
                    </div>
                    <div class="flex shrink-0 gap-1">
                        <Button
                            size="icon"
                            variant="ghost"
                            aria-label="Copy the screen's link"
                            title="Copy link"
                            @click="copy(display)"
                        >
                            <Copy class="size-4" />
                        </Button>
                        <Button
                            size="icon"
                            variant="ghost"
                            as="a"
                            :href="display.url"
                            target="_blank"
                            rel="noopener"
                            aria-label="Open the screen"
                            title="Open the screen"
                        >
                            <ExternalLink class="size-4" />
                        </Button>
                        <Button
                            size="icon"
                            variant="ghost"
                            aria-label="Edit"
                            title="Edit"
                            @click="editing = display"
                        >
                            <Pencil class="size-4" />
                        </Button>
                    </div>
                </div>

                <div v-if="previews" class="px-4">
                    <ScreenPreview
                        :url="display.url"
                        :width="display.width"
                        :height="display.height"
                        :version="display.version"
                    />
                </div>

                <div class="@container space-y-3 p-4">
                    <div
                        class="grid grid-cols-3 gap-1.5 @lg:grid-cols-6"
                        role="group"
                        :aria-label="`What ${display.name} shows`"
                    >
                        <button
                            v-for="option in layouts"
                            :key="option.value"
                            type="button"
                            :title="option.description"
                            :aria-pressed="display.layout === option.value"
                            :disabled="
                                busy === display.id ||
                                (option.value === 'unit' && !display.unit_id)
                            "
                            class="flex min-h-14 flex-col items-center justify-center gap-1 rounded-lg border px-1 py-2 text-[11px] leading-tight font-semibold transition hover:border-gold focus-visible:ring-4 focus-visible:ring-gold/40 focus-visible:outline-none disabled:opacity-40"
                            :class="
                                display.layout === option.value
                                    ? 'border-gold bg-gold text-ink'
                                    : ''
                            "
                            @click="quick(display, { layout: option.value })"
                        >
                            <component
                                :is="icons[option.value] ?? LayoutList"
                                class="size-4"
                            />
                            <span class="text-center">{{ option.label }}</span>
                        </button>
                    </div>

                    <div class="flex flex-col gap-2 @md:flex-row">
                        <NativeSelect
                            :model-value="
                                display.unit_id ? String(display.unit_id) : ''
                            "
                            placeholder="Put a heat or flight on this screen…"
                            :options="unitsFor(display)"
                            class="flex-1"
                            :aria-label="`Heat or flight on ${display.name}`"
                            @update:model-value="
                                (v) =>
                                    v &&
                                    v !== String(display.unit_id) &&
                                    quick(display, { unit_id: v })
                            "
                        />
                    </div>

                    <form
                        v-if="display.layout === 'message'"
                        class="flex gap-2"
                        @submit.prevent="
                            quick(display, {
                                message: messages[display.id] ?? '',
                            })
                        "
                    >
                        <Input
                            v-model="messages[display.id]"
                            maxlength="160"
                            placeholder="Type the announcement"
                            :aria-label="`Message on ${display.name}`"
                        />
                        <Button type="submit" :disabled="busy === display.id"
                            >Show</Button
                        >
                    </form>

                    <div
                        class="flex flex-wrap items-center gap-2 border-t pt-3"
                    >
                        <Button
                            size="sm"
                            :variant="
                                display.options.night ? 'default' : 'outline'
                            "
                            :aria-pressed="display.options.night"
                            @click="
                                quick(display, {
                                    night: !display.options.night,
                                })
                            "
                        >
                            <Moon class="size-4" /> Night
                        </Button>
                        <Button
                            size="sm"
                            :variant="
                                display.options.transparent
                                    ? 'default'
                                    : 'outline'
                            "
                            :aria-pressed="display.options.transparent"
                            @click="
                                quick(display, {
                                    transparent: !display.options.transparent,
                                })
                            "
                        >
                            <ScanEye class="size-4" /> Transparent
                        </Button>
                        <span class="flex-1" />
                        <Button
                            size="sm"
                            variant="ghost"
                            @click="relinking = display"
                        >
                            <KeyRound class="size-4" /> New link
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            class="text-bad hover:text-bad"
                            @click="removing = display"
                        >
                            <Trash2 class="size-4" /> Remove
                        </Button>
                    </div>
                </div>
            </li>
        </ul>
    </div>

    <FormDialog
        v-model:open="creating"
        title="Add a screen"
        description="You get a link to open on the screen. No sign-in is needed there, so keep the link private."
        :form="store.form()"
        :form-key="createKey"
        submit-label="Add screen"
        size="lg"
    >
        <template #default="{ errors }">
            <DisplayFields
                :display="null"
                :events="events"
                :units="units"
                :layouts="layouts"
                :defaults="defaults"
                :errors="errors"
            />
        </template>
    </FormDialog>

    <FormDialog
        v-model:open="editOpen"
        :title="`Edit ${editing?.name ?? ''}`"
        description="Changes show on the screen straight away."
        :form="update.form(editing?.id ?? 0)"
        :form-key="editing?.id ?? 0"
        submit-label="Save"
        size="lg"
    >
        <template #default="{ errors }">
            <DisplayFields
                v-if="editing"
                :display="editing"
                :events="events"
                :units="units"
                :layouts="layouts"
                :defaults="defaults"
                :errors="errors"
            />
        </template>
    </FormDialog>

    <ConfirmDialog
        v-model:open="removeOpen"
        :title="`Remove ${removing?.name ?? 'this screen'}?`"
        description="Its link stops working and the screen shows that it has been unpaired. You can add it again any time."
        confirm-label="Remove"
        :action="removing ? destroy(removing.id) : null"
    />

    <ConfirmDialog
        v-model:open="relinkOpen"
        :title="`Make a new link for ${relinking?.name ?? 'this screen'}?`"
        description="The old link stops working at once. Use this if the link was shared by mistake; then open the new link on the screen."
        confirm-label="Make new link"
        :action="relinking ? token(relinking.id) : null"
    />
</template>
