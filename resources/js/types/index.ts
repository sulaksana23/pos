export type AuthUser = {
    id: number;
    name: string;
    email: string;
    role: 'superadmin' | 'admin' | 'kasir';
    is_admin: boolean;
    /** Opens every branch and sets each one up. */
    is_superadmin: boolean;
};

export type BusinessType = 'restaurant' | 'retail';

export type BranchSummary = { id: number; name: string; business_type: BusinessType };

export type SharedProps = {
    version: string;
    /** Today in the shop's time zone, as YYYY-MM-DD. */
    today: string;
    /** The branch this page works in. */
    branch: BranchSummary;
    /** Every active branch, once signed in. */
    branches: BranchSummary[];
    storeName: string;
    /** Restaurant or café: dine-in, tables, kitchen and open bills. */
    servesTables: boolean;
    name: string;
    auth: { user: AuthUser | null };
    status: string | null;
    /** Stock transfers on their way to this branch. */
    incomingTransfers: number;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    page?: number;
    active: boolean;
};

export type Paginator<T> = {
    data: T[];
    current_page: number;
    per_page: number;
    total: number;
    last_page: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
    next_page_url: string | null;
    prev_page_url: string | null;
};
