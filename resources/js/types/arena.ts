export type Option = {
    value: string;
    label: string;
};

export type EventKind =
    | 'athletics_meet'
    | 'football_tournament'
    | 'venue_hire'
    | 'ticketed_show'
    | 'general';

export type EventKindDetail = {
    value: EventKind;
    label: string;
    description: string;
    uses_age_groups: boolean;
    uses_entries: boolean;
    is_athletics: boolean;
    statuses: string[];
};

export type ArenaEvent = {
    id: number;
    kind: EventKind;
    kind_label: string;
    uses_age_groups: boolean;
    uses_entries: boolean;
    name: string;
    organiser: string | null;
    expected_attendance: number | null;
    level: 'district' | 'provincial' | 'national' | null;
    level_label: string | null;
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
    bookings_count?: number;
};

export type EventSession = {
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

export type SpaceOption = Option & {
    type: string;
    type_label: string;
    capacity: number | null;
};

export type SpaceBooking = {
    id: number;
    space_id: number;
    space_name: string;
    space_type: string;
    space_type_label: string;
    starts_at: string;
    ends_at: string;
    setup_minutes: number;
    teardown_minutes: number;
    status: 'hold' | 'confirmed' | 'cancelled';
    status_label: string;
    notes: string | null;
    clashes: string[];
};

export type EventOptions = {
    kinds: EventKindDetail[];
    levels: Option[];
    statuses: Option[];
    genders: Option[];
    venues: Option[];
    bookingStatuses: Option[];
    spaces?: SpaceOption[];
};

export type Venue = {
    id: number;
    name: string;
    short_name: string | null;
    lane_count: number;
    timezone: string;
    address: string | null;
    notes: string | null;
    events_count: number;
};

export type Space = {
    id: number;
    type: string;
    type_label: string;
    name: string;
    capacity: number | null;
    is_bookable: boolean;
    bookings_count: number;
    sort: number;
    is_active: boolean;
};

export type VenueBooking = {
    id: number;
    event_id: number;
    event_name: string;
    event_kind: EventKind;
    space_id: number;
    space_name: string;
    starts_at: string;
    ends_at: string;
    status: 'hold' | 'confirmed' | 'cancelled';
};

export type Discipline = {
    id: number;
    code: string;
    name: string;
    type: string;
    type_label: string;
    unit: 'time' | 'distance' | 'height' | 'points';
    space_type: string | null;
    space_label: string | null;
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

/* ---------- Competition: programme, entries, start lists ---------- */

export type EntryRules = {
    per_school_per_item: number;
    items_per_athlete: number;
    relay_reserves: number;
    bib_start: number;
};

export type CompetitionEvent = {
    id: number;
    name: string;
    kind: EventKind;
    status: string;
    status_label: string;
    level_label: string | null;
    starts_on: string;
    ends_on: string;
    competition_year: number;
    entry_deadline: string | null;
    entries_locked: boolean;
    rules: EntryRules;
};

export type ProgrammeAgeGroup = {
    id: number;
    code: string;
    gender: 'female' | 'male';
    gender_label: string;
    label: string;
    dob_from: string;
    dob_to: string;
};

export type MarkUnit = 'time' | 'distance' | 'points';

export type ProgrammeItem = {
    id: number;
    title: string;
    discipline_id: number;
    discipline_code: string;
    discipline_name: string;
    discipline_type: string;
    discipline_type_label: string;
    unit: MarkUnit;
    is_relay: boolean;
    relay_legs: number | null;
    age_group: ProgrammeAgeGroup;
    event_session_id: number | null;
    session_name: string | null;
    space_id: number | null;
    space_name: string | null;
    scheduled_at: string | null;
    entry_limit_per_school: number | null;
    entry_limit: number;
    entries_count: number;
    units_count: number;
    school_count?: number;
};

export type SessionOption = Option & { starts_at: string; ends_at: string };

export type DisciplineOption = {
    id: number;
    code: string;
    name: string;
    type: string;
    type_label: string;
    space_type: string | null;
};

export type EntryStatus = 'entered' | 'withdrawn';

export type Placement = { unit: number; lane: number | null; position: number };

export type ItemEntry = {
    id: number;
    athlete_id: number | null;
    name: string;
    athlete_number: string | null;
    school: string;
    organisation_id: number;
    bib: number | null;
    team_name: string | null;
    members: number[];
    member_names: string[];
    seed_mark: string | null;
    status: EntryStatus;
    is_late: boolean;
    placement: Placement | null;
};

export type EligibleAthlete = {
    id: number;
    name: string;
    athlete_number: string | null;
    school: string;
    organisation_id: number;
    dob: string;
};

export type StartPosition = {
    entry_id: number;
    lane: number | null;
    position: number;
    name: string | null;
    school: string | null;
    bib: number | null;
    seed_mark: string | null;
    withdrawn: boolean;
};

export type CompetitionUnit = {
    id: number;
    number: number;
    label: string;
    status: string;
    status_label: string;
    positions: StartPosition[];
};

export type CompetitionRound = {
    id: number;
    type: string;
    type_label: string;
    mode: DrawMode | null;
    qualify_by_place: number | null;
    qualify_by_time: number | null;
    units: CompetitionUnit[];
};

export type DrawMode = 'lanes' | 'waterfall' | 'flights';

export type DrawSettings = {
    mode: DrawMode;
    lane_count: number;
    lanes: number[];
    max_per_unit: number;
    qualify_by_place: number | null;
    qualify_by_time: number | null;
    started: boolean;
};

export type AthleteEntry = {
    id: number;
    programme_item_id: number;
    seed_mark: string | null;
    status: EntryStatus;
    is_late: boolean;
};

export type EntryAthlete = {
    id: number;
    name: string;
    athlete_number: string | null;
    gender: 'female' | 'male';
    dob: string;
    age: number;
    photo_url: string | null;
    bib: number | null;
    entries: AthleteEntry[];
};

export type RelayEntry = {
    id: number;
    programme_item_id: number;
    team_name: string | null;
    members: number[];
    seed_mark: string | null;
    status: EntryStatus;
    is_late: boolean;
};

export type EntryImportRow = {
    line: number;
    athlete_id: number | null;
    athlete_number: string;
    name: string;
    school: string;
    programme_item_id: number | null;
    item: string;
    seed_mark: string;
    seed_value: number | null;
    status: 'ok' | 'error';
    messages: string[];
};
