import type { SocialPost } from './types';

export type PostKind = 'all' | 'reel' | 'carousel_album' | 'image';

export const PERIODS = [30, 90, 365, 0] as const;

export const metric = (post: SocialPost, key: string): number | null => {
    const value = post.metrics[key];
    return typeof value === 'number' ? value : null;
};

// interactions per person reached, in %
export const engagementRate = (post: SocialPost): number | null => {
    const reach = metric(post, 'reach');
    const interactions = metric(post, 'total_interactions');
    if (!reach || interactions === null) return null;
    return (interactions / reach) * 100;
};

// a video counts with images: instagram only marks feed videos as VIDEO, and they are rare
export const kindOf = (post: SocialPost): Exclude<PostKind, 'all'> => {
    if (post.type === 'reel') return 'reel';
    if (post.type === 'carousel_album') return 'carousel_album';
    return 'image';
};

export const inPeriod = (post: SocialPost, days: number): boolean => {
    if (days === 0) return true;
    if (!post.published_at) return false;
    return Date.now() - new Date(post.published_at).getTime() <= days * 86_400_000;
};

export const average = (values: (number | null)[]): number | null => {
    const numbers = values.filter((value): value is number => value !== null);
    if (numbers.length === 0) return null;
    return numbers.reduce((sum, value) => sum + value, 0) / numbers.length;
};

export const formatNumber = (value: number | null, digits = 0): string =>
    value === null ? '—' : value.toLocaleString(undefined, { maximumFractionDigits: digits });
