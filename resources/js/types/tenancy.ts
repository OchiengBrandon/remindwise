export interface CurrentTenant {
    id: string;
    slug: string;
    name: string;
    timezone: string;
    in_context: boolean;
}

export interface WorkspaceSummary {
    id: string;
    slug: string;
    name: string;
}
