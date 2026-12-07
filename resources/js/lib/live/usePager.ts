import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { Ref } from 'vue';

/**
 * LED rule: never shrink text to fit, turn the page instead. Splits a list
 * into pages of `size` and moves on every `seconds`.
 */
export function usePager<T>(
    items: Ref<T[]>,
    size: Ref<number>,
    seconds: Ref<number>,
) {
    const page = ref(0);
    const pages = computed(() =>
        Math.max(1, Math.ceil(items.value.length / Math.max(1, size.value))),
    );
    const visible = computed(() =>
        items.value.slice(
            page.value * size.value,
            (page.value + 1) * size.value,
        ),
    );
    let timer: ReturnType<typeof setInterval> | null = null;

    const start = () => {
        if (timer) {
            clearInterval(timer);
        }
        timer = setInterval(
            () => {
                page.value =
                    pages.value > 1 ? (page.value + 1) % pages.value : 0;
            },
            Math.max(3, seconds.value) * 1000,
        );
    };

    watch(pages, (count) => {
        if (page.value >= count) {
            page.value = 0;
        }
    });
    watch(seconds, start);
    onMounted(start);
    onBeforeUnmount(() => timer && clearInterval(timer));

    return { page, pages, visible };
}
