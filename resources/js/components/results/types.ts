/** One heat or flight on the referees' results desk. */
export type ResultsUnit = {
    id: number;
    kind: 'track' | 'field';
    label: string;
    units: number;
    title: string;
    code: string;
    item_id: number;
    event: { id: number; name: string };
    status: string;
    status_label: string;
    state_changed_at: string | null;
    signed_by: string | null;
    signed_at: string | null;
    protest_until: string | null;
    published_at: string | null;
    actions: string[];
};

export const statusTone: Record<string, string> = {
    in_progress: 'bg-gold text-ink',
    awaiting_photo_finish: 'bg-warning/15 text-warning',
    provisional: 'bg-info/15 text-info',
    official: 'bg-ok/15 text-ok',
    under_protest: 'bg-bad/15 text-bad',
    final: 'bg-ok text-white',
    published: 'bg-ok text-white',
};

/** "12:04 left" until the protest window closes. */
export function countdown(until: string, now: Date): string {
    const ms = new Date(until).getTime() - now.getTime();
    if (ms <= 0) {
        return 'Window closing';
    }
    const total = Math.ceil(ms / 1000);
    const m = Math.floor(total / 60);
    const s = total % 60;

    return `${m}:${String(s).padStart(2, '0')} left`;
}
