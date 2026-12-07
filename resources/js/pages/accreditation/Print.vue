<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Check, Printer } from '@lucide/vue';
import QRCode from 'qrcode';
import { computed, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    index as accreditationIndex,
    printed as markPrinted,
} from '@/routes/accreditation';

/**
 * Print sheet for accreditation tags (blueprint 06 §1–2): four A6 tags to
 * an A4 page, cut along the guides. The QR holds only the signed payload;
 * name, school and photo are printed beside it for the steward's eyes.
 */
type Category = {
    value: string;
    label: string;
    colour: string;
    ink: string;
    letter: string;
};
type Tag = {
    id: number;
    name: string;
    organisation: string | null;
    role_title: string | null;
    category: string;
    zones: number[];
    valid_from: string;
    valid_to: string;
    photo: string | null;
    code: string;
    short: string;
    printed_at: string | null;
};

const props = defineProps<{
    event: { id: number; name: string };
    venue: string;
    categories: Category[];
    zones: Record<string, string>;
    tags: Tag[];
}>();

const byCategory = computed(
    () => new Map(props.categories.map((c) => [c.value, c])),
);
const cat = (value: string): Category =>
    byCategory.value.get(value) ?? props.categories[0];
const zoneNumbers = computed(() =>
    Object.keys(props.zones)
        .map(Number)
        .sort((a, b) => a - b),
);

const svgs = ref<Record<number, string>>({});
const ready = ref(false);
onMounted(async () => {
    const out: Record<number, string> = {};
    await Promise.all(
        props.tags.map(async (tag) => {
            out[tag.id] = await QRCode.toString(tag.code, {
                type: 'svg',
                errorCorrectionLevel: 'M',
                margin: 0,
                color: { dark: '#0a0a0a', light: '#ffffff' },
            });
        }),
    );
    svgs.value = out;
    ready.value = true;
});

// Four tags to a page.
const pages = computed(() => {
    const out: Tag[][] = [];
    for (let i = 0; i < props.tags.length; i += 4) {
        out.push(props.tags.slice(i, i + 4));
    }

    return out;
});

const fmt = (iso: string) =>
    new Date(`${iso}T00:00:00`).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
const dates = (t: Tag) =>
    t.valid_from === t.valid_to
        ? fmt(t.valid_from)
        : `${fmt(t.valid_from)} – ${fmt(t.valid_to)}`;
const initials = (name: string) =>
    name
        .split(' ')
        .filter(Boolean)
        .map((p) => p[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();

const printedOnce = ref(false);
const marking = ref(false);
const marked = ref(false);

function printNow(): void {
    window.print();
    printedOnce.value = true;
}

function confirmPrinted(): void {
    marking.value = true;
    router.post(
        markPrinted(props.event.id).url,
        { ids: props.tags.map((t) => t.id) },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (marked.value = true),
            onFinish: () => (marking.value = false),
        },
    );
}
</script>

<template>
    <Head :title="`Tags · ${event.name}`" />

    <div class="min-h-dvh bg-neutral-200 text-ink print:bg-white">
        <!-- Toolbar, screen only -->
        <header
            class="sticky top-0 z-10 flex flex-wrap items-center justify-between gap-3 bg-ink px-4 py-3 text-white shadow-lg print:hidden"
        >
            <div class="flex min-w-0 items-center gap-3">
                <Button
                    size="icon"
                    variant="ghost"
                    class="text-white hover:bg-white/10 hover:text-white"
                    as-child
                >
                    <Link
                        :href="accreditationIndex(event.id)"
                        aria-label="Back to accreditation"
                    >
                        <ArrowLeft class="size-5" />
                    </Link>
                </Button>
                <div class="min-w-0">
                    <p
                        class="truncate font-display text-lg leading-tight font-bold tracking-wide uppercase"
                    >
                        {{ tags.length }}
                        {{ tags.length === 1 ? 'tag' : 'tags' }} ·
                        {{ pages.length }}
                        {{ pages.length === 1 ? 'page' : 'pages' }}
                    </p>
                    <p class="truncate text-xs text-white/60">
                        A4, four tags to a page. Print at 100% scale, then cut
                        along the guides.
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Transition
                    enter-active-class="transition duration-300"
                    enter-from-class="opacity-0 translate-x-2"
                >
                    <Button
                        v-if="printedOnce && !marked"
                        variant="outline"
                        class="border-gold/60 bg-transparent text-white hover:bg-white/10 hover:text-white"
                        :disabled="marking"
                        @click="confirmPrinted"
                    >
                        <Spinner v-if="marking" />
                        <Check v-else class="size-4" /> They printed well
                    </Button>
                    <span
                        v-else-if="marked"
                        class="flex items-center gap-1.5 text-sm text-white/80"
                    >
                        <Check class="size-4 text-ok" /> Marked as printed
                    </span>
                </Transition>
                <Button
                    :disabled="!ready || tags.length === 0"
                    @click="printNow"
                >
                    <Spinner v-if="!ready" />
                    <Printer v-else class="size-4" /> Print
                </Button>
            </div>
        </header>

        <p
            v-if="tags.length === 0"
            class="mx-auto max-w-md p-10 text-center text-neutral-600"
        >
            Nothing to print: every live tag is printed already. Choose tags on
            the accreditation page to reprint them.
        </p>

        <main class="sheet-wrap">
            <section
                v-for="(page, p) in pages"
                :key="p"
                class="sheet animate-rise"
                :style="{ '--i': p }"
            >
                <article v-for="tag in page" :key="tag.id" class="tag">
                    <div
                        class="band"
                        :style="{
                            background: cat(tag.category).colour,
                            color: cat(tag.category).ink,
                        }"
                    >
                        <span class="band-label">{{
                            cat(tag.category).label
                        }}</span>
                        <span class="band-letter">{{
                            cat(tag.category).letter
                        }}</span>
                    </div>

                    <div class="event">
                        <strong>{{ event.name }}</strong>
                        <span>{{ venue }}</span>
                    </div>

                    <div class="who">
                        <div class="photo">
                            <img v-if="tag.photo" :src="tag.photo" alt="" />
                            <span v-else>{{ initials(tag.name) }}</span>
                        </div>
                        <div class="who-text">
                            <h2>{{ tag.name }}</h2>
                            <p v-if="tag.organisation">
                                {{ tag.organisation }}
                            </p>
                            <p v-if="tag.role_title" class="role">
                                {{ tag.role_title }}
                            </p>
                        </div>
                    </div>

                    <div class="foot">
                        <div class="zones">
                            <span
                                v-for="n in zoneNumbers"
                                :key="n"
                                :class="tag.zones.includes(n) ? 'on' : 'off'"
                                >{{ tag.zones.includes(n) ? n : '' }}</span
                            >
                            <small>{{ dates(tag) }}</small>
                        </div>
                        <div class="qr">
                            <!-- eslint-disable-next-line vue/no-v-html -- SVG made locally by the qrcode library -->
                            <div class="qr-img" v-html="svgs[tag.id] ?? ''" />
                            <small>{{ tag.short }}</small>
                        </div>
                    </div>
                </article>
            </section>
        </main>
    </div>
</template>

<style scoped>
@page {
    size: A4;
    margin: 0;
}

.sheet-wrap {
    display: grid;
    justify-content: center;
    gap: 1.5rem;
    padding: 1.5rem 0.75rem 3rem;
}

.sheet {
    width: 210mm;
    height: 297mm;
    display: grid;
    grid-template-columns: 1fr 1fr;
    grid-template-rows: 1fr 1fr;
    background: #fff;
    box-shadow: 0 18px 40px -18px rgb(10 10 10 / 0.45);
}

@media (max-width: 860px) {
    .sheet-wrap {
        zoom: 0.45;
    }
}

.tag {
    position: relative;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    padding: 0;
    /* Cut guides */
    outline: 0.2mm dashed #bdbdbd;
    outline-offset: -0.1mm;
    font-family: inherit;
}

.band {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 4mm 6mm;
}
.band-label {
    font-family: var(--font-display, inherit);
    font-size: 6.5mm;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}
.band-letter {
    font-family: var(--font-display, inherit);
    font-size: 12mm;
    font-weight: 800;
    line-height: 1;
}

.event {
    display: flex;
    flex-direction: column;
    padding: 2.5mm 6mm 0;
    color: #0a0a0a;
    font-size: 3mm;
    line-height: 1.3;
}
.event span {
    color: #555;
}

.who {
    display: flex;
    gap: 4mm;
    padding: 4mm 6mm;
    flex: 1;
    min-height: 0;
}
.photo {
    flex: none;
    width: 32mm;
    height: 40mm;
    display: grid;
    place-items: center;
    overflow: hidden;
    border-radius: 2mm;
    background: #0a0a0a;
    color: #fcb913;
    font-family: var(--font-display, inherit);
    font-size: 10mm;
    font-weight: 800;
}
.photo img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.who-text {
    min-width: 0;
}
.who-text h2 {
    margin: 0;
    font-family: var(--font-display, inherit);
    font-size: 7mm;
    font-weight: 800;
    line-height: 1.05;
    text-transform: uppercase;
    color: #0a0a0a;
    overflow-wrap: anywhere;
}
.who-text p {
    margin: 1.5mm 0 0;
    font-size: 3.4mm;
    color: #333;
}
.who-text .role {
    font-weight: 700;
    color: #0a0a0a;
}

.foot {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 3mm;
    padding: 0 6mm 5mm;
}
.zones {
    display: flex;
    flex-wrap: wrap;
    gap: 1mm;
    max-width: 60mm;
}
.zones span {
    width: 7.4mm;
    height: 9mm;
    display: grid;
    place-items: center;
    border-radius: 1.5mm;
    font-family: var(--font-display, inherit);
    font-size: 6mm;
    font-weight: 800;
}
.zones .on {
    background: #0a0a0a;
    color: #fff;
}
.zones .off {
    border: 0.3mm dashed #c4c4c4;
}
.zones small {
    flex-basis: 100%;
    margin-top: 1mm;
    font-size: 2.8mm;
    color: #444;
}
.qr {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 1mm;
}
.qr-img {
    width: 30mm;
    height: 30mm;
}
.qr-img :deep(svg) {
    width: 100%;
    height: 100%;
    display: block;
}
.qr small {
    font-family: ui-monospace, monospace;
    font-size: 2.8mm;
    letter-spacing: 0.08em;
    color: #333;
}

@media print {
    .sheet-wrap {
        display: block;
        padding: 0;
        zoom: 1;
    }
    .sheet {
        box-shadow: none;
        break-after: page;
        animation: none;
    }
    .tag,
    .tag * {
        print-color-adjust: exact;
        -webkit-print-color-adjust: exact;
    }
}
</style>
