<script setup lang="ts">
import { Check, Monitor, Moon, Sun } from '@lucide/vue';
import { useAppearance } from '@/composables/useAppearance';

const { appearance, updateAppearance } = useAppearance();

const tabs = [
    { value: 'light', Icon: Sun, label: 'Light', hint: 'Bright, for daylight' },
    { value: 'dark', Icon: Moon, label: 'Dark', hint: 'Easy on the eyes' },
    {
        value: 'system',
        Icon: Monitor,
        label: 'System',
        hint: 'Follow this device',
    },
] as const;
</script>

<template>
    <div class="grid gap-3 sm:grid-cols-3" role="radiogroup" aria-label="Theme">
        <button
            v-for="{ value, Icon, label, hint } in tabs"
            :key="value"
            type="button"
            role="radio"
            :aria-checked="appearance === value"
            class="group relative overflow-hidden rounded-xl border p-2 text-left transition-all duration-200 hover:-translate-y-0.5 hover:border-gold/60 hover:shadow-lg focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            :class="
                appearance === value
                    ? 'border-gold ring-2 ring-gold/40'
                    : 'border-border'
            "
            @click="updateAppearance(value)"
        >
            <!-- mini preview of the app in that theme -->
            <div
                class="relative flex h-24 overflow-hidden rounded-lg"
                :class="{
                    'bg-[#f5f5f4]': value === 'light',
                    'bg-[#111]': value === 'dark',
                    'bg-gradient-to-r from-[#f5f5f4] from-50% to-[#111] to-50%':
                        value === 'system',
                }"
            >
                <div
                    class="flex w-1/4 flex-col gap-1.5 p-2"
                    :class="value === 'light' ? 'bg-white' : 'bg-black'"
                >
                    <span class="h-2 w-2/3 rounded-sm bg-gold" />
                    <span
                        v-for="n in 3"
                        :key="n"
                        class="h-1.5 rounded-sm"
                        :class="
                            value === 'light' ? 'bg-black/15' : 'bg-white/20'
                        "
                    />
                </div>
                <div class="flex flex-1 flex-col gap-1.5 p-2.5">
                    <span
                        class="h-2.5 w-1/2 rounded-sm"
                        :class="
                            value === 'dark' ? 'bg-white/80' : 'bg-black/70'
                        "
                    />
                    <span class="h-0.5 w-6 rounded-full bg-gold" />
                    <div class="mt-auto grid grid-cols-2 gap-1.5">
                        <span
                            v-for="n in 2"
                            :key="n"
                            class="h-6 rounded-md"
                            :class="
                                value === 'dark'
                                    ? 'bg-white/10'
                                    : 'bg-black/[0.07]'
                            "
                        />
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2 px-1 pt-2.5 pb-1">
                <Icon
                    class="size-4 transition-colors"
                    :class="
                        appearance === value
                            ? 'text-gold'
                            : 'text-muted-foreground'
                    "
                />
                <span class="flex-1">
                    <span class="block text-sm font-semibold">{{ label }}</span>
                    <span class="block text-xs text-muted-foreground">{{
                        hint
                    }}</span>
                </span>
                <Transition
                    enter-active-class="transition duration-200"
                    enter-from-class="scale-50 opacity-0"
                >
                    <span
                        v-if="appearance === value"
                        class="grid size-5 place-items-center rounded-full bg-gold text-ink"
                    >
                        <Check class="size-3" />
                    </span>
                </Transition>
            </div>
        </button>
    </div>
</template>
