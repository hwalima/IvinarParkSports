<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ScreenCanvas from '@/components/screen/ScreenCanvas.vue';
import ScreenIdle from '@/components/screen/ScreenIdle.vue';
import ScreenSchedule from '@/components/screen/ScreenSchedule.vue';
import ScreenUnit from '@/components/screen/ScreenUnit.vue';
import type { ScreenState } from '@/lib/live/types';
import { getJson, useLive } from '@/lib/live/useLive';
import { state as stateRoute } from '@/routes/screen';

/**
 * A display device (blueprint 07 §1): the LED screen, a TV or an OBS overlay.
 * What it shows is set from the Broadcast console; it follows changes live
 * over the socket, or by polling where there is none.
 */
const props = defineProps<{
    token: string;
    preview: boolean;
    state: ScreenState;
    reverb: boolean;
}>();

const state = ref<ScreenState>(props.state);
const lost = ref(false);

const display = computed(() => state.value.display);
const settings = computed(() => display.value.settings);
const view = computed(() => state.value.view);
const wide = computed(() => display.value.width / display.value.height >= 1.7);

const refresh = async () => {
    try {
        const body = await getJson<ScreenState | { unchanged: true }>(
            stateRoute.url(props.token, {
                query: {
                    stamp: state.value.stamp,
                    ...(props.preview ? { preview: 1 } : {}),
                },
            }),
        );
        lost.value = false;
        if (!('unchanged' in body)) {
            state.value = body;
        }
    } catch (error) {
        // A new link was made for this screen: say so instead of going blank.
        if (String(error).includes('404')) {
            lost.value = true;
        }
        throw error;
    }
};

const live = computed(
    () => view.value.type === 'unit' && view.value.unit.unit.stage === 'live',
);

const { status } = useLive({
    refresh,
    socket: props.reverb,
    channels: () =>
        [
            `display.${props.token}`,
            state.value.event ? `meet.${state.value.event.id}.public` : null,
        ].filter((name): name is string => name !== null),
    events: ['display.updated', 'unit.updated'],
    pollMs: () => (live.value ? 2000 : 5000),
    safetyMs: 20_000,
});

// Results rotate through the latest few.
const shown = ref(0);
let rotate: ReturnType<typeof setInterval> | null = null;
const startRotate = () => {
    if (rotate) {
        clearInterval(rotate);
    }
    rotate = setInterval(
        () => {
            const count =
                view.value.type === 'results' ? view.value.units.length : 1;
            shown.value = (shown.value + 1) % Math.max(1, count);
        },
        Math.max(6, settings.value.rotate_seconds * 2) * 1000,
    );
};
watch(() => settings.value.rotate_seconds, startRotate);
watch(
    () => (view.value.type === 'results' ? view.value.units.length : 0),
    (count) => {
        if (shown.value >= count) {
            shown.value = 0;
        }
    },
);

const rotating = computed(() =>
    view.value.type === 'results'
        ? (view.value.units[shown.value] ?? view.value.units[0])
        : null,
);

// The key that, when it changes, cross-fades the whole board.
const sceneKey = computed(() => {
    switch (view.value.type) {
        case 'unit':
            return `unit-${view.value.unit.unit.id}`;
        case 'results':
            return `results-${rotating.value?.unit.id}`;
        default:
            return view.value.type;
    }
});

onMounted(() => {
    startRotate();
    if (settings.value.transparent) {
        document.documentElement.style.background = 'transparent';
        document.body.style.background = 'transparent';
    }
});
onBeforeUnmount(() => rotate && clearInterval(rotate));
</script>

<template>
    <Head :title="display.name" />

    <ScreenCanvas
        :width="display.width"
        :height="display.height"
        :night="settings.night"
        :transparent="settings.transparent"
    >
        <div v-if="lost" class="lost">
            <p>This screen's link has changed.</p>
            <p class="small">Open the new link from the Broadcast console.</p>
        </div>

        <Transition v-else name="scene" mode="out-in">
            <div :key="sceneKey" class="scene">
                <ScreenUnit
                    v-if="view.type === 'unit'"
                    :data="view.unit"
                    :rows="settings.rows"
                    :seconds="settings.rotate_seconds"
                    :wide="wide"
                />
                <ScreenUnit
                    v-else-if="view.type === 'results' && rotating"
                    :data="rotating"
                    :rows="settings.rows"
                    :seconds="settings.rotate_seconds"
                    :wide="wide"
                />
                <ScreenSchedule
                    v-else-if="view.type === 'schedule'"
                    :items="view.items"
                    :event-name="state.event?.name ?? null"
                    :rows="settings.rows"
                    :seconds="settings.rotate_seconds"
                />
                <ScreenIdle
                    v-else-if="view.type === 'message'"
                    :event-name="state.event?.name ?? null"
                    :message="view.text || 'Welcome'"
                />
                <ScreenIdle
                    v-else
                    :event-name="state.event?.name ?? null"
                    :clock="settings.show_clock"
                />
            </div>
        </Transition>

        <span
            class="signal"
            :class="status"
            :title="status === 'offline' ? 'No connection' : status"
        />
    </ScreenCanvas>
</template>

<style scoped>
.scene {
    height: 100%;
}
.scene-enter-active,
.scene-leave-active {
    transition:
        opacity 0.45s ease,
        transform 0.45s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.scene-enter-from {
    opacity: 0;
    transform: translateX(3%);
}
.scene-leave-to {
    opacity: 0;
    transform: translateX(-3%);
}
.lost {
    height: 100%;
    display: grid;
    place-content: center;
    text-align: center;
    font-family: var(--font-display);
    font-size: calc(var(--u) * 7);
    font-weight: 800;
    text-transform: uppercase;
}
.lost .small {
    font-size: calc(var(--u) * 3.5);
    color: var(--color-gold);
}
/* A tiny dot in the corner: only red matters (no connection). */
.signal {
    position: absolute;
    right: calc(var(--u) * 1);
    bottom: calc(var(--u) * 1);
    width: calc(var(--u) * 0.8);
    height: calc(var(--u) * 0.8);
    border-radius: 50%;
    background: transparent;
}
.signal.offline {
    background: #dc2626;
    animation: blink 1s steps(2) infinite;
}
@keyframes blink {
    50% {
        opacity: 0;
    }
}
</style>
