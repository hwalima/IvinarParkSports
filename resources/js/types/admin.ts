export type StaffUser = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    organisation_id: number | null;
    is_active: boolean;
    two_factor_enabled: boolean;
    last_login_at: string | null;
    roles: string[];
};

export type RoleOption = {
    value: string;
    label: string;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};
