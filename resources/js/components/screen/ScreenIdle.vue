<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ScreenClock from '@/components/screen/ScreenClock.vue';

withDefaults(
    defineProps<{
        eventName: string | null;
        message?: string | null;
        clock?: boolean;
    }>(),
    { message: null, clock: true },
);
</script>

<template>
    <div class="idle">
        <div class="glow" />
        <span class="logo"><AppLogoIcon class="icon" /></span>
        <p v-if="message" class="message">{{ message }}</p>
        <template v-else>
            <p class="venue">Ivinar Park Sports Arena</p>
            <p v-if="eventName" class="event">{{ eventName }}</p>
            <ScreenClock v-if="clock" class="clock" />
        </template>
    </div>
</template>

<style scoped>
.idle {
    position: relative;
    height: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: calc(var(--u) * 2.5);
    text-align: center;
    font-family: var(--font-display);
    text-transform: uppercase;
}
.glow {
    position: absolute;
    inset: 10%;
    background: radial-gradient(
        circle,
        rgb(252 185 19 / 0.18),
        transparent 60%
    );
    animation: breathe 6s ease-in-out infinite;
    pointer-events: none;
}
@keyframes breathe {
    50% {
        transform: scale(1.12);
        opacity: 0.6;
    }
}
.logo {
    display: grid;
    place-items: center;
    width: calc(var(--u) * 16);
    height: calc(var(--u) * 16);
    border-radius: calc(var(--u) * 2);
    background: var(--color-gold);
    color: var(--color-ink);
    animation: arena-rise 0.6s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
.icon {
    width: 70%;
    height: 70%;
}
.venue {
    font-size: calc(var(--u) * 8);
    font-weight: 800;
    line-height: 0.95;
}
.event {
    font-size: calc(var(--u) * 5);
    font-weight: 600;
    color: var(--color-gold);
}
.clock {
    font-size: calc(var(--u) * 12);
    line-height: 1;
}
.message {
    max-width: 90%;
    font-size: calc(var(--u) * 11);
    font-weight: 800;
    line-height: 1;
    overflow-wrap: anywhere;
    animation: arena-rise 0.6s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
</style>
