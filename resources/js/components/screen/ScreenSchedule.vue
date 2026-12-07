<script setup lang="ts">
import { computed, toRef } from 'vue';
import ScreenClock from '@/components/screen/ScreenClock.vue';
import ScreenStage from '@/components/screen/ScreenStage.vue';
import type { ProgrammeEntry } from '@/lib/live/types';
import { usePager } from '@/lib/live/usePager';
import { formatTime } from '@/lib/format';

const props = defineProps<{
    items: ProgrammeEntry[];
    eventName: string | null;
    rows: number;
    seconds: number;
}>();

const { page, pages, visible } = usePager(
    computed(() => props.items),
    toRef(props, 'rows'),
    toRef(props, 'seconds'),
);

const at = (local: string | null) => (local ? formatTime(local) : '–');
</script>

<template>
    <div class="board">
        <header class="head">
            <div>
                <p class="kicker">
                    {{ eventName ?? 'Ivinar Park Sports Arena' }}
                </p>
                <h1 class="title">Coming up</h1>
            </div>
            <ScreenClock class="clock" />
        </header>

        <p v-if="items.length === 0" class="empty">
            That is the end of today's programme.
        </p>

        <TransitionGroup
            v-else
            tag="ol"
            name="row"
            class="rows"
            :style="{ '--rows': rows }"
        >
            <li
                v-for="(item, i) in visible"
                :key="item.id"
                class="row"
                :style="{ '--i': i }"
            >
                <span class="time">{{ at(item.scheduled_at) }}</span>
                <span class="what">{{ item.title }}</span>
                <span v-if="item.space" class="where">{{ item.space }}</span>
                <ScreenStage :stage="item.stage" class="chip" />
            </li>
        </TransitionGroup>

        <footer v-if="pages > 1" class="pager">
            <i v-for="n in pages" :key="n" :class="{ on: n - 1 === page }" />
        </footer>
    </div>
</template>

<style scoped>
.board {
    display: flex;
    flex-direction: column;
    height: 100%;
    gap: calc(var(--u) * 1.5);
}
.head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    border-bottom: calc(var(--u) * 0.5) solid var(--color-gold);
    padding-bottom: calc(var(--u) * 1.2);
}
.kicker {
    font-size: calc(var(--u) * 4);
    font-weight: 700;
    color: var(--color-gold);
    text-transform: uppercase;
    letter-spacing: 0.08em;
}
.title {
    font-family: var(--font-display);
    font-size: calc(var(--u) * 9);
    font-weight: 800;
    text-transform: uppercase;
    line-height: 0.95;
}
.clock {
    font-size: calc(var(--u) * 9);
    line-height: 0.9;
}
.empty {
    flex: 1;
    display: grid;
    place-items: center;
    font-family: var(--font-display);
    font-size: calc(var(--u) * 6);
    text-transform: uppercase;
    color: rgb(255 255 255 / 0.7);
}
.rows {
    flex: 1;
    display: grid;
    grid-template-rows: repeat(var(--rows), 1fr);
    gap: calc(var(--u) * 0.6);
    min-height: 0;
}
.row {
    display: flex;
    align-items: center;
    gap: calc(var(--u) * 2.5);
    padding: 0 calc(var(--u) * 1.5);
    background: rgb(255 255 255 / 0.05);
    border-radius: calc(var(--u) * 0.5);
    font-family: var(--font-display);
    font-size: calc(var(--u) * 6);
    font-weight: 700;
    text-transform: uppercase;
    line-height: 1;
    animation: arena-rise 0.45s cubic-bezier(0.2, 0.8, 0.2, 1) both;
    animation-delay: calc(var(--i) * 60ms);
}
.time {
    width: 3.2em;
    color: var(--color-gold);
    font-variant-numeric: tabular-nums;
}
.what {
    flex: 1;
    min-width: 0;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.where {
    font-size: 0.6em;
    color: rgb(255 255 255 / 0.65);
    white-space: nowrap;
}
.chip {
    font-size: 0.6em;
}
.pager {
    display: flex;
    justify-content: flex-end;
    gap: calc(var(--u) * 0.8);
}
.pager i {
    width: calc(var(--u) * 1.4);
    height: calc(var(--u) * 1.4);
    border-radius: 50%;
    background: rgb(255 255 255 / 0.25);
    transition:
        background 0.3s,
        transform 0.3s;
}
.pager i.on {
    background: var(--color-gold);
    transform: scale(1.25);
}
.row-move {
    transition: transform 0.6s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.row-leave-active {
    position: absolute;
    opacity: 0;
    transition: opacity 0.2s;
}
</style>
