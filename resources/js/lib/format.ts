export const TZ = 'Africa/Harare';

const MONTHS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
];
const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

/** "Sat 14 Mar 2027" from a YYYY-MM-DD date (no timezone shift). */
export function formatDate(
    iso: string | null,
    style: 'long' | 'short' = 'long',
): string {
    if (!iso) {
        return '—';
    }

    const [y, m, d] = iso.slice(0, 10).split('-').map(Number);

    const date = new Date(Date.UTC(y, m - 1, d));
    const day = `${d} ${MONTHS[m - 1]} ${y}`;

    return style === 'long' ? `${WEEKDAYS[date.getUTCDay()]} ${day}` : day;
}

/** "14–15 Mar 2027" or "28 Feb – 1 Mar 2027". */
export function formatDateRange(from: string, to: string): string {
    if (from === to) {
        return formatDate(from, 'short');
    }

    const [fy, fm] = from.split('-').map(Number);
    const [ty, tm, td] = to.split('-').map(Number);
    const fromDay = Number(from.slice(8, 10));
    const month = (_y: number, m: number) => MONTHS[m - 1];

    if (fy === ty && fm === tm) {
        return `${fromDay}–${td} ${month(ty, tm)} ${ty}`;
    }

    return `${fromDay} ${month(fy, fm)} – ${td} ${month(ty, tm)} ${ty}`;
}

/** "08:30" from "2027-03-14T08:30". */
export function formatTime(local: string): string {
    return local.slice(11, 16);
}

/** Whole days from today (Harare) until a YYYY-MM-DD date. */
export function daysUntil(iso: string): number {
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: TZ }).format(
        new Date(),
    );
    const a = Date.parse(`${today}T00:00:00Z`);
    const b = Date.parse(`${iso.slice(0, 10)}T00:00:00Z`);

    return Math.round((b - a) / 86_400_000);
}

export function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

/** "14:05" for an instant (ms since the epoch), on the venue's clock. */
export function clockTime(ms: number, seconds = false): string {
    return new Intl.DateTimeFormat('en-GB', {
        timeZone: TZ,
        hour: '2-digit',
        minute: '2-digit',
        ...(seconds ? { second: '2-digit' } : {}),
    }).format(new Date(ms));
}
