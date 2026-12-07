import type { DisplaySettings, Stage } from '@/lib/live/types';

export type ConsoleDisplay = {
    id: number;
    name: string;
    url: string;
    event: { id: number; name: string } | null;
    event_id: number | null;
    layout: string;
    layout_label: string;
    unit_id: number | null;
    width: number;
    height: number;
    options: DisplaySettings;
    version: number;
    last_seen_at: string | null;
    online: boolean;
};

export type ConsoleUnit = {
    id: number;
    event_id: number;
    title: string;
    label: string | null;
    stage: Stage;
    status_label: string;
    scheduled_at: string | null;
};

export type LayoutOption = {
    value: string;
    label: string;
    description: string;
};

export const SIZE_PRESETS = [
    { label: 'Full HD TV · 1920 × 1080', width: 1920, height: 1080 },
    { label: 'HD TV · 1280 × 720', width: 1280, height: 720 },
    { label: '4K TV · 3840 × 2160', width: 3840, height: 2160 },
    { label: 'LED wall 2:1 · 1536 × 768', width: 1536, height: 768 },
    { label: 'LED wall 3:1 · 1440 × 480', width: 1440, height: 480 },
    { label: 'LED panel · 960 × 480', width: 960, height: 480 },
];
