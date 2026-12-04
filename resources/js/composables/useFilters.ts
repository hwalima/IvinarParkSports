import { router } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { reactive } from 'vue';

/**
 * Keeps list filters in the URL. Changing any filter reloads the page props
 * (debounced, so typing in search doesn't fire a request per key).
 */
export function useFilters<T extends Record<string, string | number | null>>(
    url: () => string,
    initial: T,
) {
    const filters = reactive({ ...initial }) as T;

    watchDebounced(
        () => ({ ...filters }),
        (value) => {
            const query: Record<string, string> = {};

            for (const [key, item] of Object.entries(value)) {
                if (item !== null && item !== '' && item !== undefined) {
                    query[key] = String(item);
                }
            }

            router.get(url(), query, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        },
        { debounce: 300, deep: true },
    );

    return filters;
}
