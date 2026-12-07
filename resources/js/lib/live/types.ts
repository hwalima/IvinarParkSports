/** What the server's PublicUnit sends: a heat or flight as the public sees it. */

export type Stage = 'upcoming' | 'live' | 'provisional' | 'official' | 'final';

export type PublicRow = {
    key: number;
    place: number | null;
    lane: number | null;
    order: number;
    bib: string | null;
    name: string;
    school: string;
    colour: string | null;
    mark: string | null;
    // ok, dns, dnf, dq for track; the ranking status for field.
    status: string;
    series: { label: string; value: string | null }[];
};

export type PublicUnit = {
    unit: {
        id: number;
        seq: number;
        status: string;
        status_label: string;
        stage: Stage;
        kind: 'track' | 'field';
        title: string;
        discipline: { code: string; name: string };
        age_group: string;
        label: string;
        event: { id: number; name: string };
        space: string | null;
        scheduled_at: string | null;
        protest_until: string | null;
        item_id: number;
    };
    start: { at: number } | null;
    wind: string | number | null;
    wind_assisted: boolean;
    has_results: boolean;
    rows: PublicRow[];
    current: {
        key: number;
        name: string;
        school: string;
        bib: string | null;
        round: number;
    } | null;
    round: number | null;
};

export type ItemStage = Stage | 'started';

export type ProgrammeEntry = {
    id: number;
    title: string;
    discipline: string;
    gender: string;
    space: string | null;
    scheduled_at: string | null;
    stage: ItemStage;
    units: {
        id: number;
        number: number;
        label: string;
        stage: Stage;
        status_label: string;
    }[];
};

export type DisplaySettings = {
    night: boolean;
    transparent: boolean;
    rotate_seconds: number;
    rows: number;
    message: string;
    show_clock: boolean;
};

export type ScreenView =
    | { type: 'unit'; unit: PublicUnit }
    | { type: 'results'; units: PublicUnit[] }
    | { type: 'schedule'; items: ProgrammeEntry[] }
    | { type: 'message'; text: string }
    | { type: 'idle' };

export type ScreenState = {
    display: {
        name: string;
        layout: string;
        width: number;
        height: number;
        settings: DisplaySettings;
        version: number;
    };
    event: { id: number; name: string } | null;
    stamp: string;
    view: ScreenView;
    now: number;
};

export const STAGE_LABEL: Record<ItemStage, string> = {
    upcoming: 'Coming up',
    live: 'Live',
    started: 'Under way',
    provisional: 'Provisional',
    official: 'Official',
    final: 'Final',
};
