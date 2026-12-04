export type Option = {
    value: string;
    label: string;
};

export type Meet = {
    id: number;
    name: string;
    level: 'district' | 'provincial' | 'national';
    level_label: string;
    status: string;
    status_label: string;
    starts_on: string;
    ends_on: string;
    entry_deadline: string | null;
    notes: string | null;
    venue_id: number;
    venue_name: string;
    competition_year: number;
    sessions_count?: number;
    age_groups_count?: number;
};

export type MeetSession = {
    id: number;
    name: string;
    starts_at: string;
    ends_at: string;
};

export type AgeGroup = {
    id: number;
    code: string;
    gender: 'female' | 'male';
    label: string;
    dob_from: string;
    dob_to: string;
    sort: number;
};

export type MeetOptions = {
    levels: Option[];
    statuses: Option[];
    genders: Option[];
    venues: Option[];
};

export type Venue = {
    id: number;
    name: string;
    short_name: string | null;
    lane_count: number;
    timezone: string;
    address: string | null;
    notes: string | null;
    meets_count: number;
};

export type VenueArea = {
    id: number;
    type: string;
    type_label: string;
    name: string;
    sort: number;
    is_active: boolean;
};

export type EventDefinition = {
    id: number;
    code: string;
    name: string;
    type: string;
    type_label: string;
    unit: 'time' | 'distance' | 'height' | 'points';
    area_type: string | null;
    area_label: string | null;
    wind_required: boolean;
    relay_legs: number | null;
    sort: number;
    is_active: boolean;
};

export type Organisation = {
    id: number;
    type: 'province' | 'district' | 'cluster' | 'school';
    name: string;
    short_name: string | null;
    code: string | null;
    parent_id: number | null;
    parent_name: string | null;
    primary_colour: string | null;
    secondary_colour: string | null;
    logo_url: string | null;
    contact_name: string | null;
    contact_phone: string | null;
    contact_email: string | null;
    athletes_count: number;
    children_count: number;
};

export type ParentOption = Option & { type: string };

export type Athlete = {
    id: number;
    athlete_number: string | null;
    first_name: string;
    last_name: string;
    gender: 'female' | 'male';
    gender_label: string;
    dob: string;
    age: number;
    organisation_id: number;
    school_name: string;
    school_colour: string | null;
    has_id_number: boolean;
    photo_url: string | null;
};

export type ImportRow = {
    line: number;
    first_name: string;
    last_name: string;
    gender: string | null;
    gender_label: string | null;
    dob: string | null;
    organisation_id: number | null;
    school_name: string;
    id_number: string;
    status: 'ok' | 'duplicate' | 'error';
    messages: string[];
};
