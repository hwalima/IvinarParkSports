<script setup lang="ts">
import { computed, toRef } from 'vue';
import ScreenClock from '@/components/screen/ScreenClock.vue';
import ScreenStage from '@/components/screen/ScreenStage.vue';
import type { PublicRow, PublicUnit } from '@/lib/live/types';
import { usePager } from '@/lib/live/usePager';

/**
 * One heat or flight on the big screen: start list before, live while it
 * runs, results after. Rows re-rank with a slide, never a jump.
 */
const props = defineProps<{
    data: PublicUnit;
    rows: number;
    seconds: number;
    wide: boolean;
}>();

const list = computed<PublicRow[]>(() => props.data.rows);
const { page, pages, visible } = usePager(
    list,
    toRef(props, 'rows'),
    toRef(props, 'seconds'),
);

const field = computed(() => props.data.unit.kind === 'field');
const results = computed(() => props.data.has_results);
const lastSeries = (row: PublicRow) => row.series.slice(-3);

const status = (row: PublicRow) =>
    row.status !== 'ok' ? row.status.toUpperCase() : null;
</script>

<template>
    <div class="board">
        <header class="head">
            <div class="titles">
                <p class="kicker">
                    {{ data.unit.label }}
                    <template v-if="data.unit.space">
                        · {{ data.unit.space }}</template
                    >
                </p>
                <h1 class="title">{{ data.unit.title }}</h1>
            </div>
            <div class="side">
                <ScreenStage :stage="data.unit.stage" class="badge" />
                <ScreenClock
                    v-if="data.start"
                    :start-at="data.start.at"
                    class="race"
                />
            </div>
        </header>

        <div
            v-if="data.current"
            :key="`${data.current.key}-${data.current.round}`"
            class="up animate-rise"
        >
            <span class="up-label">Up now · R{{ data.current.round }}</span>
            <span class="up-name">{{ data.current.name }}</span>
            <span class="up-school">{{ data.current.school }}</span>
        </div>

        <TransitionGroup
            tag="ol"
            name="row"
            class="rows"
            :style="{ '--rows': rows }"
        >
            <li
                v-for="(row, i) in visible"
                :key="row.key"
                class="row"
                :class="{
                    dim: row.status !== 'ok',
                    top: results && row.place === 1,
                }"
                :style="{ '--i': i }"
            >
                <span class="place">
                    <template v-if="results">{{ row.place ?? '' }}</template>
                    <template v-else-if="!field">{{
                        row.lane ?? row.order
                    }}</template>
                    <template v-else>{{ row.order }}</template>
                </span>
                <span v-if="results && !field && row.lane" class="lane">{{
                    row.lane
                }}</span>
                <span
                    class="bar"
                    :style="{ background: row.colour ?? '#6b6b6b' }"
                />
                <span class="who">
                    <span class="name">{{ row.name }}</span>
                    <span class="school">{{ row.school }}</span>
                </span>
                <span v-if="field && wide && results" class="series">
                    <span
                        v-for="s in lastSeries(row)"
                        :key="s.label"
                        class="try"
                    >
                        <small>{{ s.label }}</small>{{ s.value ?? '–' }}
                    </span>
                </span>
                <Transition name="flip" mode="out-in">
                    <span :key="row.mark ?? status(row) ?? ''" class="mark">
                        {{ status(row) ?? row.mark ?? '' }}
                    </span>
                </Transition>
            </li>
        </TransitionGroup>

        <footer class="foot">
            <span>{{ data.unit.event.name }}</span>
            <span
                v-if="data.wind !== null"
                :class="{ warn: data.wind_assisted }"
            >
                Wind {{ Number(data.wind) > 0 ? '+' : '' }}{{ data.wind }} m/s{{
                    data.wind_assisted ? ' · wind-assisted' : ''
                }}
            </span>
            <span v-if="pages > 1" class="pager">
                <i
                    v-for="n in pages"
                    :key="n"
                    :class="{ on: n - 1 === page }"
                />
            </span>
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
    gap: calc(var(--u) * 3);
    border-bottom: calc(var(--u) * 0.5) solid var(--color-gold);
    padding-bottom: calc(var(--u) * 1.2);
}
.titles {
    min-width: 0;
}
.kicker {
    font-size: calc(var(--u) * 4);
    font-weight: 700;
    color: var(--color-gold);
    text-transform: uppercase;
    letter-spacing: 0.08em;
    line-height: 1;
}
.title {
    font-family: var(--font-display);
    font-size: calc(var(--u) * 9);
    font-weight: 800;
    text-transform: uppercase;
    line-height: 0.95;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.side {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: calc(var(--u) * 1);
}
.badge {
    font-size: calc(var(--u) * 4);
}
.race {
    font-size: calc(var(--u) * 9);
    line-height: 0.9;
}
.up {
    display: flex;
    align-items: baseline;
    gap: calc(var(--u) * 2);
    padding: calc(var(--u) * 0.8) calc(var(--u) * 2);
    background: var(--color-gold);
    color: var(--color-ink);
    border-radius: calc(var(--u) * 0.6);
    font-family: var(--font-display);
    text-transform: uppercase;
}
.up-label {
    font-size: calc(var(--u) * 3.6);
    font-weight: 700;
    letter-spacing: 0.08em;
}
.up-name {
    font-size: calc(var(--u) * 6);
    font-weight: 800;
}
.up-school {
    margin-left: auto;
    font-size: calc(var(--u) * 4);
    font-weight: 600;
}
.rows {
    position: relative;
    flex: 1;
    display: grid;
    grid-template-rows: repeat(var(--rows), 1fr);
    gap: calc(var(--u) * 0.6);
    min-height: 0;
}
.row {
    display: flex;
    align-items: center;
    gap: calc(var(--u) * 2);
    padding: 0 calc(var(--u) * 1.5);
    background: rgb(255 255 255 / 0.05);
    border-radius: calc(var(--u) * 0.5);
    font-family: var(--font-display);
    font-size: calc(var(--u) * 6);
    font-weight: 700;
    line-height: 1;
    text-transform: uppercase;
    min-height: 0;
    animation: arena-rise 0.45s cubic-bezier(0.2, 0.8, 0.2, 1) both;
    animation-delay: calc(var(--i) * 60ms);
}
.row.top {
    background: linear-gradient(
        90deg,
        rgb(252 185 19 / 0.28),
        rgb(252 185 19 / 0.06)
    );
}
.row.dim {
    opacity: 0.55;
}
.place {
    width: 1.4em;
    text-align: center;
    color: var(--color-gold);
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}
.lane {
    width: 1.3em;
    text-align: center;
    font-size: 0.6em;
    padding: 0.15em 0;
    border: calc(var(--u) * 0.2) solid rgb(255 255 255 / 0.35);
    border-radius: 0.2em;
}
.bar {
    align-self: stretch;
    width: calc(var(--u) * 0.8);
    margin: calc(var(--u) * 1.2) 0;
    border-radius: calc(var(--u) * 0.4);
}
.who {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: baseline;
    gap: 0.6em;
    overflow: hidden;
}
.name {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.school {
    font-size: 0.6em;
    font-weight: 600;
    color: rgb(255 255 255 / 0.65);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.series {
    display: flex;
    gap: 0.5em;
    font-size: 0.6em;
    color: rgb(255 255 255 / 0.75);
    font-variant-numeric: tabular-nums;
}
.try small {
    font-size: 0.6em;
    margin-right: 0.2em;
    color: rgb(255 255 255 / 0.5);
}
.mark {
    min-width: 3.6em;
    text-align: right;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}
.foot {
    display: flex;
    align-items: center;
    gap: calc(var(--u) * 3);
    font-size: calc(var(--u) * 3.2);
    font-weight: 600;
    color: rgb(255 255 255 / 0.7);
    text-transform: uppercase;
    letter-spacing: 0.06em;
}
.warn {
    color: var(--color-gold);
}
.pager {
    margin-left: auto;
    display: flex;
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
.flip-enter-active,
.flip-leave-active {
    transition:
        transform 0.25s ease,
        opacity 0.25s ease;
}
.flip-enter-from {
    transform: translateY(-40%);
    opacity: 0;
}
.flip-leave-to {
    transform: translateY(40%);
    opacity: 0;
}
</style>
