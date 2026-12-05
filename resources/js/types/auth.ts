export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    /** Role slugs, e.g. "meet-director" (see app/Enums/Role.php). */
    roles: string[];
    /** Permission => allowed (see app/Enums/Permission.php). Menu hints only; the server enforces. */
    can: Record<string, boolean>;
};

export type Venue = {
    name: string;
    shortName: string;
    host: string;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
