export type SocialProvider = 'facebook' | 'instagram' | 'linkedin';

export const PROVIDER_LABELS: Record<SocialProvider, string> = {
    facebook: 'Facebook',
    instagram: 'Instagram',
    linkedin: 'LinkedIn',
};

export interface SocialAccount {
    id: number;
    provider: SocialProvider;
    name: string | null;
    username: string | null;
    picture_url: string | null;
    linked: boolean;
    // linkedin tokens run out after about 60 days; meta ones are null
    token_expires_at: string | null;
    followers: number | null;
    last_synced_at: string | null;
    sync_error: 'token_invalid' | 'failed' | null;
    history_pending: boolean;
}

export interface LinkedInState {
    configured: boolean;
}

export interface MetaConnection {
    id: number;
    name: string | null;
    status: string;
    token_expires_at: string | null;
    accounts_count: number;
}

export interface MetaState {
    configured: boolean;
    canConnect: boolean;
    connections: MetaConnection[];
}

export interface SummaryFigure {
    value: number | null;
    previous: number | null;
}

export type MetricsSummary = Record<'followers' | 'reach' | 'views' | 'interactions' | 'profile_visits', SummaryFigure>;

export interface SocialPost {
    id: number;
    type: string | null;
    caption: string | null;
    permalink: string | null;
    published_at: string | null;
    account: string | null;
    metrics: Partial<Record<string, number | null>>;
}

export type PublicationType = 'post' | 'reel' | 'story' | 'document';

export type PublicationStatus = 'pending_approval' | 'rejected' | 'scheduled' | 'publishing' | 'published' | 'failed';

export interface PublicationMedia {
    path: string;
    type: 'image' | 'video' | 'document';
    url: string;
    // documents only: the title linkedin shows on the carousel
    title?: string;
}

export interface PublicationTarget {
    account_id: number;
    provider: SocialProvider | null;
    name: string | null;
    status: 'pending' | 'published' | 'failed';
    permalink: string | null;
    error: string | null;
}

export interface Publication {
    uuid: string;
    type: PublicationType;
    caption: string | null;
    media: PublicationMedia[];
    scheduled_at: string | null;
    requires_approval: boolean;
    status: PublicationStatus;
    review_note: string | null;
    reviewed_by: string | null;
    reviewed_at: string | null;
    created_by: string | null;
    created_at: string | null;
    targets: PublicationTarget[];
}
