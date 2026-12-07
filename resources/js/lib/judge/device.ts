import { onMounted } from 'vue';
import { login } from '@/routes';
import { register } from '@/routes/devices';
import { clientId, xsrfToken } from './outbox';

export type DeviceType =
    | 'judge'
    | 'starter'
    | 'timekeeper'
    | 'desk'
    | 'call_room';

/** What the server says about this official on this heat (blueprint 05 §11). */
export interface PadAssignment {
    assigned: boolean;
    writer: boolean;
    message: string | null;
    target_no: number | null;
    watch_no: number | null;
    writers: string[];
}

/**
 * Registers this phone or tablet as a device (blueprint 04 §2), using the
 * same id the outbox already sends. The server binds it to the session, so
 * once the device is revoked every request from it is refused, even if the
 * phone's storage is cleared. A revoked device is sent to the sign-in page.
 */
export function useDevice(type: DeviceType): void {
    onMounted(async () => {
        if (!navigator.onLine) {
            return;
        }
        try {
            const response = await fetch(register.url(), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrfToken() ?? '',
                },
                body: JSON.stringify({ uuid: clientId(), type }),
            });
            if (response.status === 403) {
                const body = (await response.json().catch(() => ({}))) as {
                    revoked?: boolean;
                };
                if (body.revoked) {
                    window.location.assign(login().url);
                }
            }
        } catch {
            // Offline or the server is busy: the next visit registers.
        }
    });
}
